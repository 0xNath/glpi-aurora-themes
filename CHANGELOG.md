# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.4.3] - 2026-12-26

### Security
- **Endpoint authorization & CSRF hardening**: enforce `POST` (HTTP 405 otherwise) on
  `front/preference.form.php`, `front/entity.form.php`, and `front/profile.form.php`;
  enforce item-level `$user->can($targetUserId, UPDATE)` and `$profile->can($profileId, UPDATE)`;
  enforce `READ` rights and entity access checks in `PreferenceTab`, `EntityTab`, and
  `ProfileTab`; cap `php://input` to 4 KiB and add `X-Content-Type-Options: nosniff` on
  `ajax/preference.php` and `ajax/extract_colors.php`.
- **SSRF & ReDoS hardening (`WebsiteColorExtractor`)**: reject trailing-dot hostnames,
  backslashes, single-label internal hosts, and non-canonical IPv4 encodings (direct and
  proxy modes); block NAT64, 6to4, Teredo, multicast, site-local, discard, and SIIT IPv6
  prefixes; avoid malformed `CURLOPT_RESOLVE` on IPv6 literals; hide raw `curl_error()`
  details from JSON responses; replace overlapping CSS selector regexes with a single
  linear-time pass; cap stylesheet fetch attempts and total extraction duration; strip
  control chars and invalid UTF-8 from extracted brand names and config labels.
- **SCSS comment breakout fix (`ThemeResolver::renderCompanyScss`)**: strip all `*`, `/`,
  and ASCII control characters from `/* theme-name: ... */` headers.
- **Runtime CSS caching & state consistency**: verify `?v=` hash via `hash_equals()` and
  send `Vary: Cookie` only after rendering succeeds in `ajax/theme_css.php`; update
  `glpi_users.palette` before mutating active custom-theme flags and session state.

### Fixed
- **Plugin lifecycle & activation resilience**: prevent `PRE_ITEM_UPDATE(Config)` from
  wiping `last_aurora_global_palette` during `suspendAuroraPalettes()`, handle all
  deactivation state transitions, and complete activation once idempotently via a
  `plugin_activated` flag in `plugin_init_aurorathemes()` on GLPI 11/12.
- **Theme precedence, contrast & token parity**: normalize legacy palette IDs inside
  `ThemeResolver::resolve()`, preserve inherited entity `use_company_colors` tint when a
  profile rule inherits the entity palette, compute exact WCAG 2.1 contrast crossover in
  `contrastForeground()`, scope runtime overrides to `:not([data-aurora-hydrated])` with
  deduplicated `aurora-company` declarations, complete light/dark GLPI surface/timeline
  tokens in `companySurfaceBlock()` and `renderCompanyScss()`, preserve
  `--tblr-table-bg: transparent;` in static pre-hydration CSS, align `PaletteRegistry`
  swatches/defaults with `plugin/palettes/*.scss`, and harden `ThemeInstaller` atomic temp
  files and orphan `.tmp.*` cleanup.
- **Frontend UX, accessibility & WCAG contrast**:
  - `aurora-switcher.js` / `aurora-switcher.css`: clear `data-glpi-theme-dark` on light
    Company Brand mode, stop click propagation inside `.aurora-switcher__panel` so the
    user menu stays open while using controls, fix `role="menu"` / `role="none"` ARIA
    structure, add arrow-key navigation and `Escape` focus return, cancel overlapping
    transition timers, keep keyboard focus ring visible on active options, use logical
    RTL properties, and align mobile breakpoint to `991.98px`.
  - `aurora-config.js`: preserve `!important` on live preview border color and compute
    WCAG contrast text color on `#aurora-preview-primary`.
  - `aurora-list-sort.js`: ignore bare `#` / `#!` / `javascript:` placeholders in usage
    keys, evaluate `extractItemLabel()` selectors in strict priority order, exclude
    `.user-menu` from sorting and click tracking, preserve non-link dropdown siblings via
    insertion anchors, and drain/filter `MutationObserver` records to navigation menus.
  - `aurora-palettes.css`, `aurora-nord.scss`, `aurora-design.css`,
    `aurora-animations.css`, `preview.html`: add missing light `aurora-company` tokens,
    raise default `aurora-company` primary contrast and Nord `--tblr-danger` (`#e58992`,
    4.95:1 on surface), use `--glpi-mainmenu-fg` on sidebar hover, guard Latte
    toggler-icon invert on dark custom topbars, use `--tblr-primary-fg` on primary
    badges/alerts, scope animations to `[data-glpi-theme^="aurora-"]` without freezing
    GLPI spinners, and sync `preview.html`.

