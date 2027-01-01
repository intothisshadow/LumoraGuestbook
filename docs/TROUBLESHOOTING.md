# Troubleshooting

## "Lumora Guestbook is not installed yet" after running the installer

`config/config.php` wasn't written successfully. Check that `config/` is
writable by the web server user, then re-run `install/index.php`.

On a local dev box where the app is checked out as your own user but
served by a different web server user (e.g. files owned by `youruser`, Apache/
PHP-FPM running as `www-data`), plain Unix permissions can't grant the web
server user write access without also loosening things for every other
local user. Use a POSIX ACL instead, matching how the Lumora Gallery and
Lumora Press preview installs are set up — and grant it **both
directions**, not just the web server user:

```bash
setfacl -R -m u:www-data:rwx -m u:youruser:rwx -m d:u:www-data:rwx -m d:u:youruser:rwx config
setfacl -R -m u:www-data:rwx -m u:youruser:rwx -m d:u:www-data:rwx -m d:u:youruser:rwx storage
```

(Substitute your own username for `youruser`.)

**Why both directions matter:** granting only `www-data` fixes the
installer/admin-panel-via-browser case, but leaves any file `www-data`
creates (a fresh `config.php` if you ever re-run the installer, PHP
session files, log files) unreadable/unwritable by your own CLI scripts —
this bit us directly during development: a Full Backup created fine via
the browser, but a CLI test script run as the dev user couldn't read a
session file `www-data` had created moments earlier during real browser
testing. The `d:` (default) entries matter as much as the immediate `-m`
ones: they make any file created later inside `config/`/`storage/`
inherit the same grants, instead of the fix silently stopping working the
next time something new is created there.

**Two things the recursive command above won't fix:**

- **Files that already existed with the wrong owner before you ran it.**
  `setfacl`/`chown` both require already owning the file (or root), so a
  `www-data`-owned `config.php` from before the fix stays stuck. For a
  small file, the practical fix is to read it, delete it, and write it
  back out as yourself (`cat -> rm -> write`) so it's recreated fresh and
  inherits the new default ACL. Also check the *effective* permissions
  with `getfacl <file>` afterward, not just the ACL entries — a file's ACL
  `mask` can silently cap a named grant back down to read-only depending
  on the mode it was created with; `setfacl -m mask::rwx <file>` fixes
  that specifically if you see `#effective:r--` next to an entry that
  should be `rwx`.
- **PHP session files (`storage/sessions/sess_*`), deliberately.** PHP's
  session handler creates these at mode `0600` and recalculates the ACL
  mask on every write, so they stay locked to whichever user's PHP
  process owns them regardless of the default ACL above — don't fight
  this. Deliberately: a session file being unreadable by any other local
  user is the same security property you want in real production, not a
  dev-environment inconvenience to route around. If you need to inspect
  one, use `sudo -u www-data cat <file>` for that one occasion instead of
  loosening the directory's session-file permissions generally. Stale
  session files (no active session behind them) are safe to just delete.

## Is `config/config.php` readable by anyone else on this server?

It holds your database password and the app's `app_key` — worth checking
once after install, especially on shared hosting where other customers'
accounts run on the same physical machine. `config/.htaccess` only blocks
*direct HTTP requests* to it; it does nothing against another local
account on the same host reading it straight off disk if the file's own
Unix permissions allow it.

The installer (and a rolled-back self-update, which restores this file
from its pre-update backup) both set it to `0640` — owner read/write,
group read, no access for anyone else — automatically. Verify with:

```bash
stat -c "%a %U:%G" config/config.php
```

`640` is correct. If it shows `644`, `664`, or anything with the last
digit non-zero (`chmod`-speak for "world-readable"), fix it by hand:

```bash
chmod 640 config/config.php
```

