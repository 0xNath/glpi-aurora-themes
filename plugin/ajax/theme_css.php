<?php

/**
 * Aurora Themes — Render-blocking <head> runtime stylesheet endpoint.
 *
 * Outputs the resolved Company Brand CSS variables and non-user default surface tokens
 * directly in `<head>` so the target palette renders on the first paint without flashing
 * default/stale colors before footer JS runs. Always fails open with valid CSS.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeResolver;

header('Content-Type: text/css; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$uid = class_exists(\Session::class) ? (int) \Session::getLoginUserID() : 0;
if ($uid <= 0) {
    header('Cache-Control: no-store');
    echo "/* guest */\n";
    return;
}

if (
    isset($_GET['v'])
    && is_string($_GET['v'])
    && preg_match('/^[a-f0-9]{8,16}$/', $_GET['v']) === 1
) {
    header('Cache-Control: private, max-age=3600');
} else {
    header('Cache-Control: no-store');
}

try {
    $profileId = is_array($_SESSION['glpiactiveprofile'] ?? null)
        ? (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)
        : 0;
    $entityChain = Settings::activeEntityChain();
    $config = Settings::structured();
    $userExplicitPalette = Settings::userExplicitPalette($uid);
    $userCustomTheme = Settings::userCustomTheme($uid, $config);
    $resolved = ThemeResolver::resolve($userExplicitPalette, $profileId, $config, $entityChain, $userCustomTheme);

    echo ThemeResolver::renderRuntimeCss($resolved);
} catch (\Throwable $e) {
    echo "/* aurora-themes fallback */\n";
}
