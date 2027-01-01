# Lumora Guestbook

A lightweight, self-hosted PHP guestbook for personal sites, fanlistings,
and hobby fansites. Visitors sign a book, the owner moderates/replies/bans,
and the whole thing can be completely reskinned without touching PHP.

## Requirements

- PHP 8.3, 8.4, 8.5, or 8.6, with the `pdo_mysql` and `mbstring` extensions.
  Updates and full backups from the admin panel also need `zip`, and
  checking GitHub for updates needs `openssl`. Most hosts enable all four.
- MySQL 5.7+ or MariaDB 10.3+
- A web server capable of serving PHP (Apache with `mod_rewrite` recommended
  — an `.htaccess` file is included)

## Installation

1. Upload the contents of this directory to your server.
2. Create a MySQL/MariaDB database and a user with full privileges on it.
3. Visit `index.php` (or go straight to `install/index.php`) in your
   browser — before a `config/config.php` exists, the front page redirects
   to the installer automatically. Follow the wizard: it tests your
   database connection, creates the schema, creates your admin account,
   and writes `config/config.php`. The Website URL field pre-fills with a
   guess based on the domain you're installing on; edit it if your
   guestbook is hosted somewhere other than the site it belongs to.
   If the server's PHP version is too old, the installer says so and stops
   before changing anything.
4. When the wizard finishes, click **Finish & Remove Installer** — this
   deletes the `install/` directory for you. A leftover installer is a
   security surface on a deployed site, so don't skip this step.
5. Visit `index.php` to see your new guestbook, and `admin/index.php` to
   log in and moderate it.

## Directory Structure

```
LumoraGuestbook/
├── index.php              Public guestbook (list + sign form)
├── reset-password.php      Emergency admin password reset (no login needed,
│                            deletes itself after use — see docs/TROUBLESHOOTING.md)
├── bootstrap.php           Loaded by every public entry point
├── core-paths.php          Filesystem/URL path constants
├── version.php
├── config/
│   └── config.sample.php   Template — install/index.php writes the real config.php
├── include/
│   ├── functions.php       Stateless utilities (h(), CSRF helpers, etc.)
│   ├── db/
│   │   └── GuestbookDB.php PDO connection + prepared-statement helpers
│   └── services/            EntryService, SpamService, AuthService,
│                            GuestbookConfig, ThemeRenderer,
│                            InstallPingService
├── install/                 Installer wizard (deletes itself when finished)
├── admin/                   Admin login, moderation, settings, self-update
│   ├── update.php           Check GitHub for updates, install via GitHub or a manual ZIP
│   └── assets/update.js     Drives the update pipeline's progress UI
├── themes/
│   ├── default/             Plain, modern, functional
│   └── classic-fansite/     Deep-purple fansite look, shared design language
│                            with Lumora Gallery's/Press's own classic-fansite themes
└── docs/                    CHANGELOG, HISTORY, TROUBLESHOOTING, THEME-DEVELOPMENT
```

## Features

- Sign the book with name, message, optional email/website, optional
  private entries
- Admin moderation: approve, delete, reply, ban by IP; optional "Remember
  me" persistent login; admin login is rate-limited per IP
- Honeypot + time-trap + banned-IP-list + optional logic-question spam
  defenses — all plain, readable code, nothing obfuscated
- Fully themeable public pages via `{TOKEN}` templates and CSS custom
  properties (`--lum-` prefix), shared with Lumora Gallery and Lumora Press
  for a consistent multi-app fansite look
- Dark mode support built into every canonical theme

## Themes

Two canonical themes ship with core: `default` (plain, modern, functional)
and `classic-fansite` (a deep-purple banner/nav/footer shell around a light
content panel, in the style of 2000s–2010s fandom sites — shares design
language with Lumora Gallery's and Lumora Press's own `classic-fansite`
themes). Pick one in Admin → Settings. See `docs/THEME-DEVELOPMENT.md` for
the template token reference and CSS conventions if you want to build your
own.

## Updating

The **Updates** page in the admin panel (`admin/update.php`) checks GitHub
Releases for newer versions and shows the release notes right there. The
owner admin account can then update in either of two ways:

- **Via GitHub** — downloads the release ZIP, verifies its checksum (when
  the release provides one), backs up `config.php` and the database, and
  replaces application files.
- **Manual ZIP upload** — for a server that can't reach GitHub directly;
  upload a release ZIP and it goes through the same process from the
  download step onward.

Both paths back up `config.php` and the database before touching anything,
and offer a rollback (of config + database only — file changes are not
rolled back, so keep your own server-level backup as well) if something
goes wrong partway through. If an update session is interrupted (browser
closed, connection dropped) the Updates page detects the stuck session and
offers **Resume**, continuing from whichever stage it last completed
instead of starting over — the same Abort/Roll Back controls remain
available if it looks unrecoverable.

A release can declare the minimum PHP version it needs via a `min_php` key
in its `version.php` (e.g. `'min_php' => '8.3.0'`). If the server's PHP
version doesn't meet it, the update stops automatically before any
application files are replaced.

## Privacy: Anonymous Install Ping

Lumora Guestbook includes an opt-in, off-by-default mechanism to anonymously
count active installs. This provides the developer with a rough,
privacy-respecting understanding of real-world adoption, including which
PHP versions are still in active use — useful for deciding when support for
an older PHP version can be safely phased out.

- **Off by default.** Nothing is ever sent unless you explicitly enable
  **Anonymous install ping** in Admin → Settings → Privacy.
- **What is sent, and nothing else:**
  - A randomly generated install ID, created the first time the feature is
    enabled. It has no relationship to your domain, guestbook entries,
    admin account, or any other data — there is no way to trace it back to
    your specific site from the ping alone.
  - Your installed Lumora Guestbook version.
  - Your PHP version.
- **What is never sent:** your domain or site title, admin email, entry
  content, visitor data, or anything else.
- **Cadence.** The ping fires once immediately when you enable the
  feature, then at most roughly once a month afterward. It never fires on
  every page load.
- **Independence from the update checker.** This uses a completely
  separate request from the version-update check described above
  (`UpdateService`) — enabling or disabling one never affects the other.
- **Failure handling.** If the request fails for any reason (network
  issue, unreachable endpoint, etc.), it fails silently. It never shows an
  error and never blocks any admin action.
- **Disabling it** at any time in Admin → Settings simply stops all future
  pings; the previously generated install ID is left in place (but unused)
  so re-enabling later doesn't change your install's identifier.

## License

Lumora Guestbook is free software, released under the **GNU General Public License v3.0 only** (`GPL-3.0-only`).

### Your rights

- **Use** — run Lumora Guestbook for any purpose.
- **Study** — read and learn from the source code.
- **Share** — redistribute copies to others.
- **Modify** — adapt the code to suit your needs.

### Your obligations when distributing

- Provide the complete corresponding source code (or a written offer to do so).
- Preserve all existing copyright notices and license headers.
- Distribute any modified versions under the same GPL-3.0 terms.
- Include a copy of the `LICENSE` file with every distribution.

The full license text is in the [`LICENSE.md`](LICENSE.md) file at the root of the repository, and online at <https://www.gnu.org/licenses/gpl-3.0.html>.
