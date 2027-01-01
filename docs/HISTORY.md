# History

Archive of completed TODO.md tickets, moved here on release.

---

## v0.4.0 (2027-01-01)

Third public release. PHP 8.3 is the new minimum and PHP 8.6 is supported.
Also: a hardened update system, stronger password hashes, and a fix for
password reset links that expired immediately on servers ahead of UTC. See
`docs/CHANGELOG.md` for the user-facing changelog.

## LGB-033. Code Comment Cleanup

**Status:** Complete

Go through the **entire codebase** and review all code comments for clarity and usefulness.

Comments should explain intent or non-obvious behavior, not document every implementation detail. Avoid listing callers, enumerating every affected function, describing obvious control flow, or explaining routine performance characteristics.

- Remove **extraneous, redundant, or unnecessary comments** that do not add meaningful information.
- Keep comments that explain **why** something is done, non-obvious behavior, important constraints, workarounds, security considerations, or other context that cannot be understood easily from the code itself.
- Rewrite overly verbose comments to be **short, clear, and to the point**.
- Avoid comments that merely restate what the code already clearly does.
- Comments should explain **intent or non-obvious behavior**, not document every implementation detail.
- Avoid listing every function that calls a helper, enumerating every affected code path, or explaining obvious control flow.
- Detailed explanations of **how or why a change was introduced**, historical context, TODO history, or implementation history generally belong in **git history, commit messages, changelogs, or project documentation**, rather than inline code comments.
- Keep comments consistent in tone and style throughout the codebase.
- Do not remove important documentation, licensing/copyright notices, file headers, or comments required by the project.
- Do not change functionality or behavior; this is strictly a **comment cleanup and refinement** task.

The goal is for every remaining comment to be **useful, concise, and intentional**, with the code itself carrying as much of the explanation as reasonably possible.

## LGB-034. PHP 8.5's `mail()` now warns on sendmail failure — decide how to handle it

**Status:** Complete

PHP 8.5 changed `mail()`'s behavior: when the configured `sendmail_path`
exits non-zero, it now emits a real `E_WARNING`
("Sendmail exited with non-zero exit code 127") — PHP 8.2/8.3/8.4 silently
return `false` in the identical situation, with no warning. Confirmed
directly (`php8.2` through `php8.5 -r 'mail(...)'` against a broken
`sendmail_path`) — this is PHP 8.5 core behavior, not project-specific.

Surfaced via `PHP Test Suite/`'s Docker matrix: the `php85` container has
no MTA installed, so `Integration/AuthServiceTest`'s three
password-reset-email tests (`test_request_password_reset_sets_a_hashed_token_and_expiry`,
`test_request_password_reset_works_by_email_too`,
`test_a_second_reset_request_within_the_rate_limit_window_does_not_replace_the_token`)
now trigger the warning (`PHPUnit`: "OK, but there were issues! ... Warnings: 1").
Not a failure, not an `E_DEPRECATED` warning (doesn't violate CLAUDE.md's
"zero `E_DEPRECATED`" bar), and not dead code — `include/functions.php`'s
`mail()` call is legitimate, needed functionality, so nothing was changed
there.

**Decision:** keep the app's behavior, and give the tests a no-op mail program
(see `DECISIONS.md`).

- [x] Docker matrix: `sendmail_path=/bin/true` in `Dockerfile.test` (in place since 2026-11-23).
- [x] Outside Docker: the Composer test scripts pass the same setting, so a local run on PHP 8.5+ is clean and never sends real email.
- [x] Confirm a failed `mail()` in the app on PHP 8.3 through 8.6: the page continues and `false` is returned; 8.5+ only adds a log line with the exit code.
- [x] Correct the code comments that said `mail()` fails without a warning, and add a `docs/TROUBLESHOOTING.md` entry for the log lines.

## LGB-035. Require PHP 8.3 minimum, with a support notice in the next release notes

**Status:** Complete

Raise the minimum PHP version from 8.2 to 8.3. Supported versions become
8.3, 8.4, 8.5, and 8.6; 8.5 stays the primary development target.

- [x] `version.php`: set `min_php` to `8.3.0`, so the updater on existing PHP 8.2 installs stops before replacing any files.
- [x] `UpdaterService.php`: raise both hard-coded `8.2.0` checks and the "PHP 8.2 or newer is required" message to 8.3.
- [x] `PHP Test Suite/`: drop 8.2 from the Docker matrix (`docker-compose.test.yml`, `Dockerfile.test` default, `run-tests-all-php.sh`, `README.md`), and raise `composer.json` (`require.php`, `config.platform.php`, then refresh the lock file) and `psalm.xml`'s `phpVersion`. Review the `8.2.0` fixtures in `UpdaterServicePipelineTest`.
- [x] `README.md`: update the Requirements list and the `min_php` example.
- [x] `CLAUDE.md` and `MEMORY.md`: update the PHP compatibility rules to an 8.3 minimum, and record the decision in `DECISIONS.md`.
- [x] `docs/CHANGELOG.md`: add the new minimum under `[Unreleased]`.
- [x] Full test suite, `composer stan`, and `composer taint` pass on PHP 8.3 through 8.6.
- [x] Include the following notice in the next release notes:

> Just a quick update on my scripts: since PHP 8.2’s active support wrapped up back on December 31, 2024, and its security support officially ended on December 31, 2026, I’ll be stepping away from testing and supporting PHP 8.2 moving forward. Starting with this release, PHP 8.3 is the minimum required version.
> 
> Recommendation: To keep everything running smoothly and securely, I recommend upgrading to PHP 8.3, 8.4, 8.5, or 8.6 (for what it’s worth, I’m currently running 8.5 myself!).
> 
> Additionally, following the PHP 8.6 launch on November 19, I’ve officially added support for it across my projects!
> 
> Thanks for understanding! ✨

## LGB-037. Installer PHP version check

**Status:** Complete

The installer never checks the server's PHP version. Once LGB-035 raises the
minimum to PHP 8.3, the updater will stop existing 8.2 sites from updating,
but nothing stops a new install on 8.2. Ship this together with LGB-035.

- [x] `install/index.php`: compare `PHP_VERSION` with `min_php` from `version.php`, rather than hard-coding the version again.
- [x] Run the check before the service classes are loaded, so newer syntax in those files can't cause a fatal error before the message appears. The installer file itself must still parse on older PHP versions.
- [x] On an unsupported version, show a clear page naming the required and current PHP versions, with no form, and refuse POST requests too. Nothing is written to the database or `config/`.
- [x] Add a test for the version comparison, and confirm the page on a real PHP 8.2 server using a throwaway copy, never the live source tree.
- [x] Update `README.md` (Requirements/installation) and `docs/CHANGELOG.md`, and add a `docs/TROUBLESHOOTING.md` entry for the message.

## LGB-038. PHP 8.3–8.6 compatibility and deprecated code audit

**Status:** Complete — see `PHP-COMPATIBILITY-AUDIT.md`

Check all project PHP for deprecated, removed or changed PHP behavior, and for
leftover code that only served PHP versions below 8.3.

**Perform the audit and produce its findings before modifying anything.** That
covers code, configuration, tests and documentation. Until the findings report
is complete, the only files to write are the report itself and this ticket's
checkboxes.

Full instructions, including the severity levels and what each finding must
contain:
`php-8.3-8.6-compatibility-audit-prompt.md`.
Where that file and `CLAUDE.md` disagree, `CLAUDE.md` wins.

Already done, so only confirm it: the 8.3 minimum (LGB-035), PHP 8.5's
`mail()` warning (LGB-034) and the installer version check (LGB-037).

### Project notes

- `install/index.php`, `install/php-version-check.php` and `version.php` must still parse on PHP 7.4, so the installer can show its version message. Do not modernize them.
- The `function_exists()` guards in `include/functions.php` and `core-paths.php` wrap the project's own helpers. They are not PHP polyfills.
- The app ships no vendor code. Report problems in the test suite's Composer packages separately.
- There is no GitHub Actions setup. The Docker matrix (`run-tests-all-php.sh`) does that job, so do not add a workflow.

### Audit

- [x] Go through the official PHP migration guides for 8.3, 8.4, 8.5 and 8.6 (deprecated features and incompatible changes), plus earlier deprecations still in use, and check every PHP file in `LumoraGuestbook/`, including `admin/`, `install/` and `themes/`.
- [x] Check the PHP extensions, INI settings and built-in functions the code uses for changes in each version.
- [x] Run PHPStan against each supported PHP version, and once over `install/`, which `phpstan.neon` normally excludes.
- [x] Look for outdated patterns, pre-8.3 workarounds, and missing or inconsistent types.
- [x] Check that every stated PHP requirement agrees: READMEs, docs, admin pages, installer, updater, test suite. Known: `install-tracking-server/README.md` still says "PHP 8.2+"; decide whether that separate server should follow the 8.3 minimum.
- [x] Decide whether `UpdaterService.php`'s two hard-coded `8.3.0` checks should read `min_php` from `version.php`, as the installer does.
- [x] Write the report to `PHP-COMPATIBILITY-AUDIT.md` in the project root, grouped by severity, with confirmed issues separate from possible ones, and show the findings to Ariane in chat.

### Fixes (only after the findings are produced)

- [x] Fix the verified issues with small, targeted changes that still work on PHP 8.3. Never hide a deprecation message instead of fixing its cause.
- [x] Ask Ariane before any fix that needs an architectural decision or could change how the app behaves.
- [x] Record every finding that is not fixed in the report, with the reason.

### Testing

