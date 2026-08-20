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

If outbound mail doesn't work on your host, fall back to a manual SQL
`UPDATE`:

```sql
UPDATE lgb_admins SET password_hash = '<new hash>' WHERE username = 'yourusername';
```

Generate `<new hash>` with `php -r "echo password_hash('newpassword', PASSWORD_DEFAULT);"`.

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

## The old gbook script's `entries.txt` — can I import it?

Not automatically. There is no migration tool for the flat-file gbook190
format at this time (see TODO.md for whether one gets prioritized). Old
guestbook signatures would need to be imported into `lgb_entries` by hand
or with a one-off script.
