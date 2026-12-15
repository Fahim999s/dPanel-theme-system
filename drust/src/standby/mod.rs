//! A standby copy of a website on a second dPanel, kept up to date all the
//! time, so the site can go on there when its own server is lost.
//!
//! The standby server does the work, because it is the one still there when
//! the other is gone. It opens one SSH tunnel to the main server and, through
//! it only, replicates the site's databases (MariaDB's own binlog
//! replication, filtered to those databases) and copies the site user's home
//! with rsync. Neither MariaDB nor rsync listens outside the main server.
//!
//! - [`source`]: what the main server sets up for a standby, and how it stops
//!   taking writes once the standby has taken over.
//! - [`copy`]: one website's copy on the standby: first copy, replication,
//!   files, and the takeover.
//! - [`worker`]: the thread that keeps tunnels, replication and files going.
//! - [`config`]: the one MariaDB settings file both sides share.

pub(crate) mod config;
pub(crate) mod copy;
pub(crate) mod source;
pub(crate) mod sql;
pub(crate) mod worker;

use std::{
    fs,
    io::Write,
    path::{Path, PathBuf},
    sync::{Mutex, MutexGuard},
};

use serde::{Deserialize, Serialize, de::DeserializeOwned};

use crate::platform;

/// Every state file is read, changed and written back as a whole.
static STATE: Mutex<()> = Mutex::new(());

pub(crate) fn lock<T>(mutex: &Mutex<T>) -> MutexGuard<'_, T> {
    mutex.lock().unwrap_or_else(|error| error.into_inner())
}

/// A site database and the account the site's own config signs in with.
#[derive(Clone, Debug, Serialize, Deserialize, PartialEq)]
pub(crate) struct Database {
    pub name: String,
    #[serde(default)]
    pub user: String,
    #[serde(default)]
    pub password: String,
}

/// `<state>/standby/{sources,copies}/<id>.json`, owner-only: they hold
/// passwords.
pub(crate) struct Store {
    root: PathBuf,
}

impl Store {
    pub(crate) fn system() -> Self {
        Self { root: platform::paths().state_dir().join("standby") }
    }

    #[cfg(test)]
    pub(crate) fn at(root: &Path) -> Self {
        Self { root: root.to_path_buf() }
    }

    pub(crate) fn root(&self) -> &Path {
        &self.root
    }

    fn path(&self, kind: &str, id: &str) -> PathBuf {
        self.root.join(kind).join(format!("{id}.json"))
    }

    pub(crate) fn read<T: DeserializeOwned>(&self, kind: &str, id: &str) -> Option<T> {
        serde_json::from_slice(&fs::read(self.path(kind, id)).ok()?).ok()
    }

    pub(crate) fn list<T: DeserializeOwned>(&self, kind: &str) -> Vec<T> {
        let mut paths: Vec<PathBuf> = fs::read_dir(self.root.join(kind))
            .map(|entries| entries.flatten().map(|entry| entry.path()).collect())
            .unwrap_or_default();
        paths.retain(|path| path.extension().is_some_and(|extension| extension == "json"));
        paths.sort();
        paths.iter().filter_map(|path| serde_json::from_slice(&fs::read(path).ok()?).ok()).collect()
    }

    pub(crate) fn write<T: Serialize>(&self, kind: &str, id: &str, value: &T) -> Result<(), String> {
        let _guard = lock(&STATE);
        self.put(kind, id, value)
    }

    /// Changes what is stored now, so two writers never undo each other.
    pub(crate) fn update<T: Serialize + DeserializeOwned>(&self, kind: &str, id: &str, change: impl FnOnce(&mut T)) -> Result<T, String> {
        let _guard = lock(&STATE);
        let mut value: T = self.read(kind, id).ok_or("This standby copy does not exist on this server.")?;
        change(&mut value);
        self.put(kind, id, &value)?;
        Ok(value)
    }

    pub(crate) fn remove(&self, kind: &str, id: &str) {
        let _guard = lock(&STATE);
        let _ = fs::remove_file(self.path(kind, id));
    }

    fn put<T: Serialize>(&self, kind: &str, id: &str, value: &T) -> Result<(), String> {
        let bytes = serde_json::to_vec_pretty(value).map_err(|error| error.to_string())?;
        write_private(&self.path(kind, id), &bytes)
    }
}

/// Writes an owner-only file whole: a crash leaves the old one.
pub(crate) fn write_private(path: &Path, bytes: &[u8]) -> Result<(), String> {
    let folder = path.parent().ok_or("The state file has no folder.")?;
    platform::files().create_dir_private(folder).map_err(|error| error.to_string())?;
    let temporary = path.with_extension("tmp");
    let _ = fs::remove_file(&temporary);
    let written = platform::files()
        .create_private(&temporary)
        .map_err(|error| error.to_string())
        .and_then(|mut file| file.write_all(bytes).and_then(|_| file.sync_all()).map_err(|error| error.to_string()))
        .and_then(|_| fs::rename(&temporary, path).map_err(|error| error.to_string()));
    if written.is_err() {
        let _ = fs::remove_file(&temporary);
    }
    written.map_err(|error| format!("Unable to write {}: {error}", path.display()))
}