## [1.4.2] - 2026-12-21

### Fixed
- **Theme switcher hidden in GLPI modals and popups**: stop rendering the floating theme
  switcher button inside GLPI iframe modals (e.g. adding a category on the fly from a ticket,
  `?_in_modal=1`), `Html::popHeader()` popups, or pages without a user menu/topbar, while
  still hydrating the active Aurora theme inside modals.

## [1.4.1] - 2026-12-16

### Fixed
- **Horizontal topbar layout custom themes**: apply `--glpi-mainmenu-*` tokens cleanly on
  GLPI's horizontal topbar (`header.navbar.topbar`), emit `--glpi-mainmenu-fg-muted` across
  generated company/user/rule themes, isolate `.secondary-bar` glass styling, preserve
  `.topbar .dropdown-menu` readability without a sticky `backdrop-filter` stacking trap,
  and invert `.navbar-toggler-icon` on light topbar themes.

## [1.4.0] - 2026-12-09

### Added
- **Per-user custom theme builder in User Preferences** (**My Settings > Aurora Themes** and
  **Administration > Users > Aurora Themes**, closing #15): let each user enable a personal
  custom theme based on any Aurora palette (such as Catppuccin Mocha with custom pink/violet
  accents instead of blue), customize primary, secondary/link, and sidebar colors with a live
  preview and one-click **Load base colors** helper, and switch seamlessly via the user menu
  quick-switcher (`aurora-custom`, stored per user in `glpi_configs` under `t_<uid>`).

### Fixed
- **Collapsed vertical sidebar alignment & theme-aware subtle surfaces** (`aurora-design.css`,
  closing #14): centered icons in collapsed `body.navbar-collapsed .sidebar > .container-fluid`
  (`align-items: center`, zero horizontal link/icon offsets while keeping `#navbar-menu` full-width
  for hover flyouts) and overrode Tabler/Bootstrap `--tblr-*-bg-subtle` / `--bs-*-bg-subtle` /
  `-border-subtle` / `-text-emphasis` tokens (including `.bg-warning-subtle` on
  `/front/marketplace.php` updatable plugin cards and KB notes) so they follow the active Aurora
  palette instead of falling back to `#fdeccc`.

## [1.3.3] - 2026-12-09

### Fixed
- **Eliminated Company Brand theme flash (FOUC)** when applying a URL-extracted or custom
  brand palette (`ThemeResolver::renderRuntimeCss()`, `ajax/theme_css.php`, `setup.php`,
  `front/config.php`, `aurora-palettes.css`, `aurora-switcher.js`): deliver resolved brand
  CSS variables and light/dark surfaces directly in `<head>` via a cache-busted, fail-open
  stylesheet, clear GLPI's compiled SCSS cache when saving Company Brand settings, match
  `data-glpi-theme-dark="0"` for light `aurora-company` in `aurora-palettes.css`, and hydrate
  `aurora-switcher.js` synchronously with `data-aurora-hydrated`.
- **Navigation-menu-only visual sorting** (`aurora-list-sort.js`, `Settings`, `ConfigForm`,
  `front/config.php`, `PreferenceTab.php`, `aurora-switcher.js`): removed client-side table
  and card grid sorting so GLPI data lists (Tickets, Computers, Assets, search results) and
  dashboards are never reordered or affected.

## [1.3.2] - 2026-12-09

### Fixed
- **Form & AJAX POST URLs on out-of-tree marketplace directories (`Settings::pluginWebDir()`)**:
  removed `Plugin::getWebDir('aurorathemes', false)` and always resolve the plugin web path as
  `$CFG_GLPI['root_doc'] . '/plugins/aurorathemes'`, which GLPI 11 and 12's router dispatches
  across all `GLPI_PLUGINS_DIRECTORIES` (including `/var/lib/GLPI/marketplace` outside
  `GLPI_ROOT`) and subdirectory installations. Also send `X-Requested-With: XMLHttpRequest`
  alongside `X-Glpi-Csrf-Token` on all plugin AJAX POST requests (`aurora-config.js`,
  `aurora-switcher.js`, `aurora-list-sort.js`).
- **GLPI HTTP proxy support in `WebsiteColorExtractor`**: honor `$CFG_GLPI['proxy_name']`,
  `proxy_port` (default `8080`), `proxy_user`, `proxy_passwd` (decrypted via `GLPIKey`), and
  `proxy_exclusions` for both cURL and PHP stream transports while preserving all SSRF target
  protections.

## [1.3.1] - 2026-12-09

### Fixed
- **Comprehensive GLPI 11 & 12 UI audit & dark/light polish** (`aurora-animations.css`,
  `aurora-design.css`, `aurora-switcher.css`, `aurora-switcher.js`, `aurora-latte.scss`,
  `aurora-palettes.css`, `EntityTab.php`, `ProfileTab.php`, `PreferenceTab.php`,
  `ThemeResolver.php`):
  - Entrance keyframes (`aurora-fade-up`, `aurora-pop-in`, `aurora-slide-in-right`) now
    animate individual `translate` / `scale` properties with `animation-fill-mode: backwards`
    so Popper dropdown positioning and `position: fixed` descendants never jump.
  - Switched bare link styling to zero-specificity `:where()`, scoped topbar and search
    toolbar icon colors away from colored/checked buttons, restored Tabler zebra striping,
    and gave non-switch checkboxes a small corner radius instead of circles.
  - Aligned expanded sidebar items with GLPI's single left border bar and active sub-item
    tokens, swapped the white GLPI logo to the dark variant on light sidebars (`aurora-latte`
    and light Company Brand via `data-aurora-sidebar-tone`), and added `ti ti-palette` tab
    icons to `EntityTab`, `ProfileTab`, and `PreferenceTab`.
  - Fixed dark-theme readability on pastel accents (`--tblr-*-fg`, `.alert-important`, solid
    badges/ribbons while preserving `.badge.bg-warning.text-dark` / `.bg-info.text-dark`),
    GLPI ITIL/validation status colors, `.table-light`, `.bg-dark-lt`, `.bg-white`,
    `.fileupload_info`, Form Editor inline headings, FullCalendar, Helpdesk Home tabs/search,
    Dashboards, Marketplace cards, Impact Analysis, Log Viewer, Rich Text mentions/tags,
    Rules drag placeholders, and legacy FAQ/Notepad blocks.
  - Raised `--tblr-success`, `--tblr-info`, and `--tblr-warning` contrast in `aurora-latte`
    and light Company Brand SCSS to >= 4.5:1 WCAG AA, and mounted `aurora-switcher.js` in both
    mobile (`d-lg-none`) and desktop GLPI 12 user menus with synchronized state.

## [1.3.0] - 2026-12-09

### Added
- **User Preferences tab for aesthetic list sorting** (**My Settings > Aurora Themes** and
  **Administration > Users > Aurora Themes** via `PreferenceTab` + `front/preference.form.php`):
  lets each GLPI user opt in to visual list sorting, choose their preferred mode and scopes,
  and reset local click history. Stored per user in `glpi_configs` (`context =
  'plugin:aurorathemes:user'`) with zero custom SQL tables, synchronized with the topbar
  quick-switcher via `ajax/preference.php`.
- **Disabled by default in both global and user settings**: `list_sort_enabled` defaults to
  disabled in **Setup > Plugins > Aurora Themes**, and each user's preference also defaults
  to disabled so sorting remains completely inactive until enabled globally and opted into
  by the user.
- **Aesthetic client-side list sorting** (`public/aurora-list-sort.js`, topbar quick-switcher,
  and **Setup > Plugins > Aurora Themes**): purely visual ordering for GLPI navigation menus,
  submenus, non-GridStack card grids (via pure CSS `order` with zero DOM mutations), and
  flat non-form list tables (reversible via saved original indices). Supports **GLPI Default**,
  **Alphabetical (A -> Z)** (natural numeric & accent-aware collation), **Reverse (Z -> A)**,
  **Most used first**, and **Recently used first** using privacy-friendly local click counts
  in `localStorage` (capped at 250 entries, with one-click history reset).
- **JavaScript unit test suite** (`plugin/tests/list-sort.test.mjs`), executed by
  `./scripts/test-all.sh` and CI.
- **Modern GLPI 11/12 UI/UX & Typography redesign** (`public/aurora-design.css`): geometric
  system-UI typography with optical smoothing and `tabular-nums` in tables/KPIs/badges,
  opaque high-contrast sticky table headers (`0.72rem` bold uppercase), translucent glass
  topbar, rounded pill sidebar navigation with glowing active accent bar, elevated cards,
  refined Select2/inputs, and custom ITIL timeline bubbles for every palette.
- **Automated WCAG 2.1 contrast tests** (`plugin/tests/run.php`): mathematically verifies
  contrast ratios across all 5 palettes and generated dark/light Company Brand SCSS
  (body >= 7:1, table headers >= 7:1, toolbar icons >= 6:1, secondary >= 5:1, muted &
  links >= 4.5:1).

### Fixed
- **Config page precedence notice & dark-theme readability** (`front/config.php`,
  `src/EntityTab.php`, `src/PreferenceTab.php`, `public/aurora-design.css`): replaced the
  dense flex-broken precedence alert with a clear numbered `.aurora-precedence-list` wrapped
  properly inside Tabler `.alert` containers, and fixed unreadable white-on-white
  `.bg-body-tertiary` / `.bg-body-secondary` / `.bg-light` boxes on dark themes (including
  the website color auto-detector in `front/config.php` and `EntityTab.php`).
- **Full suspend/resume theme lifecycle on deactivate, reactivate, uninstall, and reinstall**
  (`hook.php`, `setup.php`, `ajax/preference.php`, `Settings.php`, `ThemeInstaller.php`):
  - **Deactivate & Uninstall**: saves each affected user's current Aurora palette (`a_<uid>`)
    and global Aurora palette (`last_aurora_global_palette`), removes all `aurora-*.scss`/`.css`
    files from `GLPI_THEMES_DIR`, evicts compiled Aurora entries from `$GLPI_CACHE`, restores
    every affected `glpi_users.palette` row (plus global `core/palette` and active
    `$_SESSION['glpipalette']`) back to the user's last native GLPI theme, and preserves plugin
    preferences in `glpi_configs`.
  - **Reactivate & Reinstall**: reinstalls Aurora `.scss` files, refreshes each user's native
    theme backup if they changed native theme while Aurora was disabled/uninstalled, and
    automatically restores each user's saved Aurora palette along with all plugin preferences.
  - Supports both GLPI's `plugin_aurorathemes_{activate,deactivate}()` lifecycle hooks and a
    `PRE_ITEM_UPDATE(Plugin)` fallback for full GLPI 11 & 12 compatibility.
- **Quick-switcher placement in GLPI's user dropdown menu** (`public/aurora-switcher.js`,
  `public/aurora-switcher.css`): moved the Aurora Themes trigger out of the narrow topbar
  `.btn-group` (where it clipped beside the user avatar) directly into GLPI's user menu
  dropdown (`[data-testid="user-menu-dropdown"]` / `.user-menu .dropdown-menu`) right below
  the language selector, opening its panel cleanly to the left (and inline on mobile) like
  GLPI's native profile switcher.
- **Horizontal topbar & multi-column GLPI dropdown menu sorting** (`public/aurora-list-sort.js`):
  now sorts GLPI 11 & 12's main navigation (`ul.navbar-nav[id^="menu_"]`) in both horizontal
  and vertical layouts, distributes submenu links cleanly across `.dropdown-menu-columns >
  .dropdown-menu-column` preserving GLPI's column capacities and 100% reversibility on
  *GLPI Default*, reads `.menu-label` / `.text-wrap` accurately without grabbing nested
  submenu links, avoids revealing closed Bootstrap dropdowns (`display: none`), and tracks
  clicks on both submenu items and their parent top-level menu in `most_used` /
  `recently_used` modes.
- **MySQL 1406 (`Data too long for column 'palette'`) on `/front/preference.php`**:
  `glpi_users.palette` is `CHAR(20)` in GLPI 11 and 12. Renamed the two 23-character
  palette IDs `aurora-catppuccin-mocha` and `aurora-catppuccin-latte` to `aurora-mocha`
  (12 chars) and `aurora-latte` (12 chars), while keeping their human-readable GLPI
  `theme-name` labels (*Catppuccin Mocha* / *Catppuccin Latte*), automatically cleaning
  up legacy `.scss` files during `ThemeInstaller::install()`, and migrating stored legacy
  IDs transparently.
- **Grey-on-grey text and toolbar icons in dark palettes (Dracula, Nord, Tokyo Night,
  Catppuccin Mocha)**: aligned `--tblr-secondary`, `--tblr-muted`, `--tblr-dark`,
  `--tblr-light`, inverted `--tblr-gray-50..900`, and GLPI 11/12 `--glpi-tabs-*` /
  `--glpi-timeline-*` tokens with GLPI's `_palette_dark.scss` architecture (fixing 1.35:1
  contrast on Dracula and 1.36:1 on Nord search headers and toolbar buttons).
