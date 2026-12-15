# Standby servers

**Backups → Standby servers** keeps a live copy of a website on a second
dPanel. If the website's own server is lost, the second one takes over with
the data it has already received. Only admins can use it.

A standby copy is **not a backup**. Whatever is deleted or overwritten on the
main server is deleted or overwritten on the standby too. Keep
[backups](backups.md) running, and keep them on a third place.

## What is copied

| | How | How far behind |
| --- | --- | --- |
| MariaDB databases of the website and its subdomains | MariaDB's binlog replication, filtered to those databases | Usually under a second |
| The site user's home (files, uploads, `.env`, SQLite files) | rsync, only what changed | The interval you choose, 15 seconds to 15 minutes |

Not copied: PostgreSQL, MongoDB and databases on another host (the page names
them), mail, DNS zones, cron jobs, FTP accounts, SSL certificates, and
Node.js, Python and Docker apps. `.ssh` and `.trash` in the home are left out.

## What both servers need

- Linux servers with the same dPanel version, `rsync`, and MariaDB of the same
  or a newer version on the standby. MySQL is not supported.
- The standby must reach the main server's SSH port. MariaDB is not opened to
  the network.
- The main server's `sshd` must allow public keys and port forwarding for the
  account `dpanel-standby`. The page says so when it does not.
- With SELinux enforcing on the standby, MariaDB must be allowed to connect to
  the tunnel's local port: `setsebool -P mysql_connect_any 1`.

## Setting up

Do this on the **standby** server.

1. Link the main server's panel under Migrate → DPanel to DPanel, with a token
   that has **Live migration: Write** (see [panel-link.md](panel-link.md)).
2. Open Backups → Standby servers → **Add standby copy** and choose the website.
3. If the panel's address is not the server itself (a proxy or CDN in front),
   enter the main server's SSH address.
4. Replication needs MariaDB's binlog on the main server. If it is off, tick
   the box to turn it on. **MariaDB restarts there once**, so every website's
   database is away for a few seconds. The binlog keeps 7 days of changes; make
   sure the disk has room for them.

The website is made here if it is missing, with the same system user and
paths. While it is a copy, its databases are read-only here.

## When the main server is lost

After three minutes without an answer the admin gets a notification. dPanel
does not switch by itself: when only the network between the two servers is
down, both would take writes and the data would drift apart.

1. Open the copy and press **Take over**, then type the domain.
   - Main server gone: everything received so far is applied, then the website
     may write here. Changes from the last moments may be missing.
   - Main server still there (a planned move): its website becomes read-only,
     the last changes come over, then this server takes over. If they cannot be
     copied, nothing is switched.
2. Point the domain's DNS at this server. A low TTL (300 seconds) set
   beforehand makes this quick.
3. Turn on SSL for the website.

When the old server comes back, its copy is made read-only within a minute so
nothing new is saved there by mistake.

## Going back

On the **old** server, link the panel that now runs the website and add a
standby copy of it, confirming that the old files and databases are replaced.
Once it follows, press **Take over** there.

To use the old server's data as it is instead, press **Allow writes again**
on its Standby servers page.

## When a copy stops following

The page shows MariaDB's reason, and the admin gets a notification. **Rebuild**
copies the website again from the start; until that has finished, this server
cannot take over. Rebuild is also needed after a database is added to the
website, or when the standby was away longer than the binlog is kept.

## Security

- The standby signs in as `dpanel-standby`, an account with no shell. Its key
  may only forward to MariaDB and to dPanel's read-only rsync on loopback.
- The host key is taken over the panels' HTTPS connection, and no other is
  accepted.
- MariaDB has no per-database right to follow a binlog: the replication
  account could read the changes of **every** database on the main server.
  Only link a standby you trust as much as the main server itself.

## How it works

dRust on the standby does the copying (`drust/src/standby`) and carries on
without the panel. Each copy has one SSH tunnel and one named replication
connection. `90-dpanel-standby.cnf` holds each connection's filter, so it
survives a restart of MariaDB; replication never starts without it. Every copy
reads the main server's whole binlog, so many copies of one busy server use
that much more traffic.

The panel runs `standby:check` every minute for notifications and to finish a
takeover. The two panels talk through `/api/v1/migration/standby/…`.