/// The panel's UUID for a copy, the same on both servers.
pub(crate) fn check_id(id: &str) -> Result<(), String> {
    let valid = id.len() == 36 && id.bytes().all(|byte| byte.is_ascii_hexdigit() || byte == b'-');
    if valid { Ok(()) } else { Err("Invalid standby id.".into()) }
}

/// Letters and digits of the id, for names MariaDB keeps.
pub(crate) fn short(id: &str) -> String {
    id.chars().filter(char::is_ascii_hexdigit).take(16).collect::<String>().to_ascii_lowercase()
}

pub(crate) fn check_owner(owner: &str) -> Result<(), String> {
    let valid = !owner.is_empty()
        && owner.len() <= 64
        && !owner.starts_with('-')
        && owner.bytes().all(|byte| byte.is_ascii_lowercase() || byte.is_ascii_digit() || byte == b'_' || byte == b'-');
    if valid && owner != "root" && owner != "system" { Ok(()) } else { Err("Invalid website owner.".into()) }
}

/// Names go into SQL and into the settings file, so only plain ones.
pub(crate) fn check_databases(databases: &[Database]) -> Result<(), String> {
    for database in databases {
        let plain = |value: &str, limit: usize| {
            !value.is_empty() && value.len() <= limit && value.bytes().all(|byte| byte.is_ascii_alphanumeric() || byte == b'_' || byte == b'-')
        };
        if !plain(&database.name, 64) {
            return Err(format!("The database name {:?} cannot be replicated.", database.name));
        }
        if !database.user.is_empty() && !plain(&database.user, 80) {
            return Err(format!("The database user {:?} cannot be used.", database.user));
        }
        if crate::database::is_protected(&database.name, &database.user) {
            return Err(format!("{} belongs to the panel or the system and is never replicated.", database.name));
        }
    }
    Ok(())
}

pub(crate) fn now() -> String {
    chrono::Utc::now().to_rfc3339_opts(chrono::SecondsFormat::Secs, true)
}

pub(crate) fn tool(name: &str) -> Result<PathBuf, String> {
    ["/usr/bin", "/usr/local/bin", "/bin"]
        .iter()
        .map(|folder| Path::new(folder).join(name))
        .find(|path| path.is_file())
        .ok_or_else(|| format!("{name} is not installed on this server."))
}

#[cfg(test)]
mod tests {
    use super::*;

    fn database(name: &str, user: &str) -> Database {
        Database { name: name.into(), user: user.into(), password: "x".into() }
    }

    #[test]
    fn names_that_could_leave_their_quotes_are_refused() {
        assert!(check_databases(&[database("shop_db", "shop_user")]).is_ok());
        for name in ["", "a`b", "a b", "a.b", "a%", "a'b", "mysql", "information_schema"] {
            assert!(check_databases(&[database(name, "u")]).is_err(), "{name}");
        }
        assert!(check_databases(&[database("shop", "root")]).is_err());
        assert!(check_databases(&[database("shop", "a'b")]).is_err());
    }

    #[test]
    fn only_a_uuid_names_a_copy() {
        assert!(check_id("0b9f6a52-5d3c-4c55-9a57-1f6f2c1f0a11").is_ok());
        for id in ["", "../../etc/passwd", "0b9f6a52"] {
            assert!(check_id(id).is_err(), "{id}");
        }
        assert_eq!(short("0b9f6a52-5d3c-4c55-9a57-1f6f2c1f0a11"), "0b9f6a525d3c4c55");
    }

    #[test]
    fn a_system_account_is_never_a_site() {
        assert!(check_owner("shop_example_com").is_ok());
        for owner in ["", "root", "system", "-x", "a/b", "A"] {
            assert!(check_owner(owner).is_err(), "{owner}");
        }
    }

    #[test]
    fn an_update_keeps_what_it_does_not_change() {
        let folder = tempfile::tempdir().unwrap();
        let store = Store::at(folder.path());
        store.write("copies", "a", &database("one", "u")).unwrap();
        store.update::<Database>("copies", "a", |value| value.user = "v".into()).unwrap();
        assert_eq!(store.read::<Database>("copies", "a").unwrap(), database("one", "v"));
        assert_eq!(store.list::<Database>("copies").len(), 1);
        store.remove("copies", "a");
        assert!(store.read::<Database>("copies", "a").is_none());
    }
}