- [x] `php -l` on every PHP file under PHP 8.3, 8.4, 8.5 and 8.6.
- [x] Full test suite on all four versions with `E_ALL`, with no warnings, notices or deprecations.
- [x] Open the main public, admin and installer pages on each version with `E_ALL` and check the error log, using a throwaway copy and never the live source tree.
- [x] `composer stan`, `composer taint` and `composer taint-selftest` pass.
- [x] Add the run to `PHP Test Suite/TEST_LOG.md`, and finish the report with a compatibility and test result for each PHP version. Mark a version as verified only if it was actually tested.
- [x] Update `docs/CHANGELOG.md` and any README affected by the fixes.

## LGB-039. Fix password reset expiry on non-UTC servers

**Status:** Complete

Expiry times are saved in UTC but read in the server's timezone. Ahead of UTC
(for example Europe/Helsinki), a password reset link counts as expired
immediately, the limit on repeated reset requests never applies, and
"Remember me" ends a few hours early. Behind UTC, links stay valid for hours
too long and new reset requests are refused for hours. Found in the LGB-038
audit (finding B1); not related to the PHP version.

- [x] `AuthService.php`: read stored expiry times as UTC in `attemptRememberLogin()`, `hasRecentResetRequest()`, `isValidResetToken()` and `resetPassword()`.
- [x] `admin/update.php`: show UTC times where the label says "UTC".
- [x] Add tests for reset links, the reset request limit and "Remember me" with the timezone ahead of, behind and at UTC.
- [x] Full test suite on PHP 8.3 to 8.6, `composer stan` and `composer taint` pass.
- [x] Update `docs/CHANGELOG.md`.

## LGB-042. Handle array input in forms and links

**Status:** Complete

A crafted request such as `csrf_token[]=x` sends an array where the code
expects text, which causes a `TypeError` and an HTTP 500. On normal pages the
visitor sees only the generic error message, but each request fills the error
log. The installer has no error handler of its own, so if the server displays
errors it shows file paths. Normal visitors never trigger this, and it is the
same on every PHP version. From the LGB-038 audit (finding L3).

- [x] `lgb_csrf_verify()`: treat anything that is not a string as an invalid token, so every form and link gets its normal "expired" or "invalid" message.
- [x] `SpamService::submittedTooFast()`: treat an array as a malformed timestamp.
- [x] `admin/entries.php`: an array in `filter` falls back to "all".
- [x] Record numbers such as `entry_id[]=x`: `(int)` turned an array into record #1. It now counts as 0. Found while working on this ticket.
- [x] The honeypot counts an array as filled in, so a bot can't avoid it that way.
- [x] `AuthService`: ignore a "Remember me" cookie that is not a string, in `logout()` and `checkRememberCookie()`.
- [x] Text fields read with `(string) $_POST[...]`: an array currently becomes the word "Array" plus a logged warning. Treat it as empty instead, ideally with one small helper in `include/functions.php`.
- [x] `install/index.php`: confirm array input shows a normal error and no file paths. The file must still parse on PHP 7.4.
- [x] Add tests for each case, and run the full suite, `composer stan` and `composer taint`.
- [x] Update `docs/CHANGELOG.md`.

## LGB-043. Upgrade older password hashes at login

**Status:** Complete

PHP 8.4 raised the default bcrypt cost from 10 to 12, which makes stolen
hashes slower to guess. Hashes made on PHP 8.3 keep cost 10 until the next
password change. They still work and are secure. From the LGB-038 audit
(finding L4).

- [x] PHP 8.3 keeps its own default cost of 10 (changed to 12 in LGB-044). Its default is 10, so a plain `password_needs_rehash()` check there would *lower* a cost-12 hash, for example after moving to a server with older PHP. Never lower the cost.
- [x] `AuthService::attemptLogin()`: after a successful login, save a new hash if the stored one is weaker.
- [x] Do not use `updatePassword()` for this, because it signs out every remembered device.
- [x] If saving the new hash fails, log it and let the login continue.
- [x] Add tests: a weaker hash is upgraded, a current or stronger one is left alone, a failed login changes nothing, and remembered devices stay signed in.
- [x] Full suite on PHP 8.3 to 8.6, `composer stan` and `composer taint` pass.
- [x] Update `docs/CHANGELOG.md`.

## LGB-044. Use password hash cost 12 on every PHP version

**Status:** Complete

PHP 8.3 creates bcrypt hashes with cost 10, PHP 8.4 and newer with cost 12.
Use 12 everywhere. Follows up on LGB-043, which kept PHP's own default.

- [x] `AuthService`: create every password hash in one place, with cost 12.
- [x] Login upgrades any weaker hash to that cost, on PHP 8.3 too. A stronger hash is still never lowered.
- [x] Tests for new accounts, password changes, password resets and login.
- [x] Full suite on PHP 8.3 to 8.6, `composer stan` and `composer taint` pass.
- [x] Update `DECISIONS.md` and `docs/CHANGELOG.md`.

## LGB-SEC-003. Stop trusting the raw Host header

**Status:** Complete.

Stop trusting the raw `Host` header (found by LGB-036's
taint analysis). `lgb_send_mail()` put `$_SERVER['HTTP_HOST']`
straight into the `From:` header, and `lgb_detect_base_url()` used it
for the pre-install redirect. Both now go through
`lgb_request_host()` (`include/functions.php`), which accepts only a
plain `hostname[:port]` or bracketed IPv6 literal and otherwise falls
back to `localhost`. Covered by `FunctionsTest`. A redirect built from
a valid but attacker-chosen host remains possible by design (the
pre-install redirect has no configured base URL to use instead).

## LGB-SEC-004. Harden the update system and output paths

**Status:** Complete.

