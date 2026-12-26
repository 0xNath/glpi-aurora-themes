<?php

/**
 * Aurora Themes for GLPI 11 & 12 — SSRF-safe website brand color & theme extractor.
 *
 * Fetches a public company website URL, parses HTML metadata, CSS custom properties,
 * stylesheets, and optional web app manifest, then computes a harmonious GLPI brand
 * palette (`primary`, `secondary`, `sidebar_bg`, `sidebar_fg`, `base_mode`, `brand_name`).
 *
 * Security invariants:
 * - Only `http` and `https` schemes on standard ports (80 / 443).
 * - Rejects embedded URL credentials and local/internal hostnames.
 * - Resolves DNS and rejects ANY non-public IPv4/IPv6 (blocks RFC1918, loopback,
 *   link-local / cloud metadata 169.254.169.254, CGNAT 100.64.0.0/10, ULA fc00::/7).
 * - Honors GLPI's configured HTTP proxy (`$CFG_GLPI['proxy_name']`, `proxy_port`,
 *   `proxy_user`, `proxy_passwd` decrypted via `GLPIKey`, and `proxy_exclusions`)
 *   while preserving all SSRF target checks.
 * - Manually follows up to 3 redirects, re-validating every hop against SSRF.
 * - Pins the validated IP via CURLOPT_RESOLVE on direct connections when cURL is available.
 * - Enforces strict timeouts and byte caps (never exhausts PHP-FPM memory).
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

final class WebsiteColorExtractor
{
    public const MAX_HTML_BYTES = 524288;      // 512 KiB
    public const MAX_CSS_BYTES = 262144;       // 256 KiB
    public const MAX_MANIFEST_BYTES = 65536;   // 64 KiB
    public const MAX_REDIRECTS = 3;
    public const MAX_STYLESHEETS = 2;
    public const MAX_STYLESHEET_ATTEMPTS = 4;
    public const MAX_EXTRACTION_SECONDS = 12.0;
    public const CONNECT_TIMEOUT = 4;
    public const TOTAL_TIMEOUT = 8;

    /**
     * Resolve GLPI's configured HTTP proxy settings if enabled and not excluded.
     *
     * Honors `$CFG_GLPI['proxy_name']`, `proxy_port` (default 8080), `proxy_user`,
     * `proxy_passwd` (decrypted via GLPIKey when available), and `proxy_exclusions`.
     *
     * @param array<string, mixed>|null          $cfgGlpi   Optional config array override for tests.
     * @param callable(string): string|null      $decryptor Optional password decryptor override for tests.
     * @return array{scheme: 'http'|'https', host: string, port: int, user: string, pass: string}|null
     */
    public static function resolveProxyConfig(?array $cfgGlpi = null, ?callable $decryptor = null): ?array
    {
        if ($cfgGlpi === null) {
            global $CFG_GLPI;
            $cfg = is_array($CFG_GLPI ?? null) ? $CFG_GLPI : [];
        } else {
            $cfg = $cfgGlpi;
        }

        if (is_array($cfg['proxy_exclusions'] ?? null) && in_array(self::class, $cfg['proxy_exclusions'], true)) {
            return null;
        }

        $rawName = is_string($cfg['proxy_name'] ?? null) ? trim($cfg['proxy_name']) : '';
        if ($rawName === '' || preg_match('/[\x00-\x1F\x7F\s]/', $rawName) === 1) {
            return null;
        }

        $scheme = 'http';
        $host = '';
        $parsedPort = null;

        if (str_contains($rawName, '://')) {
            $parts = parse_url($rawName);
            if (!is_array($parts)) {
                return null;
            }
            $parsedScheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (!in_array($parsedScheme, ['http', 'https'], true)) {
                return null;
            }
            if (isset($parts['user']) || isset($parts['pass'])) {
                return null;
            }
            $host = trim((string) ($parts['host'] ?? ''), '[]');
            if ($host === '') {
                return null;
            }
            $scheme = $parsedScheme;
            $parsedPort = isset($parts['port']) ? (int) $parts['port'] : null;
        } elseif (preg_match('/^\[([^\]]+)\](?::(\d+))?$/', $rawName, $m) === 1) {
            $host = $m[1];
            $parsedPort = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
        } elseif (substr_count($rawName, ':') === 1 && preg_match('/^([^:]+):(\d+)$/', $rawName, $m) === 1) {
            $host = $m[1];
            $parsedPort = (int) $m[2];
        } else {
            $host = $rawName;
        }

        if (!str_contains($host, ':')) {
            $host = rtrim($host, '.');
        }
        if ($host === '' || preg_match('/[\x00-\x1F\x7F\s]/', $host) === 1) {
            return null;
        }

        $port = 8080;
        if (isset($cfg['proxy_port']) && is_numeric($cfg['proxy_port'])) {
            $candidatePort = (int) $cfg['proxy_port'];
            if ($candidatePort >= 1 && $candidatePort <= 65535) {
                $port = $candidatePort;
            }
        } elseif ($parsedPort !== null && $parsedPort >= 1 && $parsedPort <= 65535) {
            $port = $parsedPort;
        }

        $user = is_string($cfg['proxy_user'] ?? null) ? trim($cfg['proxy_user']) : '';
        if (preg_match('/[\x00-\x1F\x7F]/', $user) === 1) {
            return null;
        }

        $pass = '';
        if ($user !== '' && is_string($cfg['proxy_passwd'] ?? null) && $cfg['proxy_passwd'] !== '') {
            $rawPass = $cfg['proxy_passwd'];
            if ($decryptor !== null) {
                $decrypted = $decryptor($rawPass);
                $pass = is_string($decrypted) ? $decrypted : '';
            } elseif (class_exists(\GLPIKey::class)) {
                try {
                    $decrypted = (new \GLPIKey())->decrypt($rawPass);
                    $pass = is_string($decrypted) ? $decrypted : '';
                } catch (\Throwable $e) {
                    $pass = '';
                }
            } else {
                $pass = $rawPass;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $pass) === 1) {
                return null;
            }
        }

        return [
            'scheme' => $scheme,
            'host'   => $host,
            'port'   => $port,
            'user'   => $user,
            'pass'   => $pass,
        ];
    }

    /**
     * Validate a URL and verify all resolved IP addresses are globally routable public IPs.
     *
     * When `$viaProxy` is true, scheme/port/credentials/local-hostname/IP-literal and any locally
     * resolved IPs are still strictly verified, while an empty local DNS result is allowed so
     * GLPI's HTTP proxy can resolve external hostnames on isolated networks without direct DNS.
     *
     * @param callable(string): list<string>|null $dnsResolver Optional resolver override for unit tests.
     * @return array{ok: bool, url?: string, host?: string, port?: int, ip?: string, error?: string}
     */
    public static function validateTargetUrl(string $rawUrl, ?callable $dnsResolver = null, bool $viaProxy = false): array
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return ['ok' => false, 'error' => 'Please enter a website URL.'];
        }

        // Allow bare domains like "example.com" by prepending https://.
        if (!preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*://#', $url)) {
            $url = 'https://' . $url;
        }

        if (strlen($url) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $url) === 1 || str_contains($url, '\\')) {
            return ['ok' => false, 'error' => 'Invalid URL format.'];
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return ['ok' => false, 'error' => 'Invalid URL format.'];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'error' => 'Only http:// and https:// URLs are allowed.'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'error' => 'URLs with embedded credentials are not allowed.'];
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if ($rawHost === '' || str_contains($rawHost, ' ') || str_starts_with($rawHost, '.') || str_ends_with($rawHost, '.')) {
            return ['ok' => false, 'error' => 'Invalid hostname.'];
        }
        $host = strtolower($rawHost);

        // Reject localhost and common internal suffixes before DNS resolution.
        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.lan')
        ) {
            return ['ok' => false, 'error' => 'Private or local hostnames are not allowed.'];
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        if (!in_array($port, [80, 443], true)) {
            return ['ok' => false, 'error' => 'Only standard HTTP (80) and HTTPS (443) ports are allowed.'];
        }

        // Strip brackets from IPv6 literals if provided.
        $hostForIp = trim($host, '[]');
        if (filter_var($hostForIp, FILTER_VALIDATE_IP) !== false) {
            $ips = [$hostForIp];
        } else {
            // Require a canonical multi-label DNS hostname (blocks single-label internal
            // hosts and decimal/hex/octal/shorthand IPv4 encodings in proxy mode).
            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $host) !== 1) {
                return ['ok' => false, 'error' => 'Invalid hostname.'];
            }
            $ips = $dnsResolver !== null ? $dnsResolver($host) : self::resolveHostIps($host);
        }

        if ($ips === [] && !$viaProxy) {
            return ['ok' => false, 'error' => "Could not resolve hostname: {$host}."];
        }

        $selectedIp = null;
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return ['ok' => false, 'error' => 'Target resolves to a private or reserved IP address and is blocked.'];
            }
            if ($selectedIp === null) {
                $selectedIp = $ip;
            }
        }

        return [
            'ok'   => true,
            'url'  => $url,
            'host' => $host,
            'port' => $port,
            'ip'   => (string) ($selectedIp ?? ''),
        ];
    }

    /**
     * Check whether an IPv4 or IPv6 address is strictly public (globally routable).
     */
    public static function isPublicIp(string $ip): bool
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (defined('FILTER_FLAG_GLOBAL_RANGE')) {
            $flags |= FILTER_FLAG_GLOBAL_RANGE;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
            return false;
        }

        // Extra guard for RFC 6598 CGNAT (100.64.0.0/10), which older PHP builds may not flag as reserved.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long !== false) {
                $unsigned = (int) sprintf('%u', $long);
                // 100.64.0.0 (1681915904) .. 100.127.255.255 (1686110207)
                if ($unsigned >= 1681915904 && $unsigned <= 1686110207) {
                    return false;
                }
            }
            return true;
        }

        // IPv6 binary prefix checks: block NAT64, 6to4, Teredo, multicast, site-local,
        // discard, SIIT, IPv4-compatible, and IPv4-mapped non-public addresses.
        $bin = @inet_pton($ip);
        if (!is_string($bin) || strlen($bin) !== 16) {
            return false;
        }

        $b0 = ord($bin[0]);
        $b1 = ord($bin[1]);
        $zero8 = str_repeat("\x00", 8);
        $zero12 = str_repeat("\x00", 12);

        if (
            str_starts_with($bin, "\x00\x64\xff\x9b" . $zero8) // 64:ff9b::/96 (NAT64 well-known)
            || str_starts_with($bin, "\x00\x64\xff\x9b\x00\x01") // 64:ff9b:1::/48 (NAT64 local-use)
            || str_starts_with($bin, "\x20\x02") // 2002::/16 (6to4)
            || str_starts_with($bin, "\x20\x01\x00\x00") // 2001::/32 (Teredo)
            || $b0 === 0xff // ff00::/8 (multicast)
            || ($b0 === 0xfe && ($b1 & 0xc0) === 0xc0) // fec0::/10 (site-local)
            || str_starts_with($bin, "\x01\x00\x00\x00\x00\x00\x00\x00") // 100::/64 (discard)
            || str_starts_with($bin, $zero12) // ::/96 (IPv4-compatible / unspecified / loopback)
            || str_starts_with($bin, "\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff\x00\x00") // ::ffff:0:0:0/96 (SIIT)
        ) {
            return false;
        }

        // ::ffff:0:0/96 (IPv4-mapped IPv6): validate the embedded IPv4 address.
        if (str_starts_with($bin, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
            $mappedV4 = inet_ntop(substr($bin, 12, 4));
            return is_string($mappedV4) && self::isPublicIp($mappedV4);
        }

        return true;
    }

    /**
     * Fetch a website (and up to 2 linked stylesheets + manifest) and extract brand colors.
     *
     * @return array{
     *     ok: bool,
     *     url?: string,
     *     brand_name?: string,
     *     base_mode?: 'dark'|'light',
     *     primary?: string,
     *     secondary?: string,
     *     sidebar_bg?: string,
     *     sidebar_fg?: string,
     *     swatches?: list<string>,
     *     error?: string
     * }
     */
    public static function extractFromUrl(string $rawUrl): array
    {
        $startedAt = microtime(true);
        $page = self::fetchSafe($rawUrl, self::MAX_HTML_BYTES);
        if (!$page['ok']) {
            return ['ok' => false, 'error' => $page['error'] ?? 'Could not fetch website.'];
        }

        $finalUrl = (string) ($page['url'] ?? $rawUrl);
        $html = (string) ($page['body'] ?? '');
        $cssBlobs = [];
        $manifestColors = [];

        // Optionally fetch same-origin web manifest for theme_color / background_color.
        $manifestHref = self::extractManifestHref($html);
        if ($manifestHref !== null) {
            $manifestUrl = self::resolveRelativeUrl($finalUrl, $manifestHref);
            if ($manifestUrl !== null && self::isSameOrigin($finalUrl, $manifestUrl)) {
                $mf = self::fetchSafe($manifestUrl, self::MAX_MANIFEST_BYTES);
                if ($mf['ok'] && is_string($mf['body'] ?? null)) {
                    $decoded = json_decode($mf['body'], true);
                    if (is_array($decoded)) {
                        foreach (['theme_color', 'background_color'] as $k) {
                            if (is_string($decoded[$k] ?? null)) {
                                $hex = self::normalizeCssColor($decoded[$k]);
                                if ($hex !== null) {
                                    $manifestColors[$k] = $hex;
                                }
                            }
                        }
                    }
                }
            }
        }

        // Fetch up to MAX_STYLESHEETS linked stylesheets (with bounded attempts and wall-clock budget).
        $sheetHrefs = self::extractStylesheetHrefs($html);
        $fetchedSheets = 0;
        $sheetAttempts = 0;
        foreach ($sheetHrefs as $href) {
            if (
                $fetchedSheets >= self::MAX_STYLESHEETS
                || $sheetAttempts >= self::MAX_STYLESHEET_ATTEMPTS
                || (microtime(true) - $startedAt) >= self::MAX_EXTRACTION_SECONDS
            ) {
                break;
            }
            $sheetUrl = self::resolveRelativeUrl($finalUrl, $href);
            if ($sheetUrl === null) {
                continue;
            }
            $sheetAttempts++;
            $res = self::fetchSafe($sheetUrl, self::MAX_CSS_BYTES);
            if ($res['ok'] && is_string($res['body'] ?? null) && $res['body'] !== '') {
                $cssBlobs[] = $res['body'];
                $fetchedSheets++;
            }
        }

        $extracted = self::analyzeDocument($html, $cssBlobs, $manifestColors, $finalUrl);
        if (!$extracted['ok']) {
            return $extracted;
        }

        $extracted['url'] = $finalUrl;
        return $extracted;
    }

    /**
     * Pure deterministic analysis of HTML, CSS strings, and optional manifest colors.
     * Separated from network I/O for thorough offline unit testing.
     *
     * @param list<string>          $cssBlobs
     * @param array<string, string> $manifestColors
     * @return array{
     *     ok: bool,
     *     brand_name?: string,
     *     base_mode?: 'dark'|'light',
     *     primary?: string,
     *     secondary?: string,
     *     sidebar_bg?: string,
     *     sidebar_fg?: string,
     *     swatches?: list<string>,
     *     error?: string
     * }
     */
    public static function analyzeDocument(
        string $html,
        array $cssBlobs = [],
        array $manifestColors = [],
        string $sourceUrl = ''
    ): array {
        $brandName = self::extractBrandName($html, $sourceUrl);
        $scores = [];
        $navBgCandidates = [];
        $bodyBgCandidates = [];
        $colorSchemeHint = '';

        $addScore = static function (string $hex, int $weight) use (&$scores): void {
            $h = strtolower($hex);
            if (!ThemeResolver::isValidHex($h)) {
                return;
            }
            $scores[$h] = ($scores[$h] ?? 0) + $weight;
        };

        // 1. Meta theme-color & msapplication-TileColor (highest signal)
        if (preg_match_all('/<meta\b[^>]*>/i', $html, $metaMatches)) {
            foreach ($metaMatches[0] as $tag) {
                $name = strtolower(self::extractHtmlAttr($tag, 'name') ?? '');
                $content = self::extractHtmlAttr($tag, 'content') ?? '';
                if ($name === 'theme-color' || $name === 'msapplication-tilecolor') {
                    $hex = self::normalizeCssColor($content);
                    if ($hex !== null) {
                        $addScore($hex, 120);
                    }
                } elseif ($name === 'color-scheme') {
                    $lc = strtolower($content);
                    if (str_contains($lc, 'dark') && !str_contains($lc, 'light')) {
                        $colorSchemeHint = 'dark';
                    } elseif (str_contains($lc, 'light') && !str_contains($lc, 'dark')) {
                        $colorSchemeHint = 'light';
                    }
                }
            }
        }

        // 2. Web manifest colors
        if (isset($manifestColors['theme_color'])) {
            $addScore($manifestColors['theme_color'], 100);
        }
        if (isset($manifestColors['background_color'])) {
            $bodyBgCandidates[] = $manifestColors['background_color'];
        }

        // 3. Inline <style> blocks + external stylesheets
        $allCss = $cssBlobs;
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $styleMatches)) {
            foreach ($styleMatches[1] as $block) {
                $allCss[] = $block;
            }
        }

        // Inline style="..." attributes in HTML
        if (preg_match_all('/\bstyle\s*=\s*(["\'])(.*?)\1/is', $html, $inlineMatches)) {
            $inlineCombined = implode(";\n", $inlineMatches[2]);
            foreach (self::extractAllColors($inlineCombined) as $hex) {
                $addScore($hex, 6);
            }
        }

        foreach ($allCss as $css) {
            // Strip CSS comments so commented-out colors do not pollute scoring.
            $cleanCss = preg_replace('/\/\*.*?\*\//s', '', $css) ?? $css;

            // 3a. Named brand/primary/accent CSS custom properties
            if (preg_match_all('/--([a-z0-9_-]*(?:primary|brand|accent|theme|main)[a-z0-9_-]*)\s*:\s*([^;}\n]+)/i', $cleanCss, $varMatches, PREG_SET_ORDER)) {
                foreach ($varMatches as $m) {
                    $varName = strtolower($m[1]);
                    $hex = self::normalizeCssColor($m[2]);
                    if ($hex === null) {
                        continue;
                    }
                    $weight = str_contains($varName, 'primary') || str_contains($varName, 'brand') ? 85 : 55;
                    $addScore($hex, $weight);
                }
            }

            // 3b-3d. Single linear-time CSS rule pass (avoids overlapping-quantifier ReDoS).
            if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $cleanCss, $rules, PREG_SET_ORDER)) {
                foreach ($rules as $rule) {
                    $selector = trim($rule[1]);
                    $decl = $rule[2];
                    if ($selector === '' || $decl === '') {
                        continue;
                    }

                    // 3b. Body background detection (light vs dark surface)
                    if (preg_match('/^(?:body|html|:root)$/i', $selector) === 1) {
                        if (preg_match('/background(?:-color)?\s*:\s*([^;\n]+)/i', $decl, $bgM)) {
                            $hex = self::normalizeCssColor($bgM[1]);
                            if ($hex !== null) {
                                $bodyBgCandidates[] = $hex;
                            }
                        }
                    }

                    // 3c. Header / navbar background detection (for sidebar_bg)
                    if (preg_match('/(?:\bheader\b|\bnav\b|\.navbar|\.topbar|\.site-header)/i', $selector) === 1) {
                        if (preg_match('/background(?:-color)?\s*:\s*([^;\n]+)/i', $decl, $bgM)) {
                            $hex = self::normalizeCssColor($bgM[1]);
                            if ($hex !== null) {
                                $navBgCandidates[] = $hex;
                                $addScore($hex, 20);
                            }
                        }
                    }

                    // 3d. Buttons / primary CTA / link accents
                    if (preg_match('/(?:\.btn-primary|\bbutton\b|\.cta|\ba\b)/i', $selector) === 1) {
                        foreach (self::extractAllColors($decl) as $hex) {
                            $addScore($hex, 18);
                        }
                    }
                }
            }

            // 3e. General color frequency (capped per stylesheet to prevent giant utility sheets dominating)
            $seenCount = [];
            foreach (self::extractAllColors($cleanCss) as $hex) {
                $seenCount[$hex] = ($seenCount[$hex] ?? 0) + 1;
                if ($seenCount[$hex] <= 12) {
                    $addScore($hex, 3);
                }
            }
        }

        if ($scores === []) {
            return ['ok' => false, 'error' => 'No usable CSS colors were found on this website.'];
        }

        // Rank chromatic brand candidates separately from near-neutral greys/blacks/whites.
        $chromatic = [];
        $neutrals = [];
        foreach ($scores as $hex => $weight) {
            [$h, $s, $l] = self::hexToHsl($hex);
            // Ignore near-white (>92% L) and near-black (<8% L) for primary accent selection.
            if ($s >= 0.22 && $l >= 0.14 && $l <= 0.84) {
                // Boost vivid mid-tone brand colors slightly over muddy shades.
                $vibrancyBonus = (int) round($s * 20);
                $chromatic[$hex] = $weight + $vibrancyBonus;
            } else {
                $neutrals[$hex] = $weight;
            }
        }

        arsort($chromatic);
        arsort($neutrals);

        // Select primary color
        $primary = array_key_first($chromatic);
        if ($primary === null) {
            // Monochromatic website: pick best non-extreme neutral or sensible blue fallback.
            $primary = self::pickFallbackPrimary($neutrals);
        }

        // Select secondary / link color (distinct from primary)
        $secondary = null;
        foreach (array_keys($chromatic) as $candidate) {
            if ($candidate === $primary) {
                continue;
            }
            if (self::colorDistance($primary, $candidate) >= 48.0) {
                $secondary = $candidate;
                break;
            }
        }
        if ($secondary === null) {
            $secondary = self::deriveHarmoniousSecondary($primary);
        }

        // Determine dark vs light base surface mode
        $baseMode = 'dark';
        if ($colorSchemeHint !== '') {
            $baseMode = $colorSchemeHint;
        } elseif ($bodyBgCandidates !== []) {
            $lum = self::relativeLuminance($bodyBgCandidates[0]);
            $baseMode = $lum >= 0.45 ? 'light' : 'dark';
        }

        // Select sidebar background: prefer a distinct dark/branded nav background if found,
        // otherwise synthesize a rich deep tone harmonized with the primary brand hue.
        $sidebarBg = null;
        foreach ($navBgCandidates as $cand) {
            $lum = self::relativeLuminance($cand);
            // Accept dark or richly colored headers (avoid plain white navbars on dark mode).
            if ($lum < 0.35 || ($baseMode === 'light' && $lum > 0.85)) {
                $sidebarBg = $cand;
                break;
            }
        }
        if ($sidebarBg === null) {
            $sidebarBg = self::deriveSidebarBackground($primary, $baseMode);
        }

        $sidebarFg = ThemeResolver::contrastForeground($sidebarBg) === '#ffffff' ? '#f8fafc' : '#111827';

        // Collect top unique swatches (up to 8) for interactive tweaking in the UI.
        $swatches = array_values(array_unique(array_merge(
            [$primary, $secondary, $sidebarBg],
            array_slice(array_keys($chromatic), 0, 6),
            array_slice(array_keys($neutrals), 0, 3)
        )));
        $swatches = array_slice($swatches, 0, 8);

        return [
            'ok'         => true,
            'brand_name' => $brandName,
            'base_mode'  => $baseMode,
            'primary'    => $primary,
            'secondary'  => $secondary,
            'sidebar_bg' => $sidebarBg,
            'sidebar_fg' => $sidebarFg,
            'swatches'   => $swatches,
        ];
    }

    /**
     * Normalize `#rgb`, `#rrggbb`, `rgb(...)`, `rgba(...)`, or `hsl(...)` into `#rrggbb`.
     */
    public static function normalizeCssColor(string $raw): ?string
    {
        $val = strtolower(trim($raw));
        // Strip !important or trailing tokens (e.g. "solid #3b82f6" -> find first color token).
        if (preg_match('/#([0-9a-f]{6})\b/i', $val, $m) === 1) {
            return '#' . strtolower($m[1]);
        }
        if (preg_match('/#([0-9a-f]{3})\b/i', $val, $m) === 1) {
            $c = strtolower($m[1]);
            return '#' . $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
        }
        if (preg_match('/rgba?\(\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})(?:\s*[,\/]\s*([0-9.]+%?))?\s*\)/i', $val, $m) === 1) {
            if (isset($m[4]) && $m[4] !== '') {
                $alpha = str_ends_with($m[4], '%') ? ((float) rtrim($m[4], '%')) / 100.0 : (float) $m[4];
                if ($alpha < 0.25) {
                    return null;
                }
            }
            $r = min(255, max(0, (int) $m[1]));
            $g = min(255, max(0, (int) $m[2]));
            $b = min(255, max(0, (int) $m[3]));
            return sprintf('#%02x%02x%02x', $r, $g, $b);
        }
        if (preg_match('/hsla?\(\s*([0-9.]+)(?:deg)?\s*[,\s]\s*([0-9.]+)%\s*[,\s]\s*([0-9.]+)%(?:\s*[,\/]\s*([0-9.]+%?))?\s*\)/i', $val, $m) === 1) {
            if (isset($m[4]) && $m[4] !== '') {
                $alpha = str_ends_with($m[4], '%') ? ((float) rtrim($m[4], '%')) / 100.0 : (float) $m[4];
                if ($alpha < 0.25) {
                    return null;
                }
            }
            $h = fmod((float) $m[1], 360.0);
            if ($h < 0) {
                $h += 360.0;
            }
            $s = min(1.0, max(0.0, ((float) $m[2]) / 100.0));
            $l = min(1.0, max(0.0, ((float) $m[3]) / 100.0));
            return self::hslToHex($h, $s, $l);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function extractAllColors(string $css): array
    {
        $found = [];
        if (preg_match_all('/(?:#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b|rgba?\([^)]{3,40}\)|hsla?\([^)]{3,40}\))/', $css, $matches)) {
            foreach ($matches[0] as $token) {
                $hex = self::normalizeCssColor($token);
                if ($hex !== null) {
                    $found[] = $hex;
                }
            }
        }
        return $found;
    }

    private static function extractBrandName(string $html, string $sourceUrl): string
    {
        if (preg_match_all('/<meta\b[^>]*>/i', $html, $metaMatches)) {
            foreach ($metaMatches[0] as $tag) {
                $prop = strtolower(self::extractHtmlAttr($tag, 'property') ?? '');
                $name = strtolower(self::extractHtmlAttr($tag, 'name') ?? '');
                if ($prop === 'og:site_name' || $name === 'application-name') {
                    $rawContent = html_entity_decode(self::extractHtmlAttr($tag, 'content') ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $cleanContent = function_exists('mb_scrub') ? mb_scrub($rawContent, 'UTF-8') : (iconv('UTF-8', 'UTF-8//IGNORE', $rawContent) ?: '');
                    $content = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $cleanContent));
                    if ($content !== '') {
                        return mb_substr($content, 0, 60);
                    }
                }
            }
        }

        if (preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $html, $m) === 1) {
            $rawTitle = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanTitle = function_exists('mb_scrub') ? mb_scrub($rawTitle, 'UTF-8') : (iconv('UTF-8', 'UTF-8//IGNORE', $rawTitle) ?: '');
            $title = trim((string) (preg_replace('/[\x00-\x1F\x7F\s]+/', ' ', $cleanTitle) ?? ''));
            if ($title !== '') {
                $segments = preg_split('/\s+(?:\||—|–|-|·)\s+/u', $title);
                if (is_array($segments) && $segments !== []) {
                    // Pick the shortest meaningful segment (usually the company name, e.g. "Home | Acme" -> "Acme").
                    $candidates = array_values(array_filter(array_map('trim', $segments), static fn(string $s): bool => $s !== ''));
                    if ($candidates !== []) {
                        usort($candidates, static fn(string $a, string $b): int => mb_strlen($a) <=> mb_strlen($b));
                        $best = $candidates[0];
                        if (mb_strlen($best) >= 2) {
                            return mb_substr($best, 0, 60);
                        }
                    }
                }
                return mb_substr($title, 0, 60);
            }
        }

        if ($sourceUrl !== '') {
            $host = strtolower((string) parse_url($sourceUrl, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            $parts = explode('.', $host);
            if ($parts[0] !== '') {
                return mb_substr(ucfirst($parts[0]), 0, 60);
            }
        }

        return '';
    }

    private static function extractHtmlAttr(string $tag, string $attr): ?string
    {
        if (preg_match('/\b' . preg_quote($attr, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m) === 1) {
            return $m[1] !== '' ? $m[1] : ($m[2] !== '' ? $m[2] : ($m[3] ?? ''));
        }
        return null;
    }

    private static function extractManifestHref(string $html): ?string
    {
        if (preg_match_all('/<link\b[^>]*>/i', $html, $matches)) {
            foreach ($matches[0] as $tag) {
                $rel = strtolower(self::extractHtmlAttr($tag, 'rel') ?? '');
                if ($rel === 'manifest') {
                    $href = trim(self::extractHtmlAttr($tag, 'href') ?? '');
                    if ($href !== '') {
                        return $href;
                    }
                }
            }
        }
        return null;
    }

    /**
     * @return list<string>
     */
    private static function extractStylesheetHrefs(string $html): array
    {
        $hrefs = [];
        if (preg_match_all('/<link\b[^>]*>/i', $html, $matches)) {
            foreach ($matches[0] as $tag) {
                $rel = strtolower(self::extractHtmlAttr($tag, 'rel') ?? '');
                if (!str_contains($rel, 'stylesheet')) {
                    continue;
                }
                $href = trim(self::extractHtmlAttr($tag, 'href') ?? '');
                if ($href === '' || str_starts_with($href, 'data:')) {
                    continue;
                }
                // Skip pure icon/font CSS (Google Fonts, FontAwesome) to save budget for brand CSS.
                if (preg_match('/fonts\.googleapis\.com|font-?awesome|tabler-icons/i', $href) === 1) {
                    continue;
                }
                $hrefs[] = $href;
            }
        }
        return $hrefs;
    }

    public static function resolveRelativeUrl(string $baseUrl, string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, 'data:') || str_starts_with($href, 'javascript:')) {
            return null;
        }
        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }
        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }
        $scheme = strtolower((string) $base['scheme']);
        $host = (string) $base['host'];
        $portPart = isset($base['port']) ? ':' . (int) $base['port'] : '';
        $origin = "{$scheme}://{$host}{$portPart}";

        if (str_starts_with($href, '//')) {
            return "{$scheme}:{$href}";
        }
        if (str_starts_with($href, '/')) {
            return $origin . $href;
        }

        $basePath = (string) ($base['path'] ?? '/');
        $dir = preg_replace('#/[^/]*$#', '/', $basePath) ?? '/';
        return $origin . $dir . $href;
    }

    private static function isSameOrigin(string $urlA, string $urlB): bool
    {
        $a = parse_url($urlA);
        $b = parse_url($urlB);
        if (!is_array($a) || !is_array($b)) {
            return false;
        }
        return strtolower((string) ($a['scheme'] ?? '')) === strtolower((string) ($b['scheme'] ?? ''))
            && strtolower((string) ($a['host'] ?? '')) === strtolower((string) ($b['host'] ?? ''))
            && ((int) ($a['port'] ?? 0)) === ((int) ($b['port'] ?? 0));
    }

    /**
     * Fetch a URL safely with manual redirect validation and strict byte/time caps.
     *
     * @return array{ok: bool, url?: string, body?: string, error?: string}
     */
    private static function fetchSafe(string $rawUrl, int $maxBytes): array
    {
        $currentUrl = $rawUrl;
        $proxy = self::resolveProxyConfig();
        $viaProxy = $proxy !== null;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $check = self::validateTargetUrl($currentUrl, null, $viaProxy);
            if (!$check['ok']) {
                return ['ok' => false, 'error' => $check['error'] ?? 'Blocked URL.'];
            }

            $targetUrl = (string) $check['url'];
            $host = (string) $check['host'];
            $port = (int) $check['port'];
            $ip = (string) ($check['ip'] ?? '');

            $resp = self::httpGetOnce($targetUrl, $host, $port, $ip, $maxBytes, $proxy);
            if (!$resp['ok']) {
                return ['ok' => false, 'error' => $resp['error'] ?? 'Failed to fetch URL.'];
            }

            $status = (int) ($resp['status'] ?? 0);
            $location = (string) ($resp['location'] ?? '');
            if ($status >= 300 && $status < 400 && $location !== '') {
                $nextUrl = self::resolveRelativeUrl($targetUrl, $location);
                if ($nextUrl === null) {
                    return ['ok' => false, 'error' => 'Invalid redirect location.'];
                }
                $currentUrl = $nextUrl;
                continue;
            }

            if ($status < 200 || $status >= 400) {
                return ['ok' => false, 'error' => "Website returned HTTP {$status}."];
            }

            return [
                'ok'   => true,
                'url'  => $targetUrl,
                'body' => (string) ($resp['body'] ?? ''),
            ];
        }

        return ['ok' => false, 'error' => 'Too many redirects.'];
    }

    /**
     * Perform a single non-redirecting HTTP GET, pinning the validated IP directly or
     * routing through GLPI's configured HTTP proxy.
     *
     * @param array{scheme: 'http'|'https', host: string, port: int, user: string, pass: string}|null $proxy
     * @return array{ok: bool, status?: int, location?: string, body?: string, error?: string}
     */
    private static function httpGetOnce(string $url, string $host, int $port, string $ip, int $maxBytes, ?array $proxy = null): array
    {
        $userAgent = 'GLPI-AuroraThemes/'
            . (defined('PLUGIN_AURORATHEMES_VERSION') ? (string) PLUGIN_AURORATHEMES_VERSION : '1.3')
            . ' (brand color extractor)';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['ok' => false, 'error' => 'Could not initialize HTTP client.'];
            }

            $body = '';
            $location = '';

            $curlOpts = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
                CURLOPT_TIMEOUT        => self::TOTAL_TIMEOUT,
                CURLOPT_USERAGENT      => $userAgent,
                CURLOPT_ENCODING       => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$location): int {
                    if (preg_match('#^HTTP/\S+\s+\d{3}#i', $headerLine) === 1) {
                        // Reset per HTTP response block so proxy 200 CONNECT headers never bleed through.
                        $location = '';
                    } elseif (stripos($headerLine, 'location:') === 0) {
                        $location = trim(substr($headerLine, 9));
                    }
                    return strlen($headerLine);
                },
                CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$body, $maxBytes): int {
                    $remaining = $maxBytes - strlen($body);
                    if ($remaining <= 0) {
                        return 0; // Stop reading once cap is reached.
                    }
                    $body .= substr($chunk, 0, $remaining);
                    return strlen($chunk);
                },
            ];

            if ($proxy !== null) {
                $proxyHostFormatted = str_contains($proxy['host'], ':') ? "[{$proxy['host']}]" : $proxy['host'];
                if ($proxy['scheme'] === 'https') {
                    $curlOpts[CURLOPT_PROXY] = 'https://' . $proxyHostFormatted;
                    if (defined('CURLOPT_PROXY_SSL_VERIFYPEER')) {
                        $curlOpts[CURLOPT_PROXY_SSL_VERIFYPEER] = true;
                    }
                    if (defined('CURLOPT_PROXY_SSL_VERIFYHOST')) {
                        $curlOpts[CURLOPT_PROXY_SSL_VERIFYHOST] = 2;
                    }
                } else {
                    $curlOpts[CURLOPT_PROXY] = $proxyHostFormatted;
                    $curlOpts[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
                }
                $curlOpts[CURLOPT_PROXYPORT] = $proxy['port'];
                if ($proxy['user'] !== '') {
                    $curlOpts[CURLOPT_PROXYUSERPWD] = $proxy['user'] . ':' . $proxy['pass'];
                    $curlOpts[CURLOPT_PROXYAUTH] = CURLAUTH_ANY;
                }
            } elseif ($ip !== '' && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false) {
                $ipFormatted = str_contains($ip, ':') ? "[{$ip}]" : $ip;
                $curlOpts[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$ipFormatted}"];
            }

            curl_setopt_array($ch, $curlOpts);

            $ok = curl_exec($ch);
            $errno = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errMsg = curl_error($ch);
            curl_close($ch);

            // CURLE_WRITE_ERROR (23) is expected when we intentionally stop at $maxBytes.
            if ($ok === false && $errno !== CURLE_WRITE_ERROR) {
                if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
                    \Toolbox::logInFile('aurorathemes', "extractor curl error ({$errno}): {$errMsg}\n");
                }
                return ['ok' => false, 'error' => 'Could not connect to website.'];
            }

            return [
                'ok'       => true,
                'status'   => $status,
                'location' => $location,
                'body'     => $body,
            ];
        }

        // Fallback to PHP streams when curl extension is unavailable.
        $headerLines = "User-Agent: {$userAgent}\r\nAccept: text/html,text/css,*/*\r\n";
        $httpCtx = [
            'method'          => 'GET',
            'timeout'         => self::TOTAL_TIMEOUT,
            'follow_location' => 0,
            'ignore_errors'   => true,
        ];
        if ($proxy !== null) {
            $proxyHostFormatted = str_contains($proxy['host'], ':') ? "[{$proxy['host']}]" : $proxy['host'];
            $proxyProto = $proxy['scheme'] === 'https' ? 'ssl' : 'tcp';
            $httpCtx['proxy'] = "{$proxyProto}://{$proxyHostFormatted}:{$proxy['port']}";
            if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'http') {
                $httpCtx['request_fulluri'] = true;
            }
            if ($proxy['user'] !== '') {
                $headerLines .= 'Proxy-Authorization: Basic ' . base64_encode($proxy['user'] . ':' . $proxy['pass']) . "\r\n";
            }
        }
        $httpCtx['header'] = $headerLines;

        $ctx = stream_context_create([
            'http' => $httpCtx,
            'ssl'  => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $stream = @fopen($url, 'rb', false, $ctx);
        if ($stream === false) {
            return ['ok' => false, 'error' => 'Could not connect to website.'];
        }

        $body = (string) stream_get_contents($stream, $maxBytes);
        $meta = stream_get_meta_data($stream);
        fclose($stream);

        $headers = is_array($meta['wrapper_data'] ?? null) ? $meta['wrapper_data'] : [];
        $status = 200;
        $location = '';
        foreach ($headers as $h) {
            if (!is_string($h)) {
                continue;
            }
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $h, $m) === 1) {
                $status = (int) $m[1];
                $location = '';
            } elseif (stripos($h, 'location:') === 0) {
                $location = trim(substr($h, 9));
            }
        }

        return [
            'ok'       => true,
            'status'   => $status,
            'location' => $location,
            'body'     => $body,
        ];
    }

    /**
     * @return list<string>
     */
    private static function resolveHostIps(string $host): array
    {
        $ips = [];
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (is_string($rec['ip'] ?? null)) {
                        $ips[] = $rec['ip'];
                    } elseif (is_string($rec['ipv6'] ?? null)) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }
        if ($ips === [] && function_exists('gethostbynamel')) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = array_values($v4);
            }
        }
        return array_values(array_unique($ips));
    }

    /**
     * @param array<string, int> $neutrals
     */
    private static function pickFallbackPrimary(array $neutrals): string
    {
        foreach (array_keys($neutrals) as $hex) {
            $lum = self::relativeLuminance($hex);
            if ($lum >= 0.08 && $lum <= 0.72) {
                return $hex;
            }
        }
        return Settings::DEFAULTS['company_primary'];
    }

    private static function deriveHarmoniousSecondary(string $primaryHex): string
    {
        [$h, $s, $l] = self::hexToHsl($primaryHex);
        $nextH = fmod($h + 26.0, 360.0);
        $nextS = min(0.88, max(0.35, $s));
        $nextL = $l < 0.45 ? min(0.68, $l + 0.14) : max(0.36, $l - 0.12);
        return self::hslToHex($nextH, $nextS, $nextL);
    }

    private static function deriveSidebarBackground(string $primaryHex, string $baseMode): string
    {
        [$h, $s] = self::hexToHsl($primaryHex);
        if ($baseMode === 'light') {
            return self::hslToHex($h, min(0.32, $s * 0.45), 0.14);
        }
        return self::hslToHex($h, min(0.28, $s * 0.35), 0.11);
    }

    private static function colorDistance(string $hexA, string $hexB): float
    {
        $rA = hexdec(substr($hexA, 1, 2));
        $gA = hexdec(substr($hexA, 3, 2));
        $bA = hexdec(substr($hexA, 5, 2));
        $rB = hexdec(substr($hexB, 1, 2));
        $gB = hexdec(substr($hexB, 3, 2));
        $bB = hexdec(substr($hexB, 5, 2));
        return sqrt(($rA - $rB) ** 2 + ($gA - $gB) ** 2 + ($bA - $bB) ** 2);
    }

    private static function relativeLuminance(string $hex): float
    {
        $channels = [
            hexdec(substr($hex, 1, 2)) / 255.0,
            hexdec(substr($hex, 3, 2)) / 255.0,
            hexdec(substr($hex, 5, 2)) / 255.0,
        ];
        $linear = array_map(static fn(float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);
        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /**
     * @return array{0: float, 1: float, 2: float} [hue 0..360, sat 0..1, light 0..1]
     */
    private static function hexToHsl(string $hex): array
    {
        $r = hexdec(substr($hex, 1, 2)) / 255.0;
        $g = hexdec(substr($hex, 3, 2)) / 255.0;
        $b = hexdec(substr($hex, 5, 2)) / 255.0;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2.0;
        $d = $max - $min;

        if ($d == 0.0) {
            return [0.0, 0.0, $l];
        }

        $s = $l > 0.5 ? $d / (2.0 - $max - $min) : $d / ($max + $min);
        if ($max === $r) {
            $h = (($g - $b) / $d) + ($g < $b ? 6.0 : 0.0);
        } elseif ($max === $g) {
            $h = (($b - $r) / $d) + 2.0;
        } else {
            $h = (($r - $g) / $d) + 4.0;
        }

        return [$h * 60.0, $s, $l];
    }

    private static function hslToHex(float $h, float $s, float $l): string
    {
        $c = (1.0 - abs(2.0 * $l - 1.0)) * $s;
        $x = $c * (1.0 - abs(fmod($h / 60.0, 2.0) - 1.0));
        $m = $l - $c / 2.0;

        if ($h < 60.0) {
            [$r1, $g1, $b1] = [$c, $x, 0.0];
        } elseif ($h < 120.0) {
            [$r1, $g1, $b1] = [$x, $c, 0.0];
        } elseif ($h < 180.0) {
            [$r1, $g1, $b1] = [0.0, $c, $x];
        } elseif ($h < 240.0) {
            [$r1, $g1, $b1] = [0.0, $x, $c];
        } elseif ($h < 300.0) {
            [$r1, $g1, $b1] = [$x, 0.0, $c];
        } else {
            [$r1, $g1, $b1] = [$c, 0.0, $x];
        }

        $r = (int) round(min(255, max(0, ($r1 + $m) * 255.0)));
        $g = (int) round(min(255, max(0, ($g1 + $m) * 255.0)));
        $b = (int) round(min(255, max(0, ($b1 + $m) * 255.0)));

        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
