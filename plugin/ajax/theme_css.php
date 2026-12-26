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

try {
    $profileId = is_array($_SESSION['glpiactiveprofile'] ?? null)
        ? (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)
        : 0;
    $entityChain = Settings::activeEntityChain();
    $config = Settings::structured();
    $userExplicitPalette = Settings::userExplicitPalette($uid);
    $userCustomTheme = Settings::userCustomTheme($uid, $config);
    $resolved = ThemeResolver::resolve($userExplicitPalette, $profileId, $config, $entityChain, $userCustomTheme);
    $expectedHash = ThemeResolver::runtimeCssHash($resolved);
    $css = ThemeResolver::renderRuntimeCss($resolved);

    if (
        isset($_GET['v'])
        && is_string($_GET['v'])
        && hash_equals($expectedHash, $_GET['v'])
    ) {
        header('Cache-Control: private, max-age=3600');
        header('Vary: Cookie');
    } else {
        header('Cache-Control: no-store');
    }

    echo $css;
} catch (\Throwable $e) {
    header('Cache-Control: no-store');
    echo "/* aurora-themes fallback */\n";
}
