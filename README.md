# Lumora Guestbook

A lightweight, self-hosted PHP guestbook for personal sites, fanlistings,
and hobby fansites. Visitors sign a book, the owner moderates/replies/bans,
and the whole thing can be completely reskinned without touching PHP.

## Requirements

- PHP 8.2, 8.3, or 8.4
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
4. When the wizard finishes, click **Finish & Remove Installer** — this
   deletes the `install/` directory for you. A leftover installer is a
   security surface on a deployed site, so don't skip this step.
5. Visit `index.php` to see your new guestbook, and `admin/index.php` to
   log in and moderate it.

## Directory Structure

```
LumoraGuestbook/
├── index.php              Public guestbook (list + sign form)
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
│                            GuestbookConfig, ThemeRenderer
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
in its `version.php` (e.g. `'min_php' => '8.2.0'`). If the server's PHP
version doesn't meet it, the update stops automatically before any
application files are replaced.

## License

GPL-3.0-or-later. See `LICENSE.md`.
