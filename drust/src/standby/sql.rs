//! Talking to a MariaDB server through its own client. SQL goes in on stdin
//! and passwords in the environment, so `ps` shows neither.

use std::{
    collections::BTreeMap,
    fs::File,
    io::Write,
    path::Path,
    process::{Command, Stdio},
};

use crate::platform::{self, paths::Tool};

/// How to reach one server: this one as its admin, or the main one through
/// the tunnel.
#[derive(Clone, Debug)]
pub(crate) struct Server {
    args: Vec<String>,
    password: String,
}

impl Server {
    /// This machine's server, as root over the local socket.
    pub(crate) fn local() -> Self {
        Self { args: vec!["--protocol=socket".into()], password: String::new() }
    }

    /// A server on a loopback port: the tunnel's end.
    pub(crate) fn tunnel(port: u16, user: &str, password: &str) -> Self {
        Self {
            args: vec!["--protocol=tcp".into(), "--host=127.0.0.1".into(), format!("--port={port}"), format!("--user={user}")],
            password: password.into(),
        }
    }

    #[cfg(test)]
    pub(crate) fn socket(path: &Path) -> Self {
        Self { args: vec!["--no-defaults".into(), format!("--socket={}", path.display()), "--user=root".into()], password: String::new() }
    }

    fn client(&self) -> Command {
        let paths = platform::paths();
        let program = paths.binary(Tool::Mariadb).unwrap_or_else(|_| paths.binary_or_name(Tool::Mysql));
        let mut command = Command::new(program);
        command.args(&self.args).arg("--connect-timeout=10").arg("--batch");
        if !self.password.is_empty() {
            command.env("MYSQL_PWD", &self.password);
        }
        command
    }

    fn feed(mut command: Command, sql: &str) -> Result<String, String> {
        let mut child = command
            .stdin(Stdio::piped())
            .stdout(Stdio::piped())
            .stderr(Stdio::piped())
            .spawn()
            .map_err(|error| format!("cannot run the MariaDB client: {error}"))?;
        // A refused login closes stdin early; its own message says why.
        let _ = child.stdin.take().map(|mut stdin| stdin.write_all(sql.as_bytes()));
        let output = child.wait_with_output().map_err(|error| error.to_string())?;
        if !output.status.success() {
            return Err(String::from_utf8_lossy(&output.stderr).trim().to_string());
        }
        Ok(String::from_utf8_lossy(&output.stdout).into_owned())
    }

    pub(crate) fn run(&self, sql: &str) -> Result<(), String> {
        Self::feed(self.client(), sql).map(drop)
    }

    /// Rows of columns, as text.
    pub(crate) fn rows(&self, sql: &str) -> Result<Vec<Vec<String>>, String> {
        let mut command = self.client();
        command.args(["--raw", "--skip-column-names"]);
        let text = Self::feed(command, sql)?;
        Ok(text.lines().map(|line| line.split('\t').map(str::to_string).collect()).collect())
    }

    pub(crate) fn value(&self, sql: &str) -> Result<String, String> {
        Ok(self.rows(sql)?.into_iter().next().and_then(|row| row.into_iter().next()).unwrap_or_default())
    }

    /// One wide row by column name, for the `SHOW … STATUS` statements.
    pub(crate) fn record(&self, statement: &str) -> Result<BTreeMap<String, String>, String> {
        let mut command = self.client();
        command.arg("--raw");
        Ok(parse_record(&Self::feed(command, &format!("{statement}\\G\n"))?))
    }

    /// A dump of `databases` at one moment, with the binlog position of that
    /// moment in its header.
    pub(crate) fn dump(&self, databases: &[&str], target: &Path) -> Result<(), String> {
        let file = platform::files().create_private(target).map_err(|error| error.to_string())?;
        let mut command = Command::new(platform::paths().binary_or_name(Tool::Mysqldump));
        command.args(&self.args);
        if !self.password.is_empty() {
            command.env("MYSQL_PWD", &self.password);
        }
        let output = command
            .args(["--single-transaction", "--quick", "--master-data=2", "--routines", "--triggers", "--events", "--hex-blob", "--databases"])
            .args(databases)
            .stdout(Stdio::from(file))
            .stderr(Stdio::piped())
            .output()
            .map_err(|error| format!("cannot run mysqldump: {error}"))?;
        if !output.status.success() {
            return Err(format!("The databases could not be read: {}", String::from_utf8_lossy(&output.stderr).trim()));
        }
        Ok(())
    }

    /// Loads a dump without writing it to this server's own binlog.
    pub(crate) fn load(&self, dump: &Path) -> Result<(), String> {
        let file = File::open(dump).map_err(|error| error.to_string())?;
        let output = self
            .client()
            .arg("--init-command=SET SESSION sql_log_bin=0")
            .stdin(Stdio::from(file))
            .stdout(Stdio::null())
            .stderr(Stdio::piped())
            .output()
            .map_err(|error| format!("cannot run the MariaDB client: {error}"))?;
        if !output.status.success() {
            return Err(format!("The databases could not be loaded here: {}", String::from_utf8_lossy(&output.stderr).trim()));
        }
        Ok(())
    }
}

fn parse_record(text: &str) -> BTreeMap<String, String> {
    text.lines()
        .filter_map(|line| line.trim_start().split_once(':'))
        .map(|(name, value)| (name.trim().to_string(), value.trim().to_string()))
        .collect()
}

pub(crate) fn quote(value: &str) -> String {
    format!("'{}'", value.replace('\\', "\\\\").replace('\'', "''"))
}

/// `(file, position)` out of a dump made with `--master-data=2`.
pub(crate) fn dump_position(dump: &Path) -> Result<(String, u64), String> {
    use std::io::{BufRead, BufReader};
    let file = File::open(dump).map_err(|error| error.to_string())?;
    BufReader::new(file)
        .split(b'\n')
        .take(200)
        .flatten()
        .find_map(|line| position_in(&String::from_utf8_lossy(&line)))
        .ok_or_else(|| "The dump does not say which binlog position it was taken at.".into())
}

fn position_in(line: &str) -> Option<(String, u64)> {
    let (_, rest) = line.split_once("MASTER_LOG_FILE='")?;
    let (file, rest) = rest.split_once('\'')?;
    let (_, rest) = rest.split_once("MASTER_LOG_POS=")?;
    let digits: String = rest.chars().take_while(char::is_ascii_digit).collect();
    let safe = !file.is_empty() && file.bytes().all(|byte| byte.is_ascii_alphanumeric() || b"._-".contains(&byte));
    safe.then_some(())?;
    Some((file.to_string(), digits.parse().ok()?))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn the_position_comes_from_the_dump_header() {
        assert_eq!(
            position_in("-- CHANGE MASTER TO MASTER_LOG_FILE='dpanel-bin.000001', MASTER_LOG_POS=2839;"),
            Some(("dpanel-bin.000001".into(), 2839))
        );
        assert_eq!(position_in("-- MASTER_LOG_FILE='a;b', MASTER_LOG_POS=1;"), None);
        assert_eq!(position_in("CREATE TABLE t (i int);"), None);
    }

    #[test]
    fn a_vertical_row_keeps_colons_in_its_values() {
        let row = parse_record("*** 1. row ***\n   Last_IO_Error: error: connect to 'x:1'\n  Slave_IO_Running: No\n");
        assert_eq!(row["Last_IO_Error"], "error: connect to 'x:1'");
        assert_eq!(row["Slave_IO_Running"], "No");
    }

    #[test]
    fn quotes_and_backslashes_stay_inside_the_string() {
        assert_eq!(quote(r"a'b\c"), r"'a''b\\c'");
    }
}