**On a local dev box with the same owner/web-server-user split described
above** (files owned by `youruser`, served by `www-data`, not in the same
group): the automatic `0640` grants read access to *the file's own group*,
which only helps the web server if `www-data` happens to be a member of
that group. If it isn't, `0640` alone leaves the site broken — every
request fails with "Permission denied" trying to read `config/config.php`
(check your web server's own error log, not `storage/logs/error.log`,
since the app can't even bootstrap far enough to write there). This bit us
directly: applying the file-permission hardening to an existing preview
install broke it immediately. Fix with the same ACL approach as above,
scoped to just this one file:

```bash
setfacl -m u:www-data:r config/config.php
```

A **fresh** install/self-update on a box that already has the recursive
`config/` ACL from the section above set up won't hit this — `config.php`
inherits the default ACL entry automatically when it's created, and
`chmod(0640)` only recalculates the ACL *mask* (capping the effective
permission), it doesn't remove the entry itself. This only bites an
existing `config.php` that predates that ACL setup.

## Two installs on the same domain sign each other out

If you run more than one Guestbook install under the same domain (a
production site and a `/demo/` install, say), and logging into one admin
panel silently logs you out of the other, this was a real bug (LGB-028)
now fixed — but only for installs that install (or reinstall) *after* the
fix landed. An install's `session_name` is written once, into
`config/config.php`, at install time; there's no code path that rewrites
an already-installed site's config file on its own.

For an existing install still showing the old shared `'LGB_SESSION'`
name, fix it by hand — edit `config/config.php` and change the
`session_name` line to something unique to that install, e.g.:

```php
'session_name' => 'LGB_SESSION_' . substr(hash('crc32b', 'myproductionguestbook'), 0, 8),
```

replacing `'myproductionguestbook'` with your own string — any text that's
distinct to this install — or just any distinct literal string per install
(`'LGB_SESSION_PROD'` vs. `'LGB_SESSION_DEMO'`, say) — the exact value
doesn't matter, only that every install on the same domain has a different
one. Do this for **every**
install sharing the domain, not just one (two installs both still on the
old literal `'LGB_SESSION'` will still collide with each other even after
fixing a third). Every admin currently logged into that install will be
signed out the next time they load a page (the session cookie name just
changed), which is expected.

## Installer says "This server's PHP version is too old"

Lumora Guestbook needs PHP 8.3 or newer. The installer shows the version it
found and stops before creating any database tables or writing
`config/config.php`, so there is nothing to clean up.

Most hosts let you switch versions in the control panel (look for "PHP
version", "Select PHP Version", or "MultiPHP Manager"); otherwise, ask your
host. Then reload the installer. If it still shows the old version, check
that you changed it for the right domain or folder: many hosts set it
separately for each one.

## Installer says it can't connect to the database

Double-check host, port, database name, username, and password. If your
host uses a non-standard MySQL port or requires a Unix socket, you may need
to edit `config/config.sample.php`'s DSN construction
(`include/db/GuestbookDB.php`) directly rather than relying on the wizard's
host/port fields.

## Admin login page keeps rejecting a password I'm sure is correct

Admin passwords are case-sensitive and stored as `password_hash()` output —
there is no way to recover a forgotten password from the database directly.

Use the **Forgot password?** link on the admin login page first — it emails
a reset link (valid for 60 minutes) to the email address on file for that
admin account, via `AuthService::requestPasswordReset()`. It only works if
outbound mail (`mail()`) is functional on the host and the account already
has an email set (Admin → My Account, or upgraded from before the email
column existed).

If outbound mail doesn't work on your host — the common case on local
dev — upload `reset-password.php` (it ships in the guestbook root
alongside `index.php`) via FTP or your hosting file manager if it isn't
there already, then open it directly in a browser: no login needed. Pick
the admin account from the list, set a new password, and it takes effect
immediately — no email or SSH/terminal access needed. Reaching this file
at all is the only "authentication" it has (same trust model as
`install/index.php`), so it deletes itself after a successful reset; if
it can't (e.g. the file's owner doesn't match the web server's user),
delete it manually right away.

If even FTP/file-manager access isn't available, fall back to a manual
SQL `UPDATE`:

```sql
UPDATE lgb_admins SET password_hash = '<new hash>' WHERE username = 'yourusername';
```

Generate `<new hash>` with `php -r "echo password_hash('newpassword', PASSWORD_DEFAULT);"`.
This bypasses the reset-token flow entirely, so unlike the two options
above it doesn't expire or require the account to have an email set.

## Notification or password reset emails never arrive

Check `storage/logs/error.log`. A line ending in `failed (mail() returned
false)` means the server could not hand the email over. On PHP 8.5 and newer
there is a second line just before it, such as `mail(): Sendmail exited with
non-zero exit code 127`; 127 means no mail program is installed. Both lines
describe the same failure, and nothing else on the site is affected.

Ask your host to enable PHP's `mail()` function. If the log shows no error,
the email left the server, so check the spam folder.

## Entries aren't appearing after signing

If **Manually approve new entries** is enabled in Admin → Settings, new
entries sit under the "Pending Approval" filter in Admin → Entries until an
admin approves them. This is expected behavior, not a bug.

## I get a blank page or "Installation failed" during install

Check your server's own PHP error log — the installer runs before
`config/config.php` exists, so it can't use the app's own logging yet
(see the next entry for that). The most common causes are a MySQL user
missing `CREATE TABLE` privileges, or `config/` not being writable.

## The site shows "Something went wrong. Please try again later."

This is the generic message every uncaught error or exception falls back
to — deliberately never a stack trace or file path, since that could leak
sensitive detail to a visitor. The actual cause is logged to
`storage/logs/error.log` (not web-reachable — see `storage/.htaccess`),
including the full exception chain and stack trace where applicable.
Check that file first. Common causes: the MySQL credentials in
`config/config.php` are stale (a password changed, a database moved), or
`storage/sessions/` isn't writable by the web server user.

