# glpi-aurora-themes: notes for Claude Code

Curated color schemes, company & multi-entity branding, per-profile theme rules,
SSRF-safe website brand color extraction, and smooth GPU-accelerated micro-interactions
for GLPI 11 and 12 (`plugin/`, PHP 8.2+, key `aurorathemes`, namespace
`GlpiPlugin\Aurorathemes`). `README.md` presents the features; `docs/security.md`
documents the trust model and SSRF invariants; `CONTRIBUTING.md` covers testing.

## Working rules (the maintainer's)

- Answer the maintainer in French; code, comments, docs, and commit messages in English.
- Nothing may break an installation an administrator made by hand. Never write system
  configuration (vhosts, systemd units, `/etc`).
- No `sudo` here.
- Do not commit the project to anything on the maintainer's behalf (response times,
  support, guarantees) in docs or policies.
- Dependencies and CI actions: exact versions at least two weeks old; actions pinned to
  a full commit SHA with the version in a comment (Dependabot updates them with a 14-day
  cooldown).

## Security invariants (non-negotiable)

- **GLPI is the sole authority** on identity, entities, profiles, and rights.
- **User preference always wins**: explicit user choices (`glpi_users.palette`) always
  override profile, entity, and global defaults, and never receive profile/entity color
  bleed.
- **SSRF defense in depth** (`WebsiteColorExtractor`): `http`/`https` schemes only, ports
  `80`/`443` only, no embedded URL credentials, reject local/internal hostnames, resolve
  DNS and require every resolved IPv4/IPv6 to be globally routable (blocking RFC 1918,
  loopback, link-local / cloud metadata `169.254.169.254`, CGNAT `100.64.0.0/10`, ULA
  `fc00::/7`, IPv4-mapped loopback), re-validate every redirect hop (max 3), pin the
  validated IP via `CURLOPT_RESOLVE`, and enforce strict timeouts and byte caps.
- **No CSS or HTML injection**: every color value is strictly validated against
  `/^#[0-9a-fA-F]{6}$/`; all browser DOM updates use safe DOM APIs (`createElement`,
  `textContent`) with zero `innerHTML` and zero `eval` (CSP-safe).
- **Fail-open everywhere**: GLPI must never crash, block, or disable the plugin if
  `GLPI_THEMES_DIR` is read-only, an AJAX save fails, or a website is unreachable.

## Autonomy

The maintainer wants coding agents to work on this project on their own within these
bounds; report what was done (pull request links, what was verified).

**On its own**
- Work on a branch (`claude/<topic>`), commit, push, open a pull request, and enable
  auto-merge (`gh pr merge --auto --squash`): `master` merges only when required CI
  checks pass. Never push to `master` directly once published.
- Push through `gh` without touching git's configuration:
  `git -c credential.helper= -c credential.helper='!gh auth git-credential' push -u origin <branch>`.
- Tags and releases: once a release pull request is merged into `master` and `master` CI
  is green, create and push `v<version>` with
  `git -c credential.helper= -c credential.helper='!gh auth git-credential' push origin v<version>`.
- Dependabot pull requests: check what changes (release notes for majors, the two-week
  rule), merge when green, close with an explanation otherwise.

**On its own, but say so in the pull request and the CHANGELOG**
- Changes of defaults, configuration admins must edit, or upgrade behaviour: list the
  decision and its alternatives in the pull request description.

**Never without the maintainer**
- Secrets, repository settings and branch protection, deleting unmerged branches,
  rewriting published history, force pushes.
- Anything said publicly in the project's name beyond issue and pull request comments
  (announcements, the GLPI catalog, forums).
- Deploying to the maintainer's server (`sudo`).
- Spending beyond the CI.

## Verify, do not assume

Every change is checked by running it; report the actual output.

```bash
./scripts/test-all.sh          # PHP lint across all plugin files, PHP unit/security tests, JS syntax checks
```

- A bug fix comes with a test that fails without it: show it failing on the old code.

## Known pitfalls (GLPI 11 & 12)

- GLPI deactivates a plugin whose `plugin_init_*` throws, and `Plugin::load()` skips
  `includeHook()` when `plugin_init_*` throws (causing a misleading *"has no install
  function!"* error). Nothing in `setup.php` may throw before its `try/catch`.
- `Glpi\Plugin\Hooks::CSRF_COMPLIANT` and `Plugin::getWebDir()` were removed in GLPI 12:
  never use `Hooks::CSRF_COMPLIANT`, and always resolve plugin URLs via
  `Settings::pluginWebDir()`.
- Do not redeclare `$rightname` on `CommonGLPI` tab classes (`EntityTab`, `ProfileTab`):
  GLPI 12 types it as `string` while GLPI 11 leaves it untyped.
- GLPI 11/12 loads entity and profile tabs via AJAX: interactive tab handlers in
  `public/aurora-config.js` must use event delegation on `document`.
- GLPI 11/12 `ThemeManager` parses `/* theme-name: ... */` and `$is-dark: true;` from
  `.scss` files in `GLPI_THEMES_DIR`.
- `glpi_users.palette` is `CHAR(20)` in both GLPI 11 and GLPI 12: every palette ID
  (filename without `.scss`) MUST be 20 characters or fewer, enforced by unit tests.
