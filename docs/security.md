# Security model

Aurora Themes runs entirely inside GLPI's PHP runtime and browser session. It introduces
no external daemon, no custom authentication mechanism, and no custom database tables.

## Trust boundaries

1. **GLPI is the sole authority** on authentication, sessions, profiles, entities, and
   access rights:
   - `front/config.php` requires `Session::checkRight('config', UPDATE)`.
   - `front/entity.form.php` enforces `POST`, requires `Session::checkRight('entity', UPDATE)`,
     and verifies `Session::haveAccessToEntity($entityId)`.
   - `front/profile.form.php` enforces `POST`, requires `Session::checkRight('profile', UPDATE)`,
     and verifies `$profile->can($profileId, UPDATE)`.
   - `front/preference.form.php` enforces `POST`, requires `Session::checkLoginUser()`,
     and requires item-level `$user->can($targetUserId, UPDATE)` when editing another user.
   - `EntityTab`, `ProfileTab`, and `PreferenceTab` enforce `READ` rights (and entity access
     for entities) in both `getTabNameForItem()` and `displayTabContentForItem()`.
   - `ajax/preference.php` requires `Session::checkLoginUser()`, enforces `POST`, caps request
     bodies at 4 KiB, emits `X-Content-Type-Options: nosniff`, validates the palette strictly
     against `PaletteRegistry::isValid()`, updates `glpi_users.palette` before mutating
     active custom-theme flags/session state, and modifies only the logged-in user's row.
   - `ajax/extract_colors.php` requires `Session::checkLoginUser()`, enforces `POST`, caps
     request bodies at 4 KiB, emits `X-Content-Type-Options: nosniff`, requires either
     `config` UPDATE or `entity` UPDATE right, and hides raw `curl_error()` details.
   - `ajax/theme_css.php` emits `X-Content-Type-Options: nosniff`, verifies `?v=` via
     `hash_equals()` after rendering succeeds, and sets `Cache-Control: private, max-age=3600`
     with `Vary: Cookie` only on a verified match (`no-store` otherwise and on errors).
   - All mutating forms and AJAX POST endpoints rely on GLPI 11/12's built-in CSRF /
     `Sec-Fetch-Site` protection.

2. **SSRF defense in depth (`WebsiteColorExtractor`)**:
   Fetching an admin-supplied company website URL crosses an outbound network trust
   boundary. Every outbound request (initial URL, redirects, manifest, and linked
   stylesheets) passes through `WebsiteColorExtractor::validateTargetUrl()`:
   - **Scheme allowlist**: `http` and `https` only (`file://`, `ftp://`, `gopher://`,
     `phar://`, `data://`, etc. are rejected).
   - **Port allowlist**: `80` and `443` only.
   - **No embedded credentials, backslashes, or malformed hosts**: URLs containing `user:pass@`,
     backslashes (`\`), leading/trailing dots, single-label internal hostnames, or
     non-canonical IPv4 encodings (decimal/hex/octal/shorthand) are rejected in both direct
     and proxy modes.
   - **Local hostname denylist**: `localhost`, `*.localhost`, `*.local`, `*.internal`, and
     `*.lan` are rejected before DNS resolution.
   - **Public-IP-only DNS verification**: all resolved IPv4 (`A`) and IPv6 (`AAAA`) records
     must pass `WebsiteColorExtractor::isPublicIp()`, which enforces `FILTER_FLAG_GLOBAL_RANGE`
     and binary IPv6 prefix checks blocking loopback (`127.0.0.0/8`, `::1`), RFC 1918 private
     ranges (`10/8`, `172.16/12`, `192.168/16`), link-local / cloud metadata (`169.254.0.0/16`,
     `fe80::/10`), CGNAT (`100.64.0.0/10`), IPv6 ULA (`fc00::/7`), NAT64 (`64:ff9b::/96`,
     `64:ff9b:1::/48`), 6to4 (`2002::/16`), Teredo (`2001::/32`), multicast (`ff00::/8`),
     site-local (`fec0::/10`), discard (`100::/64`), SIIT (`::ffff:0:0:0/96`), and
     IPv4-mapped non-public addresses (`::ffff:127.0.0.1`). If any resolved IP is non-public,
     the entire request is blocked.
   - **Redirect re-validation & IP pinning**: redirects are followed manually (max 3 hops)
     with full URL + DNS re-validation at each hop. When cURL is available on direct
     connections for DNS hostnames, the validated IP is pinned with `CURLOPT_RESOLVE` to
     prevent DNS rebinding between check and connect. When GLPI's HTTP proxy is configured
     (`$CFG_GLPI['proxy_name']`, `proxy_port`, `proxy_user`, `proxy_passwd` via
     `GLPIKey::decrypt()`, and `proxy_exclusions`), traffic routes through that
     admin-configured proxy while still enforcing all scheme, port, credential, hostname,
     IP-literal, and locally resolved public-IP SSRF checks (only tolerating empty local DNS
     on isolated hosts so the proxy can resolve external domains).
   - **Resource & ReDoS caps**: connect timeout 4 s, total timeout 8 s, extraction budget
     12 s, max 512 KiB HTML, max 256 KiB per stylesheet (max 2 stylesheets, max 4 fetch
     attempts), max 64 KiB same-origin manifest, and a single linear-time CSS rule pass.

3. **CSS & DOM injection prevention**:
   - Every stored and rendered color is strictly validated against `/^#[0-9a-fA-F]{6}$/`.
   - Generated SCSS strips all `*`, `/`, and ASCII control characters from `/* theme-name: ... */`
     headers to prevent SCSS comment breakout.
   - Client-side scripts (`aurora-switcher.js`, `aurora-list-sort.js`, `aurora-config.js`) are
     CSP-safe vanilla JavaScript: zero `eval`, zero inline event handlers, zero `innerHTML`
     with dynamic data, and strict regex allowlisting on both CSS property names and values
     before calling `style.setProperty()`.

4. **Fail-open design**:
   - `plugin_init_aurorathemes()` wraps dynamic metadata and registration in `try/catch` so
     transient issues never cause GLPI to deactivate the plugin.
   - `ThemeInstaller` writes `.scss` files atomically (temp file + rename) and never
     touches or deletes custom themes not owned by Aurora Themes. If `GLPI_THEMES_DIR` is
     read-only, the compiled runtime stylesheet (`public/aurora-palettes.css`) keeps all
     palettes functional.
