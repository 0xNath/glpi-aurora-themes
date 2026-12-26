# glpi-aurora-themes

[![CI](https://github.com/0xNath/glpi-aurora-themes/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/0xNath/glpi-aurora-themes/actions/workflows/ci.yml)
![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11%20%7C%2012-2f6feb)
[![License: GPL-3.0-or-later](https://img.shields.io/badge/License-GPL--3.0--or--later-blue)](LICENSE)
[![PHP >= 8.2](https://img.shields.io/badge/PHP-%E2%89%A58.2-777bb4)](plugin/)

Curated color schemes, company and multi-entity branding, per-profile theme rules,
automatic website brand color extraction, and smooth micro-interactions for GLPI 11 and 12.

> [!NOTE]
> **Project status**: This project was developed with AI assistance and is in active
> development.
>
> Thanks to its **fail-open architecture** ([docs/security.md](docs/security.md)), GLPI
> continues to work unchanged if `files/_themes/` is read-only, if an AJAX preference
> save fails, or if the plugin is deactivated. All configuration is stored in GLPI's
> built-in `glpi_configs` table (zero custom schema migrations), and every user can
> override any admin-assigned profile or entity theme from their personal preferences.

- **Five curated palettes + dynamic Company Brand**: **Catppuccin Mocha**, **Catppuccin Latte**,
  **Tokyo Night**, **Nord**, **Dracula**, and a customizable **Company / Entity Brand**
  palette (`aurora-company`, dark or light base), registered natively into `GLPI_THEMES_DIR`
  (`files/_themes/`) with 4-color preview swatches and automatic dark-mode detection.
- **Auto-detect colors from a company website**: enter any public company or subsidiary
  website URL in **Setup > Plugins > Aurora Themes** or **Administration > Entities > Aurora Themes**
  to extract brand colors (`theme-color`, `og:site_name`, web manifest, brand CSS variables,
  and linked stylesheets) with WCAG contrast computation, clickable swatch fine-tuning, and
  strict SSRF protection.
- **Per-profile & multi-entity branding**: assign default palettes, company color tinting,
  or custom colors per GLPI profile (*Self-Service*, *Technician*, *Super-Admin*…) and per
  GLPI entity with automatic parent-entity inheritance, directly in **Administration > Profiles**
  and **Administration > Entities** or from the central plugin config page.
- **User preference always wins**: a user's personal choice (*My Settings > Personalization*
  or the GLPI user-menu quick-switcher, automatically hidden inside GLPI modals and popups)
  always overrides profile, entity, and global defaults, with one-click reset back to the
  active profile or entity default.
- **Per-user custom theme builder**: users can craft a personal palette (`aurora-custom`)
  under **My Settings > Aurora Themes** (or **Administration > Users > Aurora Themes**) on
  top of any Aurora base theme, customizing primary, secondary/link, and sidebar colors
  with a live preview and one-click **Load base colors** helper.
- **Smooth micro-interactions**: GPU-composited transitions scoped to Aurora themes for
  cards, buttons, navigation icons, modals, dropdowns, tables, and form focus rings,
  respecting `prefers-reduced-motion: reduce` and an individual per-user toggle (without
  freezing GLPI loading spinners).
- **Aesthetic client-side menu sorting (opt-in)**: disabled by default in both global
  (**Setup > Plugins > Aurora Themes**) and user preferences (**My Settings > Aurora
  Themes**). Once enabled globally and opted into by a user, visually reorders GLPI
  navigation menus only (horizontal & vertical bars and multi-column submenus — never
  data tables like Tickets/Assets, dashboards, cards, forms, or user menus) by
  **Alphabetical (A -> Z)**, **Reverse (Z -> A)**, **Most used first**, or **Recently
  used first** (click counts stored strictly locally in `localStorage`), 100 % reversible
  back to **GLPI Default**.

## Included palettes

| Palette ID | Name | Mode | Accent colors |
| --- | --- | --- | --- |
| `aurora-company` | Company / Entity Brand | Dark or Light | Configured in plugin settings or auto-detected from website |
| `aurora-mocha` | Catppuccin Mocha | Dark | Mauve `#cba6f7` & Blue `#89b4fa` |
| `aurora-latte` | Catppuccin Latte | Light | Mauve `#7c3aed` & Blue `#1d4ed8` |
| `aurora-tokyo-night` | Tokyo Night | Dark | Electric Blue `#7aa2f7` & Violet `#bb9af7` |
| `aurora-nord` | Nord | Dark | Frost Cyan `#88c0d0` & Ice `#81a1c1` |
| `aurora-dracula` | Dracula | Dark | Purple `#bd93f9` & Pink `#ff79c6` |

## How it works

Theme resolution follows a strict, deterministic precedence chain with clear trust
boundaries:

- **GLPI (PHP plugin)** is the sole authority for sessions, profiles, entities, and rights.
- **Zero custom tables**: global brand colors, per-profile rules, and per-entity rules live
  in `glpi_configs` (`context = 'plugin:aurorathemes'`); personal user choices live in
  GLPI's own `glpi_users.palette`.
- **Dual delivery**: native `.scss` files in `GLPI_THEMES_DIR` power GLPI's built-in
  Personalization UI, while `plugin/public/aurora-palettes.css` enables instant zero-reload
  switching and keeps every theme working even on read-only filesystems.
- **SSRF-safe website extraction**: `WebsiteColorExtractor` restricts requests to public
  HTTP/HTTPS endpoints on ports 80/443, validates DNS on every redirect hop, pins the
  validated IP, and caps timeouts and response sizes (see [docs/security.md](docs/security.md)).

```mermaid
flowchart LR
    subgraph Precedence["Theme resolution (highest priority first)"]
        U["1. User preference\nglpi_users.palette"] --> P["2. Active GLPI Profile\nProfileTab / config.php"]
        P --> E["3. Active GLPI Entity\nEntityTab + ancestor inheritance"]
        E --> G["4. Global default\nplugin:aurorathemes"]
        G --> D["5. GLPI built-in default"]
    end

    subgraph Admin["Admin tools (config / entity UPDATE right)"]
        W["Website URL"] --> EX["WebsiteColorExtractor\nSSRF checks + HTML/CSS parser"]
        EX --> CFG["glpi_configs\nplugin:aurorathemes"]
        CFG --> SCSS["ThemeInstaller\nfiles/_themes/*.scss"]
    end

    subgraph Browser["Browser (CSP-safe vanilla JS)"]
        SW["aurora-switcher.js\nInstant switch + animations toggle"]
        SW -- "POST ajax/preference.php\n(CSRF + allowlist)" --> U
    end

    CFG --> Precedence
    Precedence -- "meta aurora-themes-resolved" --> SW
```

## Install

You need GLPI 11 or 12 and PHP ≥ 8.2. The project never writes system configuration
(web server vhosts, systemd units, or `/etc`).

1. Extract the release tarball (`aurorathemes-<version>.tar.gz`) or copy `plugin/` into
   your GLPI `plugins/` or `marketplace/` directory (for example
   `/var/lib/GLPI/marketplace/aurorathemes`):
   ```bash
   tar -xzf aurorathemes-<version>.tar.gz -C /path/to/glpi/marketplace/
   # or from a checkout:
   cp -r plugin /path/to/glpi/plugins/aurorathemes
   ```
   *(Ensure the web server user can read the plugin directory and write to GLPI's
   `files/_themes/` directory for native SCSS registration.)*

2. Install and activate the plugin via GLPI CLI or **Setup > Plugins**:
   ```bash
   php /path/to/glpi/bin/console plugin:install aurorathemes
   php /path/to/glpi/bin/console plugin:activate aurorathemes
   php /path/to/glpi/bin/console cache:clear
   ```

3. Configure branding and defaults:
   - Global company brand, website auto-detector, and all profile rules:
     **Setup > Plugins > Aurora Themes**
   - Per-profile tab: **Administration > Profiles > \<Profile\> > Aurora Themes**
   - Per-entity tab (multi-entity + website auto-detector):
     **Administration > Entities > \<Entity\> > Aurora Themes**

To try the palettes, micro-interactions, and simulated entity/profile presets locally
without a GLPI instance, open [preview.html](preview.html) in a browser.

## Documentation

- [Security model](docs/security.md): trust boundaries, SSRF defense in depth, strict CSS token validation, and fail-open behavior
- [Security policy](SECURITY.md): private vulnerability reporting, supported versions, and scope
- [Changes](CHANGELOG.md): release history and upgrade notes
- [Contributing](CONTRIBUTING.md): repository layout, local test suite (`./scripts/test-all.sh`), and pull request expectations
- [AI agent guidelines](AGENTS.md) & [CLAUDE.md](CLAUDE.md): project rules, verification workflow, autonomy bounds, and GLPI 11/12 pitfalls for coding agents
