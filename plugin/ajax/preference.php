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
header('X-Content-Type-Options: nosniff');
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

$raw = file_get_contents('php://input', false, null, 0, 4096);
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    return;
}

// Optional path: persist the logged-in user's visual list sorting mode from the topbar switcher.
if (array_key_exists('list_sort_mode', $data) && !array_key_exists('palette', $data)) {
    if (!is_string($data['list_sort_mode']) || !array_key_exists($data['list_sort_mode'], Settings::LIST_SORT_MODES)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid list sort mode']);
        return;
    }

    $config = Settings::structured();
    $userPref = Settings::userListSort($uid);
    if (!$config['list_sort_enabled'] || !$userPref['enabled']) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'List sorting is disabled']);
        return;
    }

    $userPref['mode'] = $data['list_sort_mode'];
    if (!Settings::saveUserListSort($uid, $userPref)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to save list sort preference']);
        return;
    }

    echo json_encode([
        'ok'        => true,
        'list_sort' => Settings::resolveListSort($config, $userPref),
    ]);
    return;
}

if (!array_key_exists('palette', $data) || !is_string($data['palette'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    return;
}

$palette = PaletteRegistry::normalizeLegacyId($data['palette']);
$config = Settings::structured();
$userCustomTheme = Settings::userCustomTheme($uid, $config);

$wantsCustomActive = false;
if ($palette === PaletteRegistry::CUSTOM_PALETTE_ID) {
    if (!$userCustomTheme['enabled']) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Personal custom theme is not enabled']);
        return;
    }

    $wantsCustomActive = true;
    $dbPalette = PaletteRegistry::isValid($userCustomTheme['base_palette'], false)
        ? $userCustomTheme['base_palette']
        : 'aurora-mocha';
} else {
    if (!PaletteRegistry::isValid($palette, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unknown palette']);
        return;
    }

    $wantsCustomActive = false;
    $dbPalette = $palette;
}

$previousPalette = Settings::userExplicitPalette($uid);

$user = new \User();
$updated = $user->update([
    'id'      => $uid,
    'palette' => $dbPalette === '' ? null : $dbPalette,
]);

if (!$updated) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to save preference']);
    return;
}

if ($wantsCustomActive) {
    Settings::setUserCustomThemeActive($uid, true);
} elseif ($userCustomTheme['active']) {
    Settings::setUserCustomThemeActive($uid, false);
}
Settings::recordUserPaletteTransition($uid, $previousPalette, $dbPalette);

if ($dbPalette !== '') {
    $_SESSION['glpipalette'] = $dbPalette;
} else {
    global $CFG_GLPI;
    $_SESSION['glpipalette'] = (string) ($CFG_GLPI['palette'] ?? '');
}

$profileId = is_array($_SESSION['glpiactiveprofile'] ?? null)
    ? (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)
    : 0;
$resolved = ThemeResolver::resolve(
    $dbPalette,
    $profileId,
    $config,
    Settings::activeEntityChain(),
    Settings::userCustomTheme($uid, $config)
);

echo json_encode([
    'ok'       => true,
    'palette'  => $palette,
    'resolved' => $resolved,
]);
