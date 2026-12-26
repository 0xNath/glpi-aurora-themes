<?php

/**
 * Aurora Themes — Authenticated AJAX endpoint to extract brand colors from a company website.
 *
 * Security invariants:
 * - Requires an authenticated GLPI session (Session::checkLoginUser()).
 * - Requires either `config` UPDATE right or `entity` UPDATE right.
 * - Protected by GLPI 11/12's built-in CSRF validation on POST requests.
 * - All SSRF protections (scheme/port allowlist, public-IP-only DNS resolution,
 *   per-redirect revalidation, IP pinning, timeouts, and byte caps) are enforced
 *   by WebsiteColorExtractor.
 *
 * POST {"url": "https://example.com"}
 *   -> {"ok": true, "url": "...", "brand_name": "...", "base_mode": "dark"|"light",
 *       "primary": "#...", "secondary": "#...", "sidebar_bg": "#...", "sidebar_fg": "#...",
 *       "swatches": ["#...", ...]}
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\WebsiteColorExtractor;

\Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

if (!\Session::haveRight('config', UPDATE) && !\Session::haveRight('entity', UPDATE)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Permission denied']);
    return;
}

$raw = file_get_contents('php://input', false, null, 0, 4096);
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data) || !is_string($data['url'] ?? null)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    return;
}

try {
    $result = WebsiteColorExtractor::extractFromUrl($data['url']);
} catch (\Throwable $e) {
    $result = ['ok' => false, 'error' => 'Unexpected error while analyzing website.'];
}

if (!$result['ok']) {
    http_response_code(422);
}

echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
