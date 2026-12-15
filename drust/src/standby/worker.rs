//! Keeps every copy going: one thread looks at each every few seconds and
//! hands anything slow (first copy, files, takeover) to a thread of its own.
//! It also runs the main server's rsync daemon while a standby needs it.

use std::{
    collections::HashMap,
    process::{Child, Command, Stdio},
    sync::{LazyLock, Mutex},
    thread,
    time::{Duration, Instant},
};

use super::{Store, config, copy::{self, Copy, Phase, Shared}, lock, source::{self, Source}, sql::Server};

const EVERY: Duration = Duration::from_secs(5);
/// Between two tries of a first copy that failed.
const RETRY: Duration = Duration::from_secs(60);

static RUNTIMES: LazyLock<Mutex<HashMap<String, Shared>>> = LazyLock::new(Mutex::default);

pub(crate) fn runtime(id: &str) -> Shared {
    lock(&RUNTIMES).entry(id.to_string()).or_default().clone()
}

pub(crate) fn forget(id: &str) {
    lock(&RUNTIMES).remove(id);
}

pub(crate) fn spawn() {
    let platform = crate::platform::current();
    if platform.os() != crate::platform::Os::Linux || platform.profile() != crate::platform::Profile::Server {
        return;
    }
    thread::spawn(|| {
        let store = Store::system();
        let mut daemon = None;
        loop {
            serve_files(&store, &mut daemon);
            for copy in store.list::<Copy>("copies") {
                look_after(&store, copy);
            }
            thread::sleep(EVERY);
        }
    });
}

fn look_after(store: &Store, copy: Copy) {
    let runtime = runtime(&copy.id);
    match copy.phase {
        Phase::Promoted => {}
        Phase::Promoting => in_background(&runtime, copy, take_over),
        Phase::Seeding => {
            if lock(&runtime.retry_after).is_none_or(|at| Instant::now() >= at) {
                in_background(&runtime, copy, first_copy);
            }
        }
        Phase::Running => {
            if let Err(error) = copy::ensure_tunnel(store, &copy, &runtime) {
                eprintln!("[WARN] standby {}: {error}", copy.id);
            }
            keep_replicating(store, &copy);
            let due = lock(&runtime.files_started).is_none_or(|at| at.elapsed() >= Duration::from_secs(copy.files_every));
            if due {
                in_background(&runtime, copy, files);
            }
        }
    }
}

/// One such thread per copy: `busy` is taken here and given back at its end.
fn in_background(runtime: &Shared, copy: Copy, job: fn(&Store, &Copy, &Shared)) {
    static BUSY: LazyLock<Mutex<std::collections::HashSet<(String, bool)>>> = LazyLock::new(Mutex::default);
    // A takeover does not wait for a file copy stuck on a dead server.
    let slot = (copy.id.clone(), copy.phase == Phase::Promoting);
    if !lock(&BUSY).insert(slot.clone()) {
        return;
    }
    let runtime = runtime.clone();
    thread::spawn(move || {
        let _ = std::panic::catch_unwind(std::panic::AssertUnwindSafe(|| job(&Store::system(), &copy, &runtime)));
        lock(&BUSY).remove(&slot);
    });
}

fn first_copy(store: &Store, copy: &Copy, runtime: &Shared) {
    let _work = lock(&runtime.work);
    // Removed or started again while this waited.
    if store.read::<Copy>("copies", &copy.id).is_none_or(|now| now.phase != Phase::Seeding) {
        return;
    }
    *lock(&runtime.files_started) = Some(Instant::now());
    if let Err(error) = copy::seed(store, &Server::local(), copy, runtime) {
        eprintln!("[WARN] standby {}: {error}", copy.id);
        *lock(&runtime.retry_after) = Some(Instant::now() + RETRY);
        let _ = store.update::<Copy>("copies", &copy.id, |copy| copy.error = Some(error));
    }
}

fn files(store: &Store, copy: &Copy, runtime: &Shared) {
    let _work = lock(&runtime.work);
    if store.read::<Copy>("copies", &copy.id).is_none_or(|now| now.phase != Phase::Running) {
        return;
    }
    *lock(&runtime.files_started) = Some(Instant::now());
    if !copy::main_answers(copy) {
        return;
    }
    let result = copy::copy_files(copy);
    let _ = store.update::<Copy>("copies", &copy.id, |copy| match result {
        Ok(warning) => {
            copy.files_at = Some(super::now());
            copy.files_warning = warning;
        }
        Err(error) => copy.files_warning = Some(error),
    });
}

fn take_over(store: &Store, copy: &Copy, runtime: &Shared) {
    if store.read::<Copy>("copies", &copy.id).is_none_or(|now| now.phase != Phase::Promoting) {
        return;
    }
    if let Err(error) = copy::promote(store, &Server::local(), copy, runtime) {
        eprintln!("[WARN] standby {}: {error}", copy.id);
        let _ = store.update::<Copy>("copies", &copy.id, |copy| {
            copy.phase = Phase::Running;
            copy.error = Some(error);
        });
    }
}

/// Starts replication again after MariaDB or the server restarted. One that
/// stopped on an error is left for the admin: starting it would only fail
/// on the same change.
fn keep_replicating(store: &Store, copy: &Copy) {
    if copy.databases.is_empty() {
        return;
    }
    let server = Server::local();
    let Ok(status) = copy::replica_status(&server, copy) else {
        return;
    };
    let field = |name: &str| status.get(name).map(String::as_str).unwrap_or_default();
    let stopped = field("Slave_IO_Running") == "No" || field("Slave_SQL_Running") == "No";
    let filter = field("Replicate_Wild_Do_Table");
    let error = if status.is_empty() {
        Some("MariaDB no longer knows this copy's replication. Rebuild the copy.".to_string())
    } else if !copy::filter_matches(filter, copy) {
        copy::stop_threads(&server, copy);
        Some("Replication was stopped: MariaDB has lost the filter for this website. Rebuild the copy.".to_string())
    } else if stopped && field("Last_SQL_Errno") == "0" && field("Last_IO_Errno") != "1236" {
        copy::start_replication(&server, copy).err()
    } else {
        None
    };
    if error.is_some() && error != copy.error {
        let _ = store.update::<Copy>("copies", &copy.id, |copy| copy.error = error);
    }
}

/// The main server's rsync, up exactly while a standby may connect.
fn serve_files(store: &Store, daemon: &mut Option<Child>) {
    let wanted = store.list::<Source>("sources").iter().any(|source| !source.public_key.is_empty()) && config::settings(store).rsync_port != 0;
    if let Some(child) = daemon.as_mut() {
        if !wanted {
            let _ = child.kill();
            let _ = child.wait();
            *daemon = None;
            return;
        }
        if matches!(child.try_wait(), Ok(None)) {
            return;
        }
        *daemon = None;
    }
    if !wanted {
        return;
    }
    // It reads its settings again for every connection.
    let started = super::tool("rsync").and_then(|program| {
        Command::new(program)
            .args(["--daemon", "--no-detach", "--config"])
            .arg(source::rsync_config_path(store))
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .stderr(Stdio::null())
            .spawn()
            .map_err(|error| format!("cannot run rsync: {error}"))
    });
    match started {
        Ok(child) => *daemon = Some(child),
        Err(error) => eprintln!("[WARN] standby: {error}"),
    }
}
