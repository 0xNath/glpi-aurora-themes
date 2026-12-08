# Security policy

`glpi-aurora-themes` runs inside GLPI's PHP runtime and exposes authenticated endpoints
for user palette preferences and admin website color extraction. Please report security
issues privately.

## Reporting a vulnerability

Use GitHub's private reporting: **Security > Report a vulnerability** on this repository
(<https://github.com/0xNath/glpi-aurora-themes/security/advisories/new>). Do not open a
public issue, and do not test on a GLPI instance you do not own.

Please include: the plugin version, GLPI's version, what an attacker needs (account,
profile, rights), and reproduction steps or a proof of concept. Fixes are released as soon
as they are ready, with an advisory crediting you (unless you prefer not to be named).

## Supported versions

Security fixes go to the latest release only.

## Scope

In scope: the GLPI plugin (`plugin/`), including `WebsiteColorExtractor` SSRF checks,
AJAX endpoints, form handlers, SCSS generation, and browser scripts.

Out of scope:

- GLPI's own vulnerabilities.
- Administrators intentionally configuring unreadable color combinations for their own
  company brand palette.