- **Joined corners & component polish**: preserved flush corners on `.tab-content`,
  `.timeline-content` speech bubbles, `.btn-group` split buttons, and `.input-group` +
  Select2, plus fixed Select2 remove buttons, dark accordion chevrons, `.btn-close`,
  `.fileupload` dropzone, Flatpickr, TinyMCE, and pagination.

## [1.2.0] - 2026-12-09

### Added
- **Curated color schemes for GLPI 11 & 12**: Catppuccin Mocha, Catppuccin Latte,
  Tokyo Night, Nord, and Dracula, shipped as native `.scss` palettes (installed into
  `GLPI_THEMES_DIR` with `/* theme-name: ... */` metadata and `$is-dark: true` detection)
  plus a compiled runtime CSS fallback (`public/aurora-palettes.css`).
- **Smooth micro-interactions** (`public/aurora-animations.css`): GPU-composited card,
  button, navigation, modal, dropdown, table, and focus transitions respecting
  `prefers-reduced-motion: reduce` and an individual per-user toggle.
- **Topbar quick-switcher** (`public/aurora-switcher.js` + `ajax/preference.php`):
  CSP-safe vanilla JS popover for instant palette switching and one-click reset back to
  the active profile or entity default.
- **Company Brand palette & per-profile rules** (`front/config.php`): configurable
  `aurora-company` palette (dark/light base, primary, secondary/link, sidebar background
  and text) and per-GLPI-profile defaults and color overrides, always overridden by user
  personal preferences.
- **Multi-entity branding & dedicated GLPI tabs**: `EntityTab` (*Administration > Entities >
  Aurora Themes*, with automatic parent-entity inheritance) and `ProfileTab`
  (*Administration > Profiles > Aurora Themes*).
- **Automatic website brand color extraction** (`WebsiteColorExtractor` +
  `ajax/extract_colors.php`): SSRF-safe extraction of brand colors and light/dark mode
  from any public company or entity website URL, with clickable swatch fine-tuning.
- **Standalone browser preview** (`preview.html`) and standalone PHP unit/security test
  suite (`scripts/test-all.sh`, 214 assertions) plus SHA-pinned GitHub Actions CI.

### Fixed
- **GLPI 12 compatibility**: removed deprecated `Glpi\Plugin\Hooks::CSRF_COMPLIANT`
  constant (which threw during `plugin_init_aurorathemes()` on GLPI 12 and skipped
  `hook.php`) and guarded `Plugin::getWebDir()` (removed in GLPI 12) via
  `Settings::pluginWebDir()`.
