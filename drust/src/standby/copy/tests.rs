use super::*;

const ID: &str = "0b9f6a52-5d3c-4c55-9a57-1f6f2c1f0a11";

fn copy(databases: &[&str]) -> Copy {
    Copy {
        id: ID.into(),
        site_owner: "shop".into(),
        databases: databases.iter().map(|name| Database { name: name.to_string(), user: "shop_user".into(), password: "pa'ss".into() }).collect(),
        access: Access {
            ssh_host: "main.example.com".into(),
            ssh_port: 2222,
            ssh_user: "dpanel-standby".into(),
            host_keys: vec!["ssh-ed25519 AAAA".into()],
            server_id: 1,
            mysql_port: 3306,
            mysql_user: "dpsb_1".into(),
            mysql_password: "pw".into(),
            rsync_port: 40001,
            rsync_password: "rp".into(),
        },
        files_every: 60,
        phase: Phase::Running,
        local_mysql: 41000,
        local_rsync: 41001,
        complete: true,
        files_at: None,
        files_warning: None,
        error: None,
        promoted_at: None,
        force: false,
    }
}

#[test]
fn the_tunnel_trusts_only_the_key_the_panel_gave() {
    let folder = tempfile::tempdir().unwrap();
    let args = tunnel_args(&Store::at(folder.path()), &copy(&[])).join(" ");
    for part in [
        "StrictHostKeyChecking=yes",
        "GlobalKnownHostsFile=/dev/null",
        "-p 2222",
        "-L 127.0.0.1:41000:127.0.0.1:3306",
        "-L 127.0.0.1:41001:127.0.0.1:40001",
        "-l dpanel-standby -- main.example.com",
    ] {
        assert!(args.contains(part), "{part} in {args}");
    }
}

#[test]
fn an_address_ssh_would_read_as_an_option_is_refused() {
    let mut access = copy(&[]).access;
    assert!(check_access(&access).is_ok());
    access.ssh_host = "-oProxyCommand=x".into();
    assert!(check_access(&access).is_err());
    access.ssh_host = "a b".into();
    assert!(check_access(&access).is_err());
}

#[test]
fn a_refused_key_is_not_tried_every_few_seconds() {
    assert!(retry_wait("dpanel-standby@main: Permission denied (publickey).") >= Duration::from_secs(600));
    assert!(retry_wait("ssh: connect to host main port 22: Connection refused") <= Duration::from_secs(30));
}

#[test]
fn replication_needs_exactly_this_sites_filter() {
    let copy = copy(&["shop_db", "blog"]);
    assert!(filter_matches(r"shop\_db.%,blog.%", &copy));
    assert!(filter_matches(r"blog.%,shop\_db.%", &copy));
    for filter in ["", r"shop\_db.%", r"shop_db.%,blog.%", r"shop\_db.%,blog.%,other.%"] {
        assert!(!filter_matches(filter, &copy), "{filter}");
    }
}

#[test]
fn deleting_leaves_this_servers_own_folders_alone() {
    let args = rsync_args(&copy(&[]), Path::new("/home/shop"));
    assert!(args.contains(&"--delete".to_string()));
    assert!(args.contains(&"--exclude=/.ssh/".to_string()) && args.contains(&"--exclude=/.trash/".to_string()));
    assert_eq!(args.last().unwrap(), "/home/shop/");
}

#[test]
fn nothing_takes_over_before_the_first_copy_is_whole() {
    let folder = tempfile::tempdir().unwrap();
    let store = Store::at(folder.path());
    let mut value = copy(&[]);
    value.complete = false;
    store.write("copies", ID, &value).unwrap();
    assert!(request_promotion(&store, ID, true).is_err());
    store.update::<Copy>("copies", ID, |copy| copy.complete = true).unwrap();
    request_promotion(&store, ID, false).unwrap();
    assert_eq!(store.read::<Copy>("copies", ID).unwrap().phase, Phase::Promoting);
}

#[test]
fn a_lost_connection_is_not_a_broken_copy() {
    let row = |pairs: &[(&str, &str)]| pairs.iter().map(|(name, value)| (name.to_string(), value.to_string())).collect();
    let waiting = database_status(&row(&[("Slave_IO_Running", "Connecting"), ("Slave_SQL_Running", "Yes"), ("Last_IO_Errno", "2003"), ("Last_IO_Error", "down"), ("Seconds_Behind_Master", "NULL")]));
    assert_eq!((&waiting["running"], &waiting["broken"], &waiting["lag_seconds"]), (&json!(false), &json!(false), &Value::Null));
    let purged = database_status(&row(&[("Slave_IO_Running", "No"), ("Slave_SQL_Running", "Yes"), ("Last_IO_Errno", "1236"), ("Last_IO_Error", "gone")]));
    assert_eq!(purged["broken"], json!(true));
}

