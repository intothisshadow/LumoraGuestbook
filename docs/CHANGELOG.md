# Changelog

All notable changes to Lumora Guestbook are documented here. Of the two
theme categories, only the canonical themes (`default`, `classic-fansite`)
are documented — bespoke reskins under `custom themes/` are not. Test
infrastructure (`PHP Test Suite/`) is not documented either.

## [0.4.0] — 2027-01-01

### Security

- The request's `Host` header is now validated before it is used in the notification emails' `From:` address or in the pre-install redirect. Anything other than a plain hostname (with optional port) falls back to `localhost`.
- The update system now validates everything it takes from settings and from GitHub before use: the repository name, the access token, release download URLs (https on GitHub hosts only), archive file names and version numbers. A malicious release can no longer write outside `storage/updates/`, and the cached release record is re-checked when it is read.
- Backup downloads and deletes now require the file to sit directly inside the backups folder; a sibling folder sharing the name prefix no longer passes.
- Notification email headers (`From`, `To`, `Subject`) have line breaks and control characters removed.
- A stored base URL or entry website that is not an http(s) URL is ignored instead of being used in links.
- The redirects after sign-up and to the installer are relative, so they no longer depend on the `Host` header.
- The theme setting is checked to be a plain folder name before the template is loaded.
- Admin update responses escape `<`, `>`, `&` and quotes inside their JSON and send `X-Content-Type-Options: nosniff`.

### Changed

- **PHP 8.3 is now the minimum required version.** PHP 8.2 reached the end of its security support on December 31, 2026 and is no longer tested or supported. On a server still running PHP 8.2, the updater stops before replacing any files; upgrade PHP first, then run the update.
- Supported PHP versions are now 8.3, 8.4, 8.5, and 8.6.
- The installer checks the server's PHP version first. On an unsupported version it shows the required and current versions instead of the form, and changes nothing.
- When the emergency `reset-password.php` can't delete itself, the reason is now written to `storage/logs/error.log`. The page still asks you to delete the file by hand.
- The update check no longer relies on a PHP feature that PHP 8.5 deprecated. It works the same on every supported version.
- The README now lists the PHP extensions Lumora Guestbook needs.
- Admin passwords are now stored with the same strong hash setting (bcrypt cost 12) on every PHP version; PHP 8.3 used a weaker default. Older passwords are upgraded automatically at the next login with the password. Nobody is signed out.

### Fixed

- Password reset links, the limit on repeated reset requests, and "Remember me" logins now work correctly when the server's timezone is not UTC. Ahead of UTC, such as in Finland, reset links expired immediately. Behind UTC, they stayed valid for hours too long and new requests were refused for hours.
- Times labeled "UTC" on Admin → Updates are now really shown in UTC.
- Crafted requests that send a list where a form expects text, such as `csrf_token[]=x`, now get the form's normal error message instead of an error page. In the admin, such a request could act on entry, ban or whitelist record #1. In the installer, it could show file paths if the server displays errors.

## [0.3.0] — 2026-08-21

### Added

- Opt-in anonymous install ping (LGB-032). A new, off-by-default
  **Privacy** section on Admin → Settings sends a minimal, anonymous ping
  (a randomly generated install ID, the Lumora Guestbook version, and the
  PHP version — nothing else) to a dedicated endpoint roughly once a
  month, so the maintainer can see a rough count of active installs and
  PHP-version adoption. Fails silently on any network error and never
  blocks an admin action. New `InstallPingService` class, deliberately
  independent of the existing GitHub update checker.
- Admin → Updates page: release notes now render a fuller Markdown subset
  (LGB-029) — headings, numbered lists, italics, fenced code blocks,
  nested bullet/numbered lists, and horizontal rules, on top of the
  existing links/bold/inline-code/flat-list support. Escaping still
  happens first, so raw HTML in a release body is never rendered.