Harden the update system and a few output paths (found
by acting on LGB-036's baseline instead of accepting it). New
`UpdateInputGuard` validates the GitHub repo, token, release URLs,
archive file names and version before they reach a URL, request
header or path. Fixed: a release asset name or tag could carry `../`
into `storage/updates/`; release download URLs were fetched with any
scheme or host; the cached release record was trusted as stored.
Also: `UpdaterService::fullBackupPath()` now requires a trailing
separator in its containment check (a sibling folder sharing the
prefix passed); mail `From`/`To`/`Subject` go through
`lgb_header_value()`; the configured base URL and entry websites go
through `lgb_http_url()`; the pre-install and post-sign redirects are
relative, so the Host header never picks the target; the theme slug is
validated before it becomes a path; AJAX JSON uses
`lgb_json_encode()` (HEX flags) plus `nosniff`.

## v0.3.0 (2026-08-21)

Second public release — a fuller Markdown subset for Updates-page release
notes, a collapsible/height-capped release notes panel so a long changelog
no longer pushes the rest of the Updates page down, a mail-free emergency
admin password reset (`reset-password.php`) for hosts where outbound mail
isn't configured, and an opt-in anonymous install ping so the maintainer
can see a rough count of active installs and PHP-version adoption. See
`docs/CHANGELOG.md` for the user-facing changelog.

## LGB-029. Full Markdown rendering for release notes

**Status:** Complete.

`UpdateService::renderNotes()` was a deliberately minimal, hand-rolled
Markdown subset (links, bold, inline code, flat bullet lists only). It had
no support for headings (`##`), numbered lists, italics, fenced code
blocks, nested lists, or horizontal rules — this release's own
release-notes file (`Releases/LumoraGuestbook-v{version}-release-notes.md`)
already uses `##` section headings with emoji per the `CLAUDE.md` Release
workflow, which previously rendered as literal `##` text inside a `<p>`,
not an actual heading, when pasted into a GitHub release body and checked
on this page.

- [x] Decide the approach: extend the existing hand-rolled subset (stays
      dependency-free, matches this project's "no obfuscation, everything
      auditable" preference, but keeps growing a bespoke parser) vs. a
      small, well-reviewed Markdown library (more complete/correct, but a
      new dependency — check whether Composer is already an acceptable
      precedent here, given the admin-only `PHP Test Suite/` already uses
      it but the app itself currently has zero runtime dependencies).
      Chose to extend the hand-rolled subset: the app has zero runtime
      dependencies today, and a Markdown library would be the first one —
      the auditability goal and the small, closed set of syntax this
      project's own release notes actually use don't justify it.
- [x] At minimum, add heading support (`#`/`##`/`###`) so this project's
      own emoji-headed release notes actually render as headings, not
      literal `##` text. Implemented `#` through `######`.
- [x] Keep the existing XSS-resistance guarantee: escape first
      (`h($markdown)`), then re-introduce only a fixed, safe set of
      formatting patterns — never let raw HTML through from a release
      body, which is GitHub-sourced but not a fully trusted input from
      this app's point of view.
- [x] Update `PHP Test Suite/Unit/UpdateServiceRenderNotesTest.php` for
      whatever new syntax gets supported.

Also added: numbered lists, italics (`*text*`), fenced code blocks
(inline formatting deliberately not applied inside them), nested
bullet/numbered lists by indentation (mixed types supported), and
horizontal rules (`---`/`***`/`___`). Added matching
`.lgba-release-notes` CSS in `admin/assets/admin.css` for the new
elements (headings, `<ol>`, `<hr>`, `<pre><code>`, nested lists).

## LGB-030. Contain long release notes on the Updates page

**Status:** Complete.

`admin/update.php` renders a release's full notes inline
(`<div class="lgba-release-notes">`, right under the release card, no
height limit — `admin/assets/admin.css`'s `.lgba-release-notes` rule only
sets margin/font-size). A release with a long changelog (this project's
own v0.2.0 notes are a good example) pushes the whole Updates page — the
Update Settings form, System Status table, Update History, Full Backups —
far down the page, all to make room for release notes an admin usually
only skims once.

- [x] Collapsed the whole thing behind a `<details>`/`<summary>`
      ("Release Notes") in `admin/update.php`, closed by default — same
      native, no-JS-framework element `admin/entries.php`'s own Reply
      form already uses, so the common case (admin just wants to see "is
      there an update, yes/no") isn't buried under notes text at all
      unless asked for.
- [x] Capped `.lgba-release-notes` itself (still rendered inside the
      `<details>` once opened) to `max-height: 420px` with its own
      `overflow-y: auto`, boxed with a border and `--lgba-surface`
      background (not `--lgba-bg` — that's what nested `<pre>` blocks
      use specifically to stand out against their surroundings, so the
      scroll box needed a different shade) — same "contain it, don't let
      it dominate" approach the LGB-023 mobile pass used for wide
      `<table>`s via `.lgba-table-scroll`, for when the notes are long
      even after expanding.
- [x] Verified against this project's own v0.2.0 release notes (genuinely
      long) on the local preview install, in both light and dark mode:
      collapsed by default, `Update Settings` no longer pushed down the
      page; opening it confirmed via `getComputedStyle()` that a 2491px
      tall notes body is correctly clipped to an 418px scrollable box
      (`scrollHeight > clientHeight`), and confirmed the nested `<pre>`/`<code>`
      styling (e.g. the `WingedReverie` theme reference) still reads
      correctly against the new box background rather than blending into
      it.
- [x] Dark mode: no new CSS variables needed — every new rule uses the
      existing `--lgba-surface`/`--lgba-border`/`--lgba-accent` tokens,
      which are already defined for both color schemes.

## LGB-031. Mail-free password reset for local/no-mail installs

**Status:** Complete.

`AuthService::requestPasswordReset()`/`admin/forgot-password.php` already
cover the normal case (time-limited, single-use token emailed as a link
to `admin/reset-password.php?token=...`), but the only way to trigger
that flow is `mail()`, which frequently isn't configured on local dev
boxes (see `docs/TROUBLESHOOTING.md`'s "Use the **Forgot password?**
link" section) — the documented fallback was a manual SQL
`UPDATE ... password_hash`, requiring a hand-generated bcrypt hash. Must
be reachable entirely from a browser plus FTP/file-manager access — no
SSH/terminal — since that's the access this project's actual audience
(shared hosting, fanlisting owners) has.

- [x] Two approaches were considered and the second one shipped. First,
      a Lumora Gallery-style recovery file (`admin/forgot_password.php`
      writes the reset URL to a `.txt` file instead of requiring mail) —
      built, then reverted: reusing the existing token flow added real
      complexity (the token is already tied to a specific admin ahead of
      time, rate-limited per-account, and easy to get into a stuck state
      during testing) for no real gain over the second approach. Second —
      and what shipped — a FanUpdate-style uploadable, self-deleting
      script: new root-level `reset-password.php`, opened directly in a
      browser with no login, same trust model as `install/index.php`
      (reaching the file at all already means FTP/file-manager access,
      which is the authentication). Deletes itself after a successful
      reset; shows a manual-deletion warning if `unlink()` fails (e.g.
      file ownership differs from the PHP process user, as it did in
      local dev testing — confirmed working correctly).
- [x] Adapted the FanUpdate pattern for this project's multi-admin
      architecture (owner + admin roles) — FanUpdate assumes one admin.
      New `AuthService::listAdminUsernames()` populates a `<select>` of
      existing accounts rather than asking for a typed username, and new
      `AuthService::resetPasswordForUsername()` sets the chosen account's
      password directly (delegates to the existing `updatePassword()`
      for hashing + remember-token revocation) — no reset token
      involved, since the page's own filesystem-access trust model is
      the authentication, exactly like `install/index.php` never checks
      a token either.
- [x] Reused the existing login-attempt lockout (`lgb_login_attempts`,
      `AuthService::isRateLimited()`) rather than building a separate
      store — `recordFailedLoginAttempt()`/`clearFailedLoginAttempts()`
      were made `public` (previously private, only called from
      `attemptLogin()`) so this page can share them. Only slows down
      someone probing the URL without real access; the real gate is
      filesystem access, per the docblock.
- [x] Verified end-to-end against the local preview install: opened
      `reset-password.php`, reset the `Ariane` account's password
      through the browser form, confirmed the new password logs in at
      `admin/index.php`, and confirmed the self-delete correctly failed
      (with the manual-deletion warning shown) when file ownership
      didn't match the PHP process — matching the intended fallback
      behavior rather than silently doing nothing.
- [x] `docs/TROUBLESHOOTING.md`'s "Use the **Forgot password?** link"
      section now documents this ahead of the manual SQL `UPDATE` (kept
      the SQL fallback for hosts where even FTP access isn't available).
- [x] Handled the same "shouldn't sit on the server when not needed"
      requirement for install/updates that `install/` already solves for
      itself — `reset-password.php` ships in every release, so it would
      otherwise silently reappear after a self-update even if an admin
      had deleted their own copy. `UpdaterService::stageCleanup()` now
      removes it after every update, right next to the existing `install/`
      re-removal it already does for the exact same reason. Also added
      `admin_reset_script_warning()` (mirrors `admin_installer_warning()`)
      on every admin page plus a new one-click authenticated
      `admin/delete-reset-script.php`, for the case a running update
      isn't what put it there (fresh install, or a manual re-upload that
      never got used) — safe to gate behind login here, unlike
      `reset-password.php` itself, since an admin account already exists
      by the time anyone can see this warning.
- [x] Verified the one-click delete path too: confirmed the warning
      appears on the dashboard while the file is present, and confirmed
      clicking through correctly fails-safe (banner keeps showing, file
      untouched) in this local dev setup where the PHP process user
      doesn't own the file — the same ownership mismatch already seen in
      the self-delete test above. Expected to succeed on real shared
      hosting, where the FTP account and the PHP process are typically
      the same user.

## LGB-032. Opt-In Anonymous Install Ping

**Status:** Complete.

Same feature as Lumora Gallery's install ping (`InstallPingService`) and
FanUpdate Redux's (`class/Service/InstallPingService.php`): an opt-in,
off-by-default mechanism that lets the maintainer see a rough, anonymous
count of active installs and their PHP-version spread, without collecting
anything that identifies a specific site.

- [x] `include/services/InstallPingService.php` (namespace
      `LumoraGuestbook\Services`, autoloaded like every other service) —
      generates and persists a random UUIDv4 install ID
      (`install_uuid` config key) the first time the feature is enabled,
      sends `{install_uuid, version, php_version}` as JSON to a dedicated
      endpoint via `ENDPOINT`, and records the last-attempt timestamp
      (`install_ping_last_sent_at`) regardless of success/failure so a
      failed attempt is retried on the next ~30-day interval rather than
      on every page load. Every failure mode (disabled, DB error, network
      error) is swallowed silently — this can never produce a user-facing
      error or block an admin action.
- [x] `maybeSendPing()` wired into `admin/includes/layout.php`'s
      `admin_header()`, called on every admin page load — cheap no-op
      unless enabled and the interval has elapsed.
- [x] `admin/settings.php` — new **Privacy** section: an
      `install_ping_enabled` checkbox (default off), a full disclosure of
      exactly what's sent and never sent, and the install UUID shown once
      generated. Detects the enable transition and fires an immediate
      first ping via `InstallPingService::sendPing()`, same pattern as
      Lumora Gallery's `admin/config.php`.
- [x] `include/services/GuestbookConfig.php` — added
      `install_ping_enabled`/`install_uuid`/`install_ping_last_sent_at` to
      `DEFAULTS` so a fresh install (pre-settings-save) behaves correctly.
- [x] Deliberately independent of `UpdateService` (the GitHub
      release-check): separate endpoint, separate config keys, separate
      request — enabling/disabling one never affects the other.
- [x] Server-side receiver + stats page: `install-tracking-server/`
      (project root, sibling of `LumoraGuestbook/` — not part of the
      application repository, same as Lumora Gallery's and FanUpdate
      Redux's own `install-tracking-server/`). Shares the existing
      `codeunlovedheart_lumora_install_tracking` database with those two
      apps; own table `lgb_install_pings`, own `ping.php`/
      `install-stats.php`. See `install-tracking-server/README.md` for
      deployment steps and `install-tracking-server/install-tracking-plan.md`
      for the design rationale.
- [x] Added a `lumora-guestbook` entry to the shared
      `install-tracking-dashboard`'s `config.php`/`config.sample.php`
      `apps` array (table `lgb_install_pings`, version column `version`)
      so the combined cross-app view picks it up — no other dashboard
      code needed changing, per its own "Adding another tracked app
      later" docs.
- [x] Deploy `install-tracking-server/public_html/` to
      `https://coding.unloved-heart.net/lumoraguestbook/install-tracking-server/`
      (matching `InstallPingService::ENDPOINT`), import `schema.sql` into
      the shared database, and fill in a real `stats_auth.password_hash`
      in `install-tracking-server/public_html/config.php` — currently
      still a placeholder hash. Not required for the client-side feature
      to ship; pings simply won't be received until this is done.

---

## v0.2.0 (2026-08-21)

First public release — full application from project bootstrap through
this release: PDO/MySQL schema and installer, service layer, public
sign-and-view page, admin panel (moderation, settings, dashboard, banned/
whitelisted IP management, password recovery, "Remember me"), the
`default` and `classic-fansite` canonical themes plus the bespoke
`WingedReverie` reskin, a GitHub/manual-ZIP self-update system with
Resume support, the PHP Test Suite (168 tests), the release packaging
script, and a full security review pass (LGB-SEC-001/LGB-SEC-002 in
`TODO-security.md`) that found and fixed a stored-XSS vector and a
world-readable `config.php` permissions gap. See `docs/CHANGELOG.md` for
the user-facing changelog.

## LGB-001. Project scaffold & planning docs

**Status:** Complete. All checkboxes done.

- [x] Rename `Guestbook/` → `Lumora Guestbook/`, copy demo screenshots to
      `References/`
- [x] `CLAUDE.md`, `MEMORY.md`, `SESSION.md`, `PROMPT.md`, `TODO.md`,
      `TODO-security.md`, `DECISIONS.md`

## LGB-002. Database schema & migrations

**Status:** Complete. All checkboxes done.

- [x] `install/migrations/001_initial_schema.sql` — `lgb_entries`,
      `lgb_admins`, `lgb_banned_ips`, `lgb_settings`

## LGB-003. Core bootstrap

**Status:** Complete. All checkboxes done.

- [x] `core-paths.php`, `bootstrap.php`, `include/functions.php`
- [x] `include/db/GuestbookDB.php` (PDO singleton, prepared statements only)
- [x] Namespaced autoloader for `LumoraGuestbook\Db\*` / `LumoraGuestbook\Services\*`
- [x] `config/config.sample.php`

## LGB-004. Installer wizard

**Status:** Complete. All checkboxes done. Verified end-to-end against a
real MySQL/MariaDB database and the local preview install — see LGB-013.

- [x] `install/index.php` — DB connection test, schema creation, admin
      account creation, writes `config/config.php`
- [x] Deletes itself (`install/`) on a "Finish" confirmation click, not
      automatically mid-request
- [x] `install/install.css`

## LGB-005. Service layer

**Status:** Complete. All checkboxes done.

- [x] `GuestbookConfig` — settings cache, `load()`/`get()`/`set()`/`setMany()`
- [x] `EntryService` — CRUD, pagination, approval, replies
- [x] `SpamService` — honeypot, time-trap, banned-IP list, logic-question
      verification
- [x] `AuthService` — login/logout, session handling, admin creation
- [x] `ThemeRenderer` — template token substitution, entry cards, sign form,
      pagination, embeddable `guestbookFragment()`

## LGB-006. Public front controller

**Status:** Complete. All checkboxes done.

- [x] `index.php` — list approved entries with pagination, sign form
- [x] CSRF verification, honeypot + time-trap + banned-IP checks on submit
- [x] Post/redirect/GET on successful submission
- [x] Optional admin-configured spam question

## LGB-007. Admin panel

**Status:** Complete. All checkboxes done.

- [x] `admin/index.php` — login/logout
- [x] `admin/entries.php` — filter tabs (all/pending/approved), approve,
      delete, reply, ban-by-IP (with optional delete)
- [x] `admin/settings.php` — site settings, anti-spam config, notification
      config, banned-IP list with unban
- [x] `admin/assets/admin.css` — dedicated admin look, not theme-driven

## LGB-008. Default theme

**Status:** Complete. All checkboxes done.

- [x] `themes/default/template.html` + `style.css`
- [x] Dark mode via `html[data-bs-theme="dark"]`, `--lum-` token prefix
      shared with Gallery/Press
- [x] Every component from CLAUDE.md's Public-Facing CSS Rule covered:
      entry cards, private-entry placeholder, admin reply display, sign
      form (incl. accessible honeypot hiding), pagination, alerts/notices,
      buttons, responsive rules

## LGB-009. Email notifications

**Status:** Complete. All checkboxes done. Uses PHP's `mail()` — verified
against the local preview install (no MTA configured there); confirmed
`mail()` fails completely silently in that case with no PHP warning at
all, so failures aren't currently surfaced anywhere — see LGB-013 and
LGB-014.

- [x] Notify admin email on new entry (when enabled in settings)
- [x] Notify visitor by email on admin reply (when enabled and visitor
      supplied an email)

## LGB-010. Directory-level access locking

**Status:** Complete. All checkboxes done.

- [x] `.htaccess` files denying direct access to `config/`, `include/`,
      `storage/`, `install/migrations/`, `admin/includes/` — replaced an
      earlier, buggy root-level "deny all .php except index.php" approach
      that would have also blocked `admin/entries.php` and
      `admin/settings.php` (see git history / this session for the fix)

## LGB-011. classic-fansite canonical theme

**Status:** Complete. All 3 checkboxes done.

- [x] Build `themes/classic-fansite/template.html` + `style.css`, sharing
      design language with Lumora Gallery's and Lumora Press's own
      `classic-fansite` themes
- [x] Cover every component `themes/default/style.css` covers (Public-Facing
      CSS Rule applies to both canonical themes)
- [x] Update `README.md` and `docs/THEME-DEVELOPMENT.md` once it ships

Built as a deep-purple banner/nav/footer shell (`--fs-*` tokens, matching
Lumora Gallery's own `classic-fansite` naming convention for its
theme-specific customisation variables) wrapping a light content panel,
fixed-width, in the 2000s–2010s fandom-site style. Every `lum-` class
`ThemeRenderer.php` renders (entries, sign form, buttons, pagination,
notices/alerts) is restyled to the fansite palette — no PHP/markup changes
were needed since those class names are shared across themes. No new
template tokens were introduced; only tokens `ThemeRenderer::page()`
already provides are used. Verified against the local preview install:
switched `theme` to `classic-fansite` in `lgb_settings`, confirmed entries,
private-entry placeholder, admin reply, sign form, and the dark-mode
toggle all render correctly, then switched back to `default`.

## LGB-013. Verify against the local preview install

**Status:** Complete. All 5 checkboxes done.

Installer ran successfully against
`/home/youruser/Coding/webserver/html/lumoraguestbook-preview/` after fixing a
real permissions gap (the preview is owned by `youruser` but served by
`www-data` — plain Unix modes couldn't grant the web server write access
to `config/`/`storage/` without loosening things for every local user;
fixed with the same POSIX ACL approach the Gallery/Press previews already
use, documented in `docs/TROUBLESHOOTING.md`). A test entry was submitted
successfully as a visitor.

Also found and fixed while verifying: `install/install.css` rendered
completely unstyled. Root cause was a CSS comment describing the theme
system as `(themes/*/style.css)` — that glob pattern contains a literal
`*/`, which closed the comment early, silently swallowing the entire
following `:root { ... }` block (every light-mode color variable) as one
unparseable rule. No console error, no PHP error — the page just rendered
with no theme variables at all. Reworded the comment; verified fixed by
parsing a guaranteed-fresh copy of the file directly in the browser
(`style.sheet.cssRules`) rather than trusting a visual re-check alone,
since the failure mode looked cache-related at first (browser hard-reload
alone did not initially rule that out).

**Moderation + notifications, verified against the preview:** temporarily
enabled "Manually approve new entries," signed a test entry as a visitor,
then approved/replied/banned+deleted it from `admin/entries.php` — all
four actions worked, including `SpamService::banIp()` correctly rejecting
re-ban of a whitelisted address (n/a here, but the "also delete" combined
path was exercised). Settings and the banned-IP list were restored to
their pre-test state afterward.

**Real finding on email notifications, not just "does it error":** wrote
a throwaway probe script calling `mail()` directly on this host (no local
MTA/`sendmail` binary installed) — it returns `false` and raises **zero**
PHP warnings, even under `E_ALL` with a custom error handler installed.
`lgb_send_mail()`'s boolean return value is not checked at any of its
three call sites (`admin/entries.php`'s reply notification, the
new-entry notification, `AuthService::requestPasswordReset()`), so on a
host without a working MTA, every notification email fails **completely
silently** today — no admin-visible error, no log entry (LGB-014 doesn't
exist yet). This is exactly the gap LGB-014 needs to close: check
`lgb_send_mail()`'s return value at each call site and log a failure via
the LGB-014 logging helper once it exists.

**`.htaccess` locks confirmed via direct `curl` requests against the
preview** (bypassing the browser's normal navigation, since a browser
would already respect these): `config/config.php`, `config/`,
`include/functions.php`, `include/db/GuestbookDB.php`, `include/`,
`storage/`, `storage/sessions/`, `storage/logs/`, `storage/updates/`, and
`admin/includes/layout.php` all return `403`. Legitimate entry points
(`index.php`, `admin/index.php`, `themes/default/style.css`) still return
`200`, confirming the locks are scoped correctly rather than accidentally
blocking real traffic.

- [x] Copy `LumoraGuestbook/` into the preview directory (never run the
      installer against the live source tree — see CLAUDE.md)
- [x] Run the installer end-to-end against a real MySQL/MariaDB database
- [x] Sign the guestbook as a visitor, verify honeypot/time-trap/CSRF don't
      false-positive on a real browser submission
- [x] Log in to `admin/`, approve/reply/delete/ban an entry, and verify
      email notifications actually send (or fail visibly, not silently)
      against the local mail setup — confirmed they fail **silently** on
      this host (see finding above); logging that failure is LGB-014's job
- [x] Confirm `.htaccess` access locks actually block direct requests to
      `config/config.php`, `include/*.php`, `storage/*`

## LGB-014. Internal error logging

**Status:** Complete. All checkboxes done. Verified against the preview
install with throwaway probe scripts (deleted after use): a deliberately
thrown exception showed the visitor only "Something went wrong. Please
try again later." with a 500 status, while the full exception chain
(class, message, file:line, stack trace) landed in
`storage/logs/error.log`; a plain PHP warning (undefined array key) was
suppressed from output entirely (script execution continued normally)
and also logged; `storage/logs/error.log` itself returns 403 when
requested directly, confirming it's not web-reachable.

- [x] `lgb_log_error(string $message): void` (`include/functions.php`) —
      appends one timestamped line to `storage/logs/error.log`. A free
      function rather than a service class, matching `lgb_send_mail()`'s
      existing precedent for a single-purpose, stateless-side-effect
      helper with no business rules of its own.
- [x] Three handlers registered at the top of `bootstrap.php`, before the
      autoloader: `set_exception_handler()` (logs the full cause chain,
      shows the visitor a generic message + HTTP 500),
      `set_error_handler()` (logs anything within the configured
      `error_reporting()` level, returns `true` so PHP's default handler
      never also prints it), and a `register_shutdown_function()` catching
      fatal errors (`E_ERROR`/`E_PARSE`/`E_CORE_ERROR`/`E_COMPILE_ERROR`)
      via `error_get_last()`, since `set_error_handler()` alone never sees
      those
- [x] Visitor-facing output on an uncaught error stays a generic message,
      never a stack trace or file path
- [x] Checked `lgb_send_mail()`'s boolean return value at all three call
      sites (`admin/entries.php`'s reply notification, `index.php`'s
      new-entry notification, `AuthService::requestPasswordReset()`) and
      log a failure via `lgb_log_error()` — confirmed during LGB-013 that
      `mail()` fails completely silently (no PHP warning at all, even
      under `E_ALL`) on a host with no MTA configured, so before this
      ticket these failures were invisible to the admin entirely

## LGB-015. Admin warning when install/ is still present

**Status:** Complete. All checkboxes done.

- [x] `admin_installer_warning()` in `admin/includes/layout.php`, called
      from `admin_header()` so it shows on every admin page (not just a
      dashboard) whenever `is_dir(LGB_INSTALL_DIR)` — checked fresh on
      every request, no dismiss/snooze, since it should only ever
      disappear because the directory is actually gone
- [x] Warning links to `../install/`; `installerAlreadyInstalledPage()`
      (`install/index.php`) now offers the same "Finish & Remove
      Installer" button the fresh-install success page does, so the link
      leads somewhere actionable instead of just repeating the same
      instruction in prose
- [x] `.lgba-alert-warning` styling (light/dark) in `admin/assets/admin.css`
- [x] Worded to cover both install and future upgrade (no upgrade path
      exists yet to actually trigger this from, but the check itself
      (directory presence) doesn't care which flow left it there)

## LGB-016. Link to frontend from admin panel

**Status:** Complete. All checkboxes done, including a real bug found and
fixed after initial completion (see last item).

- [x] "View Guestbook ↗" link in the admin nav (`.lgba-nav-user`,
      `admin/includes/layout.php`), shown on every admin page
- [x] Points at `lgb_base_url()` (not a hardcoded relative path), so it
      resolves correctly regardless of install subdirectory
- [x] Opens in a new tab (`target="_blank" rel="noopener noreferrer"`) so
      it doesn't navigate the admin away from whatever they were doing
- [x] Bug: link pointed at `admin/` instead of the actual guestbook.
      Root cause was in `lgb_detect_base_url()` (`core-paths.php`), not
      the link itself: it derived the base URL from
      `dirname($_SERVER['SCRIPT_NAME'])`, which is only correct for a
      request to `LGB_ROOT/index.php`. Called from any `admin/*.php` page,
      that resolves to the `admin/` subdirectory itself, which the "View
      Guestbook" link (and the reply-notification email link built in
      `admin/entries.php`) then inherited. Fixed by measuring how many
      directory levels the running script sits below `LGB_ROOT` on disk
      and stripping that many segments off the request path instead, so
      the result is the actual site root regardless of which entry point
      (`index.php`, `admin/*.php`, `install/index.php`) made the call.
      Verified against all three entry-point depths plus a domain-root
      install before shipping, not just the one path that was reported
      broken.

## LGB-017. Dashboard landing page

**Status:** Complete. All checkboxes done.

- [x] `admin/dashboard.php` — stat cards (pending-approval count, total
      entries, installed version with an "Update available" state once
      LGB-018's status is stale-cached-fresh), 5 most recent entries with
      truncated message preview, link through to the full Entries list.
      The `admin_installer_warning()` banner is already shown on every
      admin page via `admin_header()`, so it didn't need duplicating here
      — Dashboard being the default landing page just means it's now the
      first place an admin actually sees it.
- [x] "Dashboard" added as the first admin nav item; made the default
      post-login redirect (both branches in `admin/index.php` — already
      logged in, and successful login — now go to `dashboard.php` instead
      of `entries.php`). Sits alongside Entries rather than replacing it.

## LGB-018. GitHub / manual ZIP self-update system

**Status:** Complete. All checkboxes done.
Mirrors Lumora Gallery's update system (`UpdateService`, `UpdaterService`,
`admin/update.php` + AJAX endpoints), scoped down for Guestbook's smaller
footprint — no plugin/theme-preservation checkboxes, no separate
provider-abstraction class (GitHub logic lives directly in `UpdateService`
since Guestbook has no realistic case for a second provider), no
obsolete-file manifest tracking between versions. Exercised end-to-end
against the preview install this session (manual-ZIP path only — no real
GitHub release available to test against): a full preflight → download →
verify → backup → extract → validate → replace → migrate → cleanup run,
an orphaned-session Resume that correctly retried a failed `replace` stage
in place and completed, and a `stageValidate()` PHP-compatibility block
that stopped cleanly with no files touched. Found and fixed a real bug in
the process — see `docs/CHANGELOG.md`'s `admin.css` `[hidden]` entry.

- [x] `UpdateService` — GitHub Releases API check (`update_github_repo`,
      `update_channel` settings), result cached in `lgb_settings`
      (`update_check_cache` JSON + `update_check_at`), cache-only reads on
      normal page load, forced live check on demand
- [x] `UpdaterService` — staged pipeline (preflight, download, verify,
      backup, extract, validate, replace, migrate, cleanup) driven by
      chained AJAX calls, with a lock file preventing concurrent runs
- [x] SHA-256 verification when a release provides one; path-traversal
      protection on ZIP extraction (reject unsafe entry names +
      post-extraction realpath check); config+DB backup before replace,
      with rollback restoring both on failure (file changes are **not**
      rolled back — documented limitation, same as Gallery's)
- [x] Manual ZIP upload converges into the same pipeline from the download
      stage onward (same code path as a GitHub-fetched release)
- [x] `admin/update.php` — current version, latest release card with
      rendered release notes, confirmation checkbox gate, progress panel,
      update history, update-settings form (repo/channel/frequency/token,
      token stored write-only and never re-rendered to the page)
- [x] `storage/updates/` (lock file, log, backup/, extract/, downloaded
      ZIPs) with the same `.htaccess`-deny treatment as `storage/sessions`
      and `storage/logs`
- [x] Update-performing actions (begin/stage/rollback/abort/upload)
      restricted to the `owner` admin role; checking status is open to any
      logged-in admin
- [x] `docs/CHANGELOG.md` updated (not `docs/THEME-DEVELOPMENT.md` — this
      isn't theme-facing)
- [x] PHP-compatibility warning banner (release's minimum PHP vs. the
      server's) — convention decided: a `min_php` key in the release's own
      `version.php` (`UpdateService`'s GitHub JSON still has no such field
      natively, so this can't be known before a ZIP is actually fetched).
      Read via regex (never `include`d) by `UpdaterService::parseVersionMeta()`
      in three places: `beginFromUpload()` (manual ZIP, blocks immediately),
      `stageValidate()` (GitHub path, blocks before `stageReplace()` — no
      files touched), and `redownloadRelease()`/`peekMinPhp()` (proactive
      preview surfaced by the existing "Re-download Release" button, before
      the admin ever clicks "Update Now")
- [x] `README.md` — "Updating" section added
- [x] No resume-from-arbitrary-stage in the UI — a stuck/orphaned session
      only offers Abort (and Rollback, once past backup), not "continue
      from where it left off". Fixed: since every stage was already
      independently re-runnable server-side (`UpdaterService::runStage()`
      dispatches by name, lock tracks `last_stage`/`failed_stage`), the gap
      was purely client-side — `admin/update.php` now exposes the lock's
      stage state as `window.LGBA_UPDATE_LOCK`, and `update.js`'s new
      `resumeFromLock()` re-renders the stage list as already-done up to
      `last_stage`, then a new **Resume** button continues `runStage()`
      from there (retrying `failed_stage` in place if one is set).
- [x] `PHP Test Suite/` coverage —
      `Integration/UpdaterServicePipelineTest.php` (23 tests): lock
      lifecycle (`begin`/`abort`/`currentLock`), `preflight`/`download`/
      `verify`/`backup`/`extract`/`validate` against `file://` fixture
      releases (including both the compatible and PHP-incompatible
      `validate` paths added this session), `rollback()`'s DB round-trip,
      `migrate` against the real `install/migrations/*.sql` files,
      `systemStatus()`/`migrationStatus()`, `redownloadRelease()`'s
      `min_php`/`php_compatible` reporting, and `createFullBackup()`.
      `stageReplace()`/`stageCleanup()` (mutate `LGB_ROOT`/delete
      `install/` for real under this suite's bootstrap) and
      `beginFromUpload()` (gated by `is_uploaded_file()`, unsatisfiable
      outside a real HTTP upload) are deliberately excluded — see the
      test file's own docblock and `PHP-TEST-SUITE.md`. Found and fixed a
      real bug while writing this: `begin()`'s fallback archive filename
      (used only when a caller omits `download_name`) interpolated
      `$release['version']` — sourced from a GitHub release tag name —
      into a filesystem path unsanitized, unlike `beginFromUpload()`'s
      equivalent fallback; now goes through the same `archiveFilename()`
      sanitizer.

## LGB-019. Remaining update-page parity with Lumora Gallery

**Status:** Complete. All checkboxes done.

- [x] **System Status panel** — `UpdaterService::systemStatus()` + a table
      on the Updates page (PHP version, `ZipArchive` extension,
      `allow_url_fopen`, `LGB_ROOT` writable, `storage/updates/` writable,
      free disk space). Distinct from the one-shot preflight stage — no
      lock/session required, so it's a standing diagnostic view.
      Verified all 6 checks pass against the preview install.
- [x] **Standalone "Re-download release" action** — `downloadToFile()`/
      `verifyArchive()` extracted out of `stageDownload()`/`stageVerify()`
      as shared private helpers, then `redownloadRelease()` calls them
      directly with no lock/session involved. Uses the same standard
      archive path a real update session would use, so a later "Update
      Now" finds it already downloaded and skips re-fetching.
- [x] **Full Backups panel** — `createFullBackup()`/`listFullBackups()`/
      `deleteFullBackup()`/`fullBackupPath()`, a dedicated
      `admin/download_backup.php` streaming endpoint (owner-role-gated,
      path-containment-validated), and UI on the Updates page with a
      3-backup retention cap (`UpdaterService::FULL_BACKUP_RETENTION`).
- [x] **`update_auto_check` wired up** — added a real "Automatically
      check for updates" checkbox to the Update Settings form, and the
      opportunistic trigger it needed to mean anything:
      `admin_header()` now calls the non-forced `UpdateService::check()`
      (which only makes a live request when the cache is actually stale)
      gated behind the setting, instead of always reading cache-only.

**Bug found and fixed while verifying `createFullBackup()` against the
preview install, not just by reading the code:** it originally only
excluded `storage/updates/` from the ZIP, which meant `storage/sessions/`
got walked too. Reproduced a real `ZipArchive::close()` "Permission
denied" this way in testing (a session file owned by a different user
than the one running the backup couldn't be read) — moot in normal
production use where the web server user owns both, but it exposed a
real design flaw independent of that: a backup ZIP has no business
containing other admins' live session state (nothing to gain after a
restore, and mild exposure to hand out in a downloadable file). Now
excludes `storage/sessions/` and `storage/logs/` too, and any single
unreadable file is skipped with a logged note instead of failing the
whole backup with an opaque libzip error.

## LGB-020. Dedicated banned/whitelisted IP management page

**Status:** Complete. All checkboxes done.

- [x] `install/migrations/002_whitelisted_ips.sql` — `lgb_whitelisted_ips`
      table (mirrors `lgb_banned_ips`), applied to the preview database
      directly since `install/migrations/` no longer exists there (it was
      deleted by the installer's self-cleanup — a real update pipeline run
      would apply it via `UpdaterService::stageMigrate()` instead)
- [x] `SpamService::isIpWhitelisted()`/`whitelistIp()`/`unwhitelistIp()`/
      `listWhitelistedIps()` — whitelisting an IP also removes any
      existing ban for it, and `isIpBanned()` now returns `false` for a
      whitelisted IP regardless of what `lgb_banned_ips` says, so a
      whitelist entry always wins
- [x] `banIp()`'s signature changed `void` → `bool` (`false` = skipped
      because the IP is whitelisted) — updated both call sites
      (`admin/entries.php`'s "Ban IP" action, the new page's manual-ban
      form) to surface that as an explicit error instead of a silent
      no-op false-positive "banned" message
- [x] `admin/banned-ips.php` — manual ban-by-typing-an-IP form (not just
      via the entry "Ban IP" action), the existing banned-IP table +
      unban (moved out of `settings.php`), and a parallel whitelist
      section (add/remove, with reason)
- [x] Added "Banned IPs" nav item; `settings.php` now links through to
      this page instead of embedding the banned-IP table itself
- [x] Verified the whitelist-overrides-ban interaction directly against
      the preview database (ban → whitelist → confirm unbanned and
      no-longer-bannable → confirm `isIpWhitelisted()` true), not just by
      reading the code

## LGB-021. Custom theme Winged Reverie

**Status:** Complete.

Create guestbook theme for my Collective skin Winged Reverie.

- **Reference screenshot and theme dir:** `/mnt/Winterfell/Coding/Github/Scripts/Lumora Guestbook/custom themes/WingedReverie`
- **Source CSS:** `/mnt/Winterfell/Fansites/unloved-heart.net/public_html/skins/3-wingedreverie`

Built `custom themes/WingedReverie/template.html` + `style.css`, reproducing
the source skin's dreamy glassmorphism — blush/lilac/mint pastel palette,
glass-panel cards with backdrop blur, pill-shaped inputs/buttons, and its
Cinzel/Cinzel Decorative/Cormorant Garamond/Crimson Text/Libre Baskerville
Google Fonts — using this project's `lum-` component classes so no PHP or
`ThemeRenderer.php` changes were needed. Copied the source skin's own
`header.webp`/`title.png` art into `custom themes/WingedReverie/images/`
(same asset-bundling convention as Lumora Gallery's bespoke reskins).
Added a dark-mode variant (the source skin has none of its own) so the
shared colour-mode toggle isn't inert. Verified by copying into the local
preview install's `themes/` directory, switching `theme` to
`WingedReverie` in `lgb_settings`, and checking both light and dark mode
render correctly, then reverting to `default` and removing the temporary
copy — `custom themes/` itself is reference material, not something
`ThemeRenderer.php` loads directly (`LGB_THEMES_DIR` only points at
`themes/`), so a site owner must copy this folder into `themes/` to
actually use it, same as every other bespoke reskin.

## LGB-022. Admin password recovery

**Status:** Complete. Self-service email-based reset now exists; the
manual SQL `UPDATE` documented in `docs/TROUBLESHOOTING.md` stays as the
fallback for hosts where outbound mail doesn't work.

**Why this is bigger than it sounds:** `lgb_admins` has no `email` column
today (confirmed in `install/migrations/001_initial_schema.sql`), the
installer's admin-creation form only collects a username and password, and
there is no logged-in "My Account" page at all — an admin currently has no
self-service way to change their own password or set an email address
post-install. An email-based reset flow can't exist until admins actually
have an email on file, so this ticket has to land that first, not just the
reset flow itself.

- [x] **`install/migrations/003_admin_email.sql`** — `ALTER TABLE lgb_admins
      ADD COLUMN email VARCHAR(190) NULL AFTER username`. Nullable (not
      `NOT NULL`) specifically so it applies cleanly to existing installs
      via `UpdaterService::stageMigrate()` without breaking an admin row
      that predates this column — existing admins backfill their email via
      the new account page below rather than the migration guessing one.
- [x] **Installer**: add a required "Admin email" field to
      `install/index.php`'s admin-account section — new installs always
      have one from the start, only upgraded installs need the backfill
      path.
- [x] **`admin/account.php`** ("My Account") — a small new page,
      logged-in-admin-only, where an admin can: set/update their own
      email address, and change their own password (current password
      required to confirm, mirroring how a reset would work but for the
      already-authenticated case). This is the natural place the missing
      self-service password change belongs regardless of the reset flow,
      and it's also how an existing pre-email-column admin actually gets
      an email on file.
- [x] **`lgb_admins` reset columns** (same migration as email, or a
      follow-up one): `reset_token_hash VARCHAR(64) NULL`,
      `reset_expires_at DATETIME NULL`. Columns directly on `lgb_admins`
      rather than a separate table — only one active reset per admin is
      ever meaningful, so a join table would be pure overhead here.
- [x] **`AuthService::requestPasswordReset(string $usernameOrEmail): void`**
      — looks up the admin by username or email; if found, generates a
      high-entropy token (`random_bytes(32)`, hex-encoded), stores only
      `hash('sha256', $token)` (never the raw token — same principle as
      never storing a real password in plain text) with a short expiry
      (60 minutes), and emails a reset link via `lgb_send_mail()`.
      **Always returns the same generic "if that account exists, an email
      was sent" response regardless of whether a match was found** — this
      must not become a way to enumerate valid admin usernames/emails.
- [x] **`AuthService::resetPassword(string $token, string $newPassword):
      bool`** — looks up the admin by `hash('sha256', $token)`
      (`hash_equals()` for the comparison, not `=`), rejects if expired or
      not found, sets the new `password_hash()`, and clears the reset
      columns so the token is single-use.
- [x] **`admin/forgot-password.php`** — "Forgot password?" link added to
      `admin/index.php`'s login form; a simple username-or-email form
      posting to `requestPasswordReset()`, CSRF-protected, with a basic
      rate limit (e.g. reject a second request for the same account within
      a short window) so the request form can't be used to spam an admin's
      inbox.
- [x] **`admin/reset-password.php?token=...`** — validates the token
      (existence + not expired) before showing a new-password form;
      invalid/expired shows a generic "this link is no longer valid, request
      a new one" message rather than distinguishing "expired" from
      "never existed" (same enumeration-avoidance principle as the request
      step).
- [x] Update `docs/TROUBLESHOOTING.md`'s "forgot password" entry to lead
      with the new self-service flow, keeping the manual SQL `UPDATE` as
      the documented fallback for hosts where outbound mail doesn't work
      at all.
- [x] Note in `docs/CHANGELOG.md` under Added once shipped.

**Explicitly out of scope for this ticket** (would need its own ticket
later if wanted): inviting/creating *additional* admin accounts from the
UI — right now the only way any admin account gets created at all is
`install/index.php`'s one-time owner setup, so "recovery" here only needs
to cover recovering access to that single account, not a multi-admin
management screen.

## LGB-023. Mobile CSS pass

**Status:** Complete. All 5 checkboxes done.

LGB-008 already claimed "responsive rules" for the `default` theme, but
that had never been verified against a real mobile viewport, and the
admin panel (`admin/assets/admin.css`) had never been checked at mobile
widths at all — only ever tested at desktop width during
LGB-013/LGB-014/LGB-022 verification.

- [x] Audit the `default` public theme (sign form, entry cards, honeypot,
      pagination, alerts) at common mobile widths (375px, 414px) — nothing
      overflows horizontally, touch targets are large enough, the
      dark-mode toggle stays reachable. Also audited `classic-fansite`
      (LGB-011) and the `WingedReverie` custom theme (LGB-021) at the
      same widths since both existed by the time this landed. **All
      three already passed clean, no CSS changes needed** — the honeypot
      field's own hidden `<label>`/`<input>` report as "overflowing" to a
      naive per-element bounding-box check (it's 371px wide as authored)
      but never actually causes page scroll, since `.lum-honeypot`'s
      `position: absolute` + `clip: rect(0 0 0 0)` already removes it
      from flow — confirmed a false positive by checking
      `document.documentElement.scrollWidth` stayed equal to the
      viewport width throughout.
- [x] Audit the admin panel at the same widths — nav (`.lgba-nav`)
      collapses or wraps sensibly instead of clipping, tables
      (`.lgba-table`, banned-IP list, backups list, entries list) don't
      force horizontal scroll on the whole page, forms and the
      GitHub/Manual-Update tab switcher remain usable. **This is where
      the real bug was**: `.lgba-nav` had no `flex-wrap`, so on a narrow
      viewport the nav's own content forced the entire page wider than
      the viewport rather than wrapping — every nav item past "Dashboard"
      was pushed off-screen with no way to reach it. `.lgba-filter-tabs`
      and `.lgba-pagination` had the identical latent gap (no `flex-wrap`,
      just not yet visible with today's short entry list/tab count).
- [x] Fixed: `flex-wrap: wrap` added to `.lgba-nav`, `.lgba-nav ul`,
      `.lgba-nav-user`, `.lgba-filter-tabs`, and `.lgba-pagination`. New
      `.lgba-table-scroll` wrapper class (`overflow-x: auto` on the
      wrapper, not the `<table>` itself — a `<table>` forced to
      `display: block` loses its tabular layout) added around every
      `<table class="lgba-table">` in `banned-ips.php` (2) and
      `update.php` (3), so a wide table scrolls on its own instead of
      taking the whole page with it. Verified: System Status's table
      (widest, due to its detail column) now scrolls independently at
      375px while `document.documentElement.scrollWidth` stays at the
      viewport width.
- [x] Propagate to `custom themes/` — **no-op**: no canonical-theme CSS
      actually changed (`default`/`classic-fansite` were already clean),
      so there's nothing new for `WingedReverie` to inherit. Confirmed
      `WingedReverie`'s own `@media (max-width: 768px)`/`(max-width:
      480px)` rules (from LGB-021, mirroring its source skin's
      `mobile.css` breakpoints) already handle 375px cleanly as-is.
- [x] Note in `docs/CHANGELOG.md` under Fixed — the admin-panel fixes
      only, since no canonical *theme* CSS changed (the admin panel isn't
      part of the theme system either way — CHANGELOG Rules' "canonical
      themes only" carve-out is specifically about which *themes* get
      documented, not a blanket exclusion of non-theme fixes, which this
      project's changelog has always included).

## LGB-024. Admin login "Remember me"

**Status:** Complete. All 7 checkboxes done.

Admin sessions previously lasted only until the browser closed
(`session_set_cookie_params(['lifetime' => 0, ...])` in `bootstrap.php`).
Mirrors the `remember_tokens` pattern Lumora Gallery already ships
(selector + hashed validator, same principle as LGB-022's password-reset
tokens: never store the raw token, only its hash) — including token
rotation on every silent re-auth and revoke-all-on-mismatch theft
detection, both present in Gallery's `lumora_check_remember_cookie()`
even though the ticket text below didn't spell them out explicitly.

- [x] **`install/migrations/004_remember_tokens.sql`** — new
      `lgb_remember_tokens` table: `id`, `admin_id`, `selector` (looked up
      directly, not hashed — same reasoning as a reset token's selector
      would need if this project had one), `hashed_validator`
      (`VARCHAR(64)`, `hash('sha256', ...)`), `expires_at`, `created_at`.
      Multiple rows per admin allowed (one per device/browser), not a
      single-active-token model like LGB-022's password reset — logging
      in from a phone shouldn't invalidate a "remember me" on a desktop.
- [x] **`AuthService::createRememberToken(int $adminId): array{selector, validator}`**
      — generates and stores a new token, returns the raw selector+validator
      pair (only place the raw validator ever exists outside the cookie).
- [x] **`AuthService::attemptRememberLogin(string $selector, string $validator): bool`**
      — looks up by selector, `hash_equals()` against the stored hash,
      rejects if expired, logs the admin in on success
      (`session_regenerate_id()` same as a normal login). Also rotates the
      token (delete + reissue, with a fresh cookie) on every successful
      call, and — if the selector matches but the validator doesn't,
      which only happens if a cookie value has leaked — revokes every
      token for that admin immediately via `clearRememberTokens()`.
- [x] **`AuthService::clearRememberTokens(int $adminId): void`** — clears
      *every* remember token for an admin; called from
      `updatePassword()`/`resetPassword()` (a changed password should end
      every remembered device, not just the current one) and internally
      on the theft-detection path above. `logout()` does its own
      selector-scoped single-row delete instead of calling this method —
      "just the current device" and "every device" can't be the same
      no-argument method, so logout's narrower behavior is separate code,
      not a second call path into this one.
- [x] `admin/index.php` — "Remember me" checkbox on the login form; on
      success, sets a persistent cookie (`HttpOnly`, `Secure` when HTTPS,
      `SameSite=Lax`, matching the session cookie's own flags, 30-day
      lifetime matching Gallery's `LUMORA_REMEMBER_DAYS`) holding
      `selector:validator`. New shared `lgb_is_https()` helper
      (`include/functions.php`) replaces the inline HTTPS check that used
      to live only in `bootstrap.php`, now reused by every cookie this
      project sets.
- [x] Bootstrap-time check (`AuthService::checkRememberCookie()`, called
      from `bootstrap.php` right after session start when no session is
      already active) — parses and format-validates the cookie before
      ever touching the database, then hands off to
      `attemptRememberLogin()`.
- [x] Update `docs/THEME-DEVELOPMENT.md`/`README.md` — not needed, purely
      admin-side.
- [x] Note in `docs/CHANGELOG.md` under Added.

Verified end-to-end against the local preview install via direct HTTP
requests (cookie jars, not the browser tab — this needed inspecting raw
`Set-Cookie` headers and `lgb_remember_tokens` row state directly):
login with "Remember me" issues the cookie and DB row; a request with no
session cookie but a valid remember cookie silently re-authenticates and
rotates the token; a request with a valid selector but a tampered
validator gets rejected and wipes every token for that admin; `logout()`
clears only the current device's row and expires its cookie; changing
the password via `admin/account.php` clears every row for that admin.
`composer stan` (level 6) and the Unit suite both stay clean.

## LGB-900. PHP Test Suite

**Status:** Complete. All 3 checkboxes done — 126 tests (68 Unit + 58
Integration), 240 assertions, all passing against PHP 8.4 locally.
`composer stan` (level 6) also clean. See `PHP Test Suite/README.md` for
how to run any of this and `PHP Test Suite/PHP-TEST-SUITE.md` for a
per-file coverage index.

**Real bug found and fixed via `SchemaMigrationsTest.php`, not just by
reading the code:** both `install/index.php`'s `runInstall()` and
`UpdaterService::stageMigrate()` split a migration file into individual
SQL statements with a naive `explode(';', $sql)` — splitting on *every*
literal semicolon in the raw file, including ones inside `--` comments.
`003_admin_email.sql`'s own header comment contains "...existing
installs; an admin..." — a semicolon mid-comment — which corrupted the
statement that followed it and would have broken on a real install or a
real upgrade, not just in the test database. Fixed with a new shared
`lgb_split_sql_statements()` helper (`include/functions.php`) that strips
comments before splitting, used by both call sites and by the test
suite's own `IntegrationTestCase::createTestSchema()`. Also fixed two
minor `phpstan level 6` findings while triaging the first clean run:
dead `is_array()` checks in `UpdateService::fetchLatestRelease()` (the
value was already statically guaranteed to be an array) and a missing
`@return array<string, mixed>` docblock on
`UpdaterService::lockOrFail()`.

- [x] Scaffold `PHP Test Suite/` mirroring Gallery/Press: `composer.json`,
      `phpunit.xml`, `phpstan.neon`, `Unit/`, `Integration/`,
      Docker-based PHP 8.2/8.3/8.4 matrix runner
- [x] Unit tests for every service class — pure logic only where a
      service has any (`SpamService`, `GuestbookConfig`'s cache reads,
      `ThemeRenderer`, `UpdateService::renderNotes()`); DB-touching
      methods are covered under Integration/ instead, since
      `GuestbookDB` is a static singleton with a hardcoded MySQL DSN and
      no swappable driver to mock against. `UpdaterService`'s self-update
      pipeline is **not** covered yet — real, substantial scope on its
      own (network calls, ZIP extraction, file replacement), tracked
      under LGB-018's own "PHP Test Suite/ coverage" checkbox instead of
      folded into this scaffolding pass.
- [x] Integration tests for install → sign → moderate flow
      (`InstallSignModerateFlowTest.php`), at the service layer rather
      than through a real HTTP request — matching the convention already
      established by Lumora Gallery/Press's own Integration/ suites.

## LGB-025. Updates page summary card

**Status:** Complete. All 4 checkboxes done.

Mirrors the metadata summary card at the top of Lumora Gallery's own
Updates page (`admin/update.php`) — a 3-column at-a-glance grid above the
existing System Status / release-source sections, replacing the current
bare `<p>Installed version: ...</p>` line.

- [x] `UpdaterService::migrationStatus(): array{applied: int, total:
      int|null, pending: int|null}` — new read-only method (distinct from
      `stageMigrate()`, which mutates the DB and only runs mid-update).
      `total`/`pending` are only knowable while `install/migrations/`
      happens to still be on disk, which is **not** the normal state for
      Guestbook (unlike Gallery): `install/` deletes itself after a
      successful install per the "Never Run the Installer Against the
      Live Source Tree" rule in CLAUDE.md, so on a properly locked-down
      site those come back `null` and the card just shows the applied
      count with no pending/up-to-date claim it can't actually back up.
- [x] Build the 3-column grid in `admin/update.php`: Installed
      Version / Database Schema Version / Installed At (`LGB_ROOT`,
      already shown elsewhere on this same page in System Status, so not
      a new admin-path-disclosure precedent) in column 1; Update Status
      badge / Release Channel / Last Checked in column 2; Update Source
      (provider is always "GitHub Releases" — Guestbook has no
      alternate-provider abstraction like Gallery's) / Repository / "View
      all releases" link in column 3.
- [x] New `lgba-summary-card` / `lgba-summary-grid` / `lgba-status-badge`
      (`-success`/`-warning`/`-danger`/`-muted` variants) CSS in
      `admin/assets/admin.css`, matching the existing `lgba-` token
      palette (no Bootstrap in this admin panel, unlike Gallery's).
- [x] Verified against the local preview install, logged in as the owner
      admin, both light and dark mode.

## LGB-901. Release packaging script

**Status:** Complete. All 1 checkbox done.

- [x] `build-release.sh` (project root, mirroring Lumora Press's flat
      placement over Lumora Gallery's `scripts/` subdir) — reads the
      version from `LumoraGuestbook/version.php`, builds
      `Releases/LumoraGuestbook-v{version}.zip` +
      `Releases/LumoraGuestbook-v{version}.zip.sha256` via `rsync`+`zip`,
      excludes `.git*`/OS-editor cruft/a real `config/config.php`, and
      ships `storage/sessions`, `storage/logs`, `storage/updates` as empty
      protected shells (their `.htaccess`/`.gitkeep` only, matching
      `LumoraGuestbook/.gitignore` exactly). `install/` is deliberately
      **not** excluded — it's what a fresh install needs, and what
      `UpdaterService::stageReplace()` copies back onto an existing install
      mid-update. Refuses to overwrite an already-built version. Verified
      by actually running it: checked the resulting ZIP contains every
      required top-level path (`version.php`, `bootstrap.php`, `index.php`,
      `admin/`, `include/services/`, `install/` with its migrations), no
      `.git`/config.php/runtime data leaked in, and — the one real bug this
      surfaced — that the `.sha256` file's format actually round-trips
      through `UpdaterService::verifyArchive()`'s parser: piping
      `sha256sum`'s output through `awk '{print $1}'` (as Gallery/Press's
      own scripts do) would have stripped the filename column that
      `verifyArchive()`'s regex requires, silently skipping checksum
      verification for every release this script built. Left un-piped
      instead, confirmed with `sha256sum -c` against the built ZIP.

## LGB-026. Move System Status below Update Settings on Updates page

**Status:** Complete. All 1 checkbox done.

- [x] Reorder `admin/update.php`: `System Status` (the PHP/ZipArchive/disk
      checks table) now renders after the `Update Settings` form instead
      of right below the summary card — the summary card and the
      GitHub/Manual Update tabs (the parts an admin actually looks at
      first) now come before the standing diagnostic checklist. No markup
      or logic changes, purely a reorder of the existing block.

## LGB-027. Front page installer redirect + auto-detected Website URL

**Status:** Complete. All 2 checkboxes done.

Requested by Ariane after hitting a confusing dead end on a fresh
deployment: the front page just echoed a plain "not installed" message
instead of pointing anywhere, and the installer's Website URL field always
started blank even though the common case (guestbook installed under the
same domain as the site it belongs to) is guessable from the request
itself.

- [x] `index.php` now redirects to `install/` instead of echoing
      bootstrap.php's plain "not installed" text — checked via a new
      `lgb_is_installed()` helper (`core-paths.php`) ahead of
      `require bootstrap.php`, since bootstrap.php itself exits before
      index.php's own code would ever get a chance to redirect. Scoped to
      the front page only, per the request — `admin/*.php` and the AJAX
      endpoints still get bootstrap.php's existing plain-text 503, since
      redirecting a JSON-expecting AJAX caller to an HTML page would be
      worse than the status quo there.
- [x] `install/index.php`'s Website URL field now pre-fills with
      `lgb_detect_base_url()`'s guess (scheme + host + subdirectory of the
      current request) instead of starting blank, with a hint line under
      the field ("Auto-detected from this domain — edit if...") and the
      field stays a normal editable `<input>` — a POST still overwrites it
      like every other field, so nothing about this locks the value in.

## LGB-028. Concurrent admin sessions across multiple installs on one domain

**Status:** Complete. All 4 checkboxes done.

Ariane runs two separate installs on the same domain
(`https://coding.unloved-heart.net/guestbook/` — live production — and
`https://coding.unloved-heart.net/lumoraguestbook/demo/` — test) and wants
to stay logged into both admin panels at the same time, rather than one
login silently signing the other out.

Confirmed root cause matched the ticket's own hypothesis exactly: both the
session cookie and the "remember me" cookie collided across installs.
`install/index.php` wrote the literal string `'LGB_SESSION'` as
`session_name` for *every* install (not actually unique despite being
config-driven), `bootstrap.php`'s `session_set_cookie_params()` hardcoded
`'path' => '/'`, and `AuthService::REMEMBER_COOKIE` was a fixed
`'lgb_remember'` constant also scoped to `path => '/'` — three separate
identical-across-installs values, any one of which alone would have been
enough to cause the collision.

- [x] `bootstrap.php`'s `session_set_cookie_params()` — `Path` was
      hardcoded `/`, not install-scoped; `session.name` was
      config-driven in principle but every install's config held the same
      literal string, making it not actually unique in practice.
- [x] "Remember me" cookie (`AuthService`, LGB-024) — same finding:
      `REMEMBER_COOKIE` was a fixed class constant (`'lgb_remember'`), and
      `setRememberCookie()`/`clearRememberCookie()` also hardcoded
      `path => '/'`.
- [x] Fixed both, using the install's own `app_key` (already generated
      uniquely per install by `install/index.php`, previously unused
      anywhere at runtime) as the source of uniqueness rather than
      anything URL/path-derived — robust even if an install later moves to
      a different subdirectory:
      - `install/index.php` now writes `session_name` as
        `'LGB_SESSION_' . <8-char hash of app_key>` instead of the literal
        string.
      - New `LGB_APP_KEY` constant (`bootstrap.php`, from
        `$lgbConfigFile['app_key']`) and `AuthService::rememberCookieName()`
        (private, same hash-suffix formula) replace the fixed
        `REMEMBER_COOKIE` constant.
      - New `lgb_cookie_path()` (`include/functions.php`) replaces every
        hardcoded `'path' => '/'` (session cookie in `bootstrap.php`, both
        remember-me `setcookie()` calls in `AuthService`) with the
        install's actual subdirectory, derived from
        `lgb_detect_base_url()` (the live, request-derived location — not
        `lgb_base_url()`, which can be overridden in `GuestbookConfig` for
        display purposes and shouldn't drive cookie scoping).
      - Existing installs (predating this fix) keep the old shared
        `'LGB_SESSION'` name until their `config.php` is edited by hand —
        this can't be auto-migrated, since there's no code path that
        rewrites an already-installed site's config file outside of a
        rollback restoring a prior backup.
- [x] Verified against two real, freshly-installed throwaway sites
      (`lgb028-siteA`/`lgb028-siteB`, both under `localhost`, separate
      databases) using **one shared cookie jar** — reproducing the exact
      collision scenario end to end via `curl`, not just unit-level
      assertions: confirmed the two installs get different `session_name`
      values in their generated `config.php`, logged into both admin
      panels with the same cookie jar, confirmed the `Set-Cookie` headers
      use different names *and* different `path` scoping
      (`LGB_SESSION_4c0e0a84` @ `/lgb028-siteA/` vs. `LGB_SESSION_6b05e751`
      @ `/lgb028-siteB/`), and confirmed both dashboards stayed
      simultaneously logged in (each showing its own admin username) using
      that one shared jar. Both throwaway installs and databases removed
      afterward. 8 new/updated unit and integration tests
      (`FunctionsTest.php`, `AuthServiceTest.php`).

      **Real bug found and fixed while verifying, not a code bug:**
      applying this session's earlier file-permission hardening
      (`chmod 0640` on `config.php`, LGB-SEC-001) to the *existing* preview
      install broke it immediately — `www-data` isn't a member of the
      file-owning `youruser` group on this dev box, so group-readable `0640`
      left the web server with zero access, a real "Permission denied"
      fetching `config/config.php` (site-wide 500). `0640` is still
      correct for the real deployment model it targets (owner account also
      runs the web server, the shared-hosting norm), and a *fresh* install
      on a box already set up with the documented recursive `config/` ACL
      inherits web-server read access automatically — this only bites an
      existing `config.php` that predates that ACL setup, exactly this
      dev box's case. Fixed with a scoped `setfacl -m u:www-data:r
      config/config.php`; documented in `docs/TROUBLESHOOTING.md`.