/// Two real MariaDB servers: first copy, live changes, the main server's
/// fence, its sudden end, and the takeover. Needs mariadbd, so it runs only
/// when asked for: `cargo test standby -- --ignored`.
#[test]
#[ignore = "starts two MariaDB servers"]
fn a_site_goes_on_when_its_main_server_dies() {
    let folder = tempfile::tempdir().unwrap();
    let mut main = Instance::start(folder.path(), "main", "log_bin=dpanel-bin\nbinlog_format=ROW\nserver_id=11\n");
    let standby = Instance::start(folder.path(), "standby", "server_id=22\n");
    main.server.run(
        "CREATE DATABASE shop_db; CREATE DATABASE shopXdb; CREATE TABLE shopXdb.t (i INT);
         CREATE TABLE shop_db.orders (id INT PRIMARY KEY AUTO_INCREMENT, item TEXT) ENGINE=InnoDB;
         INSERT INTO shop_db.orders (item) VALUES ('before');
         CREATE EVENT shop_db.tidy ON SCHEDULE EVERY 1 DAY DO DELETE FROM shop_db.orders WHERE id < 0;
         CREATE USER 'shop_user'@'localhost' IDENTIFIED BY 'pa''ss'; GRANT ALL ON shop_db.* TO 'shop_user'@'localhost';",
    ).unwrap();

    // The main server lets the standby in.
    let mut copy = copy(&["shop_db"]);
    copy.local_mysql = main.port;
    let sql = source::tests_grant_sql("dpsb_1", "pw", &copy.databases);
    main.server.run(&sql).unwrap();

    // First copy, then changes made after it.
    let dump = folder.path().join("seed.sql");
    copy.main_server().dump(&["shop_db"], &dump).unwrap();
    load(&standby.server, &copy, &dump).unwrap();
    main.server.run("INSERT INTO shop_db.orders (item) VALUES ('live'); INSERT INTO shopXdb.t VALUES (1); CREATE USER 'other'@'%' IDENTIFIED BY 'x';").unwrap();
    catch_up(&standby.server, &copy).unwrap();
    let items = |server: &Server| server.rows("SELECT item FROM shop_db.orders ORDER BY id;").unwrap().concat();
    assert_eq!(items(&standby.server), ["before", "live"]);
    assert_eq!(standby.server.value("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='shopXdb';").unwrap(), "0");
    assert_eq!(standby.server.value("SELECT COUNT(*) FROM mysql.user WHERE User='other';").unwrap(), "0");

    // The site's own login reads here but cannot write.
    let site = |instance: &Instance| Server::tunnel(instance.port, "shop_user", "pa'ss");
    assert_eq!(items(&site(&standby)), ["before", "live"]);
    assert!(site(&standby).run("INSERT INTO shop_db.orders (item) VALUES ('no');").is_err());
    let event = || standby.server.value("SELECT STATUS FROM information_schema.EVENTS WHERE EVENT_NAME='tidy';").unwrap();
    assert_eq!(event(), "SLAVESIDE_DISABLED");

    // A fenced main server takes no more writes, and can be opened again.
    let store = Store::at(&folder.path().join("state"));
    store.write("sources", ID, &source::tests_source(ID, &copy.databases)).unwrap();
    source::fence(&store, &main.server, ID).unwrap();
    assert!(site(&main).run("INSERT INTO shop_db.orders (item) VALUES ('no');").is_err());
    source::unfence(&store, &main.server, ID).unwrap();
    site(&main).run("INSERT INTO shop_db.orders (item) VALUES ('last');").unwrap();
    catch_up(&standby.server, &copy).unwrap();

    // It dies; the standby takes over with everything it received.
    main.kill();
    apply_received(&standby.server, &copy).unwrap();
    finish(&store, &standby.server, &copy).unwrap();
    site(&standby).run("INSERT INTO shop_db.orders (item) VALUES ('after');").unwrap();
    assert_eq!(items(&standby.server), ["before", "live", "last", "after"]);
    assert_eq!(event(), "ENABLED");
    assert!(replica_status(&standby.server, &copy).unwrap_or_default().is_empty());
}

struct Instance {
    server: Server,
    port: u16,
    child: Child,
}

impl Instance {
    fn start(root: &Path, name: &str, settings: &str) -> Self {
        let folder = root.join(name);
        fs::create_dir(&folder).unwrap();
        let data = format!("--datadir={}", folder.join("data").display());
        let made = Command::new("mariadb-install-db").args(["--no-defaults", "--auth-root-authentication-method=normal", &data]).output().unwrap();
        assert!(made.status.success(), "{}", String::from_utf8_lossy(&made.stderr));
        let (port, _) = free_ports().unwrap();
        let socket = folder.join("s");
        let file = folder.join("my.cnf");
        fs::write(&file, format!("[mysqld]\ndatadir={}\nsocket={}\nport={port}\nbind-address=127.0.0.1\n{settings}", folder.join("data").display(), socket.display())).unwrap();
        let child = Command::new("/usr/sbin/mariadbd")
            .arg(format!("--defaults-file={}", file.display()))
            .stderr(fs::File::create(folder.join("log")).unwrap())
            .spawn()
            .unwrap();
        let server = Server::socket(&socket);
        for _ in 0..60 {
            if server.run("SELECT 1;").is_ok() {
                return Self { server, port, child };
            }
            std::thread::sleep(Duration::from_millis(500));
        }
        panic!("{name} did not start: {}", fs::read_to_string(folder.join("log")).unwrap_or_default());
    }

    fn kill(&mut self) {
        let _ = self.child.kill();
        let _ = self.child.wait();
    }
}

impl Drop for Instance {
    fn drop(&mut self) {
        self.kill();
    }
}
