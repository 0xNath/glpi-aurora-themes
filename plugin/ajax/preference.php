<?php

/**
 * Aurora Themes — Authenticated AJAX endpoint to persist a user's palette preference.
 *
 * In GLPI 11/12, plugin ajax/*.php scripts are booted through GLPI's front controller.
 *
 * Security invariants:
 * - Requires an authenticated GLPI session (Session::checkLoginUser()).
 * - Protected by GLPI 11/12's built-in CSRF validation on POST requests.
 * - Strictly validates the requested palette against PaletteRegistry::isValid().
 * - Updates only the currently logged-in user's own preference row.
 * - Sending {"palette": ""} clears the user's personal override (sets palette = NULL)
 *   so the user's active GLPI profile rule / company default takes over immediately.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\PaletteRegistry;
use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeResolver;

\Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

$uid = (int) \Session::getLoginUserID();
if ($uid <= 0) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Authentication required']);
    return;
}

$raw = file_get_contents('php://input');
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data) || !array_key_exists('palette', $data) || !is_string($data['palette'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    return;
}

$palette = PaletteRegistry::normalizeLegacyId($data['palette']);
if (!PaletteRegistry::isValid($palette, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown palette']);
    return;
}

$user = new \User();
$updated = $user->update([
    'id'      => $uid,
    'palette' => $palette === '' ? null : $palette,
]);

if (!$updated) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to save preference']);
    return;
}

if ($palette !== '') {
    $_SESSION['glpipalette'] = $palette;
} else {
    global $CFG_GLPI;
    $_SESSION['glpipalette'] = (string) ($CFG_GLPI['palette'] ?? '');
}

$profileId = is_array($_SESSION['glpiactiveprofile'] ?? null)
    ? (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)
    : 0;
$resolved = ThemeResolver::resolve(
    $palette,
    $profileId,
    Settings::structured(),
    Settings::activeEntityChain()
);

echo json_encode([
    'ok'       => true,
    'palette'  => $palette,
    'resolved' => $resolved,
]);
