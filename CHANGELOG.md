# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- **Aesthetic client-side list sorting** (`public/aurora-list-sort.js`, topbar quick-switcher,
  and **Setup > Plugins > Aurora Themes**): purely visual ordering for GLPI navigation menus,
  submenus, non-GridStack card grids (via pure CSS `order` with zero DOM mutations), and
  flat non-form list tables (reversible via saved original indices). Supports **GLPI Default**,
  **Alphabetical (A -> Z)** (natural numeric & accent-aware collation), **Reverse (Z -> A)**,
  **Most used first**, and **Recently used first** using privacy-friendly local click counts
  in `localStorage` (capped at 250 entries, with one-click history reset).
- **JavaScript unit test suite** (`plugin/tests/list-sort.test.mjs`), executed by
  `./scripts/test-all.sh` and CI.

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