- New `reset-password.php` (LGB-031): an emergency admin password reset
  in the guestbook root, for hosts where the mail-based "Forgot
  password?" flow can't be used. Uploaded via FTP and opened directly in
  a browser, no login required — the same trust model as
  `install/index.php` — and deletes itself after a successful reset. If
  it can't self-delete, or is left in place unused, the admin panel now
  warns on every page (same as the existing `install/`-still-present
  warning) with a one-click authenticated way to remove it. Self-updates
  also remove it automatically after replacing application files, the
  same way they already remove a reappeared `install/`.

### Changed

- Admin → Updates page: a release's full notes (LGB-030) are now
  collapsed behind a "Release Notes" toggle, closed by default, and
  scroll within their own capped-height box once opened, instead of
  always rendering expanded and pushing Update Settings/System
  Status/Update History far down the page on a release with a long
  changelog.

## [0.2.0] — 2026-08-21

### Added

- Admin login is now rate-limited per IP (LGB-SEC-002): 5 failed attempts
  within 15 minutes blocks further attempts from that address — even with
  the correct password — until the window ages out. A successful login
  clears that IP's failure history; a whitelisted IP is never rate-limited.
- Front page now redirects to `install/` instead of showing a plain "not
  installed" message when no `config/config.php` exists yet. The
  installer's Website URL field is also pre-filled with a guess detected
  from the request (scheme, host, and subdirectory) instead of starting
  blank — still a normal editable field, for a guestbook hosted on a
  different domain than the site it belongs to.
