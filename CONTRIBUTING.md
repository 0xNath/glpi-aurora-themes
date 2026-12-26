# Contributing

## Layout

- `plugin/`: GLPI plugin `aurorathemes` (PHP 8.2+):
  - `setup.php`, `hook.php`: plugin lifecycle, asset hooks, and tab registration.
  - `src/`: `PaletteRegistry`, `Settings`, `ThemeResolver`, `ThemeInstaller`, `ConfigForm`,
    `EntityTab`, `ProfileTab`, `PreferenceTab`, `WebsiteColorExtractor`.
  - `palettes/`: native GLPI 11/12 `.scss` palettes installed into `GLPI_THEMES_DIR`.
  - `public/`: runtime CSS (`aurora-palettes.css`, `aurora-design.css`,
    `aurora-animations.css`, `aurora-switcher.css`) and CSP-safe vanilla JS
    (`aurora-switcher.js`, `aurora-list-sort.js`, `aurora-config.js`).
  - `front/`: admin configuration page (`config.php`) and Entity/Profile/Preference tab
    form handlers (`entity.form.php`, `profile.form.php`, `preference.form.php`).
  - `ajax/`: authenticated endpoints (`preference.php`, `extract_colors.php`, `theme_css.php`).
  - `tests/`: standalone PHP unit/security suite (`run.php`) and Node.js unit tests
    (`list-sort.test.mjs`, `switcher.test.mjs`).
- `scripts/test-all.sh`: runs PHP lint across all plugin files, the PHP test suite,
  Node JS syntax checks, and the Node unit tests.
- `preview.html`: standalone browser preview for palettes, micro-interactions, and
  simulated profile/entity contexts.
- `docs/`: security model and technical documentation.

## Testing

Requirements: `php` ≥ 8.2 and `node` ≥ 22 (for JS syntax validation).

```bash
./scripts/test-all.sh
```

## Proposing a change

- Work on a dedicated branch and open a pull request against `master`.
- Keep changes compatible with both **GLPI 11** and **GLPI 12** (see `CLAUDE.md` for known
  GLPI 11/12 pitfalls).
- Every bug fix must come with a regression test that fails without the fix.
- Update `CHANGELOG.md` for user-visible changes, and add a **Configuration** note if
  administrators must adjust anything on upgrade.
- Keep code, comments, documentation, and commit messages in English.
