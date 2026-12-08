# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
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
- **Grey-on-grey text and toolbar icons in dark palettes (Dracula, Nord, Tokyo Night,
  Catppuccin Mocha)**: aligned `--tblr-secondary`, `--tblr-muted`, `--tblr-dark`,
  `--tblr-light`, inverted `--tblr-gray-50..900`, and GLPI 11/12 `--glpi-tabs-*` /
  `--glpi-timeline-*` tokens with GLPI's `_palette_dark.scss` architecture (fixing 1.35:1
  contrast on Dracula and 1.36:1 on Nord search headers and toolbar buttons).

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