- Admin login "Remember me": a persistent, 30-day login cookie (split
  selector/validator token, hashed at rest, one per device — logging in
  elsewhere doesn't sign out another device). Rotates on every silent
  re-login and revokes every token for the account if a cookie is ever
  reused after being copied (tampered validator), matching Lumora
  Gallery's own remember-me design. Every remembered device is signed out
  automatically when the account's password changes.
- Admin → Updates page: a summary card at the top (installed version,
  database schema status, install path, update status, release channel,
  last checked, and update source/repository) for an at-a-glance view
  without scrolling — mirrors Lumora Gallery's own Updates page.
- `classic-fansite` canonical theme: a deep-purple banner/nav/footer shell
  around a light content panel, in the style of 2000s–2010s fandom sites,
  sharing design language with Lumora Gallery's and Lumora Press's own
  `classic-fansite` themes. Covers every public-facing component the
  `default` theme covers, with full dark-mode support.
- Initial application skeleton: PDO/MySQL schema (entries, admins,
  banned IPs, settings), installer wizard, public sign-and-view page,
  admin login/moderation/settings panel, and the `default` canonical
  theme with dark-mode support.
- Anti-spam: honeypot field, time-trap, banned-IP list, optional
  admin-configured logic question — all implemented as plain, auditable
  PHP (see `MEMORY.md`'s "No obfuscation, ever" agreement).
- Admin panel: "View Guestbook" link, and a warning banner (shown on every
  admin page) when the `install/` directory is still present after a
  successful install.
- Self-update system (`admin/update.php`): checks GitHub Releases for
  newer versions, and updates either by downloading a release directly or
  via a manually uploaded ZIP — both converge into the same staged
  pipeline (preflight, download, verify, backup, extract, validate,
  replace, migrate, cleanup). Backs up `config.php` and the database
  before replacing files, with a rollback option (config + database only —
  file changes are not rolled back) if a later stage fails. Updating via
  GitHub or uploading a ZIP requires the owner admin role.
- Admin panel: `admin/dashboard.php`, a post-login landing page with
  pending-approval/total-entry/version stat cards and the 5 most recent
  entries. Now the default page after logging in.
- IP whitelisting: `admin/banned-ips.php` is a new dedicated page (split
  out of Settings) for banning and whitelisting IP addresses by hand, not
  just via the entry moderation "Ban IP" action. A whitelisted IP always
  overrides a ban for the same address and can't be banned while
  whitelisted.
- Updates page: a System Status panel (PHP version, `ZipArchive`,
  `allow_url_fopen`, writability, free disk space), a standalone
  "Re-download Release" action to fetch and checksum a release ahead of
  installing it, a Full Backups panel (on-demand whole-codebase + database
  ZIP snapshots, keeping the last 3, downloadable from the admin panel),
  and a working "Automatically check for updates" setting.
- Admin password recovery: admin accounts now have an email address on
  file (collected during install, or backfilled via the new Admin →
  My Account page). "Forgot password?" on the admin login page sends a
  single-use, 60-minute reset link (`admin/forgot-password.php`,
  `admin/reset-password.php`) via `AuthService::requestPasswordReset()`/
  `resetPassword()`. The request form and the reset link both use generic
  responses regardless of whether the account exists, and a repeat request
  within a few minutes is rate-limited. My Account also lets an admin
  change their own password (current password required).
- Internal error logging: uncaught exceptions and PHP errors are now
  caught by handlers registered in `bootstrap.php`, logged in full detail
  to `storage/logs/error.log` (never web-reachable), and shown to
  visitors only as a generic "Something went wrong" message — never a
  stack trace or file path. Also closes a real gap found while verifying
  this: `mail()` fails completely silently on a host with no MTA
  configured (no PHP warning at all), so every `lgb_send_mail()` call site
  (new-entry notification, reply notification, password reset email) now
  checks its return value and logs a failure instead of losing it silently.
- Updates page: a stuck/orphaned update session (browser closed or
  connection dropped mid-update) can now be **resumed** from wherever it
  last left off, instead of only offering Abort/Roll Back — each stage is
  safe to re-run or retry in place. A release can also declare the minimum
  PHP version it needs via a `min_php` key in `version.php`; if the
  server's PHP doesn't meet it, the update stops automatically before any
  application files are replaced, and the "Re-download Release" action
  shows the requirement up front.

### Changed

- The "Powered by Lumora Guestbook" footer credit (`ThemeRenderer::poweredBy()`,
  shared by every theme) now links to the official project page
  (`https://coding.unloved-heart.net/scripts/lumoraguestbook`) instead of
  the raw GitHub repository.

### Fixed

- Updates page: the "Check for Updates Now" button only existed inside
  the branch of `admin/update.php` that required a cached release to
  already exist — a failed check with no prior successful one (e.g. a
  misconfigured repository returning a GitHub 404) left the error message
  showing with no way to retry from the UI at all. The button now always
  renders regardless of check status; "Re-download Release" and the
  Update-via-GitHub panel still only appear once real release data
  exists.
- Two independent installs on the same domain (e.g. a production site and
  a `/demo/` install) silently signed each other out (LGB-028): the
  session cookie name was config-driven in principle but every install's
  `config.php` held the exact same literal string, and both the session
  and "remember me" cookies were scoped to `Path: /` instead of the
  install's own subdirectory — logging into one install evicted the
  other's cookie. Both are now derived from the install's own `app_key`
  (session name) and actual subdirectory (`Path`, via new
  `lgb_cookie_path()`), so two installs under different paths of the same
  domain never collide. Existing installs keep the old shared session
  name until `config.php` is edited by hand — see `docs/TROUBLESHOOTING.md`.
- Stored XSS via the guestbook sign form's Website field (LGB-SEC-001):
  `FILTER_VALIDATE_URL` alone accepted a non-http(s) URL like
  `javascript://alert(1)` as "valid" (it only checks for a scheme plus a
  `//` authority, not a particular scheme), which would have rendered
  straight into the entry's link `href` and executed when a visitor
  clicked it — `h()` has nothing to escape in a payload with no HTML
  metacharacters. New `lgb_is_safe_http_url()` requires the scheme itself
  to be http/https, enforced both at submission and again at render time
  (an entry with a non-http(s) website now renders as plain text instead
  of a link, protecting anything stored before this fix).
- `config/config.php` (database password + `app_key`) was created at
  whatever the process umask produces — 0644 (world-readable) on a
  typical shared-hosting umask (LGB-SEC-001). `config/.htaccess` only
  blocks direct HTTP requests; it does nothing against another local
  account on the same shared host reading the file straight off disk.
  Now chmod'd to 0640 right after being written (fresh install) or
  restored (a rolled-back self-update).
- Admin panel mobile layout: the top nav (`.lgba-nav`) had no wrapping
  behavior, so on a narrow viewport its own content forced the whole page
  wider than the screen instead of wrapping onto a second line — every
  nav link past "Dashboard" was pushed off-screen with no way to reach
  it. Also added `flex-wrap` to the entries filter tabs and pagination
  (same latent gap, just not yet visible with today's short lists), and
  wrapped every admin `<table>` in a scrollable container so a wide table
  (e.g. the Updates page's System Status list) scrolls on its own instead
  of taking the whole page with it.
- `admin/update.php`'s "Manual Update" ZIP upload form was nested inside
  the same conditional as the "Update via GitHub" button, which only
  renders once a GitHub check has already found an available update —
  making the manual upload path completely unreachable in exactly the
  situation its own help text describes solving ("if this server can't
  reach GitHub directly"). Restructured as a GitHub / Manual Update tab
  switcher (matching Lumora Gallery's update page), so the upload form is
  always reachable independent of GitHub check status, any time the owner
  is logged in and no update session is already in progress.
- Both `install/index.php`'s installer and `UpdaterService::stageMigrate()`
  split a migration `.sql` file into individual statements with a naive
  `explode(';', $sql)` — splitting on every literal semicolon in the raw
  file, including ones inside `--` comments. A semicolon mid-comment in
  `003_admin_email.sql`'s own header ("...existing installs; an admin...")
  corrupted the statement that followed it, breaking both a fresh install
  and a real upgrade. Fixed with a new shared `lgb_split_sql_statements()`
  helper (`include/functions.php`) that strips comments before splitting.
- `lgb_base_url()` returned the wrong URL when called from any
  `admin/*.php` page (it treated `admin/` itself as the site root) —
  broke the admin nav's "View Guestbook" link and the reply-notification
  email link built from `admin/entries.php`. Fixed in
  `lgb_detect_base_url()` (`core-paths.php`).
- Full Backups originally only excluded `storage/updates/` from the
  snapshot, so `storage/sessions/` and `storage/logs/` got backed up too —
  pointless for sessions (meaningless after a restore) and a mild exposure
  in a downloadable ZIP. Now excluded, along with skipping (rather than
  failing the whole backup on) any single unreadable file.
- `admin.css`'s `button` rule set `display: inline-block` on every button,
  which — author stylesheets always beat the browser's UA stylesheet,
  regardless of selector specificity — silently defeated the native
  `[hidden] { display: none }` behavior for any `<button hidden>` on the
  page. Found while verifying the new Resume feature against the preview
  install: the Roll Back button stayed visibly on-screen even though its
  own `hidden` property was correctly `true`. Fixed with an explicit
  `[hidden] { display: none !important; }` rule, restoring correct
  show/hide behavior for every conditionally-hidden button in the admin
  panel, not just this one.
- `install/index.php`'s self-deletion (`deleteInstallerDirectory()`)
  removed every file and subdirectory *inside* `install/` but never the
  `install/` directory itself, so a site that had already clicked through
  "Finish" was left with an empty `install/` directory forever: the admin
  panel's "install/ is still present" warning banner never stopped
  showing (its `is_dir()` check stayed true), and its own "Go to the
  installer to remove it" link led to a permanent 403 (root `.htaccess`
  sets `Options -Indexes`, and an index-less directory with indexing off
  is a 403 in Apache, not a 404) with no installer file left inside to fix
  it from. `deleteInstallerDirectory()` now also removes `install/`
  itself. A site already stuck in this state needs the now-empty
  `install/` directory removed by hand once (FTP/File Manager) — this fix
  only prevents it from happening on future installs and updates.
- `UpdaterService::begin()`'s fallback archive filename (used only when a
  caller omits `download_name`) interpolated `$release['version']` — which
  ultimately traces back to a GitHub release tag name this app doesn't
  control — directly into a filesystem path, unlike `beginFromUpload()`'s
  equivalent fallback, which already sanitized it through
  `archiveFilename()`. Found while writing `UpdaterServicePipelineTest.php`
  (LGB-018). Not reachable today (`UpdateService` always supplies
  `download_name`), but now goes through the same sanitizer regardless.
