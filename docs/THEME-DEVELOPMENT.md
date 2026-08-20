# Theme Development

A theme is a folder under `themes/` containing exactly two files:

- `template.html` — the page shell, with `{TOKEN}` placeholders substituted
  by `include/services/ThemeRenderer.php`
- `style.css` — all visual styling for the theme

A theme file must never contain security-sensitive logic (CSRF, spam
checks, auth) or business logic — that all lives in `include/services/`.
Theme files are presentation only. See CLAUDE.md's Theme Philosophy for the
full rationale.

## Template Tokens

`ThemeRenderer::page()` substitutes these tokens in `template.html`:

| Token | Description |
|---|---|
| `{CHARSET}` | Always `UTF-8`. |
| `{PAGE_TITLE}` | Page-specific title prefix (currently always empty on the public guestbook page — reserved for future multi-page use), followed by a trailing " — " when non-empty. |
| `{SITE_TITLE}` | The guestbook's configured title (Admin → Settings). |
| `{THEME_URL}` | Base URL to the active theme's own folder — use for any theme-relative asset (`{THEME_URL}some-image.png`). |
| `{BASE_URL}` | Base URL of the guestbook installation itself. |
| `{CONTENT}` | The rendered guestbook fragment — sign form, entries, pagination. See below. |
| `{POWERED_BY}` | A plain, visible "Powered by Lumora Guestbook" credit link. Remove or edit freely — there is no enforcement mechanism of any kind, unlike the old gbook script this project replaces. |
| `{COLOR_MODE_INIT}` | An inline `<script>` that sets `data-bs-theme` on `<html>` before first paint, based on `localStorage` or `prefers-color-scheme`. Place inside `<head>`. |
| `{COLOR_MODE_TOGGLE}` | A button that flips light/dark mode and persists the choice. Place wherever your header layout wants it. |

## The `{CONTENT}` Fragment

`{CONTENT}` is produced by `ThemeRenderer::guestbookFragment()`, which
combines (in order): a notice/error banner, the sign form, the entries
list, and pagination. This fragment intentionally has no `<html>`/`<head>`
wrapper, so a future Lumora Press/Gallery plugin could embed it directly —
see CLAUDE.md's Future Compatibility section. As a theme author you don't
call this directly; it's already inserted at `{CONTENT}` by the time your
template renders.

## CSS Conventions

- Every class is prefixed `lum-` (shared with Lumora Gallery and Lumora
  Press, so a visitor moving between a Press blog, a Gallery, and a
  Guestbook on the same site sees one coherent design language).
- Colour tokens are CSS custom properties prefixed `--lum-`, defined on
  `:root` for light mode and overridden under `html[data-bs-theme="dark"]`
  for dark mode. Every canonical theme ships both.
- Bootstrap 5 (via CDN, see `template.html`) provides the grid/utility
  classes (`container-xl`, spacing utilities, etc.); `style.css` only needs
  to define Lumora-specific components, not a whole layout system from
  scratch.

### Components every theme must style

See CLAUDE.md's Public-Facing CSS Rule for the full list. In short: the
entry list/cards (`.lum-entry`, `.lum-entry-header`, `.lum-entry-message`),
private-entry placeholders (`.lum-entry-private`,
`.lum-entry-private-notice`), admin replies (`.lum-entry-reply`), the sign
form (`.lum-sign-form`, `.lum-form-row`, `.lum-honeypot`), buttons
(`.lum-button`, `.lum-button-primary`), pagination (`.lum-pagination`),
and notices/alerts (`.lum-notice`, `.lum-alert`, `.lum-alert-error`).

`themes/default/style.css` is the canonical reference implementation for
every one of these classes — copy its structure when building a new theme
rather than guessing markup from this document alone.

## Honeypot Field

The sign form includes a hidden field
(`SpamService::HONEYPOT_FIELD`, rendered inside `.lum-honeypot`) that must
stay visually hidden but reachable by assistive technology — never
`aria-hidden`, never `display: none` (some bots skip fields hidden that
way). `themes/default/style.css`'s `.lum-honeypot` rule (clip-based hiding)
is the pattern to copy.

## Status

Two canonical themes ship today: `default` (plain, modern, functional) and
`classic-fansite` (deep-purple banner/nav/footer shell, sharing design
language with Lumora Gallery's and Lumora Press's own `classic-fansite`
themes). `classic-fansite` introduced no new template tokens or markup —
it only restyles the same `lum-` classes `default` uses, plus its own
`--fs-`-prefixed customisation variables for shell-level chrome (banner,
nav bar, footer) that `default` doesn't need, mirroring the naming
convention Lumora Gallery's own `classic-fansite` theme already uses for
the same purpose. Bespoke custom reskins belong under `custom themes/`,
not `themes/` — see CLAUDE.md's Custom Theme Rules.
