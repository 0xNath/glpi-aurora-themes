# glpi-aurora-themes: notes for coding agents

Curated color schemes, company & multi-entity branding, per-profile theme rules,
SSRF-safe website brand color extraction, and smooth micro-interactions for GLPI 11 and
12 (`plugin/`, PHP 8.2+, key `aurorathemes`, namespace `GlpiPlugin\Aurorathemes`).

**`CLAUDE.md` is the project's rulebook.** Every rule in it applies to any coding agent
working here (where it says "Claude", read "the agent"). Read it in full before changing
anything. If `HANDOVER.md` exists, read it next.

## The essentials (details in CLAUDE.md)

- Answer the maintainer in **French**; code, comments, docs, and commit messages in
  **English**.
- Never push directly to `master` once published: work on a branch, open a pull request,
  and enable auto-merge (`gh pr merge --auto --squash`).
  Push with `git -c credential.helper= -c credential.helper='!gh auth git-credential' push -u origin <branch>`
  (do not modify git's configuration).
- Tags and releases: allowed once the release pull request is merged into `master` and
  `master` CI is green — create and push `v<version>` with
  `git -c credential.helper= -c credential.helper='!gh auth git-credential' push origin v<version>`.
- Never without the maintainer: secrets, repository settings, deleting unmerged branches,
  rewriting published history, force pushes, deploying to their server (`sudo`), spending
  money, or speaking publicly for the project.
- **Security invariants (non-negotiable)**:
  - GLPI is the sole authority on identity, entities, profiles, and access rights.
  - User preference (`glpi_users.palette`) always wins over profile/entity/global rules.
  - Strict SSRF defense in `WebsiteColorExtractor` (HTTP/HTTPS, ports 80/443, public IPs
    only on every redirect hop, IP pinning, timeouts, byte caps).
  - Strict `#rrggbb` color validation and CSP-safe DOM manipulation (no `innerHTML`/`eval`).
  - Fail-open everywhere: never break GLPI on read-only `_themes/` or network errors.
- A bug fix comes with a test that fails without it: show it failing on the old code.
- Verify by running `./scripts/test-all.sh` and report the actual output.
- Dependencies and CI actions: exact versions at least two weeks old, pinned to full
  commit SHAs with the version in a comment.
- Never write system configuration (vhosts, units, `/etc`). No `sudo` on this machine.

## This machine

- Shared maintainer desktop (31 GiB RAM): **one heavy job at a time** (never run two
  heavy jobs together). Tear down disposable environments when finished.
- `composer` is not installed locally; do not download unpinned tool binaries locally.
- Podman, not Docker; rootless: no port below 1024, unix socket paths under 108 bytes.
