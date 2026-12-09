<?php

/**
 * Aurora Themes — Form handler for My Settings > Aurora Themes and
 * Administration > Users > <User> > Aurora Themes.
 *
 * Security invariants:
 * - Requires an authenticated GLPI session (Session::checkLoginUser()).
 * - Protected by GLPI 11/12's built-in CSRF check on POST requests.
 * - Regular users can only modify their own preference row; editing another
 *   user requires the GLPI `user` UPDATE right.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\ConfigForm;
use GlpiPlugin\Aurorathemes\Settings;

\Session::checkLoginUser();

$esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$loginUid = (int) \Session::getLoginUserID();
$targetUserId = isset($_POST['users_id']) && is_numeric($_POST['users_id'])
    ? (int) $_POST['users_id']
    : $loginUid;

if ($targetUserId <= 0) {
    \Session::addMessageAfterRedirect($esc('Invalid GLPI user.'), false, ERROR);
    \Html::back();
}

if ($targetUserId !== $loginUid) {
    \Session::checkRight('user', UPDATE);
    $user = new \User();
    if (!$user->getFromDB($targetUserId)) {
        \Session::addMessageAfterRedirect($esc('Invalid GLPI user.'), false, ERROR);
        \Html::back();
    }
}

$config = Settings::structured();
$listResult = ConfigForm::validateUserListSort($_POST);
$errors = $listResult['errors'];

$hasCustomThemeSubmit = array_key_exists('custom_theme_submitted', $_POST);
$customResult = $hasCustomThemeSubmit ? ConfigForm::validateUserCustomTheme($_POST, $config) : null;
if ($customResult !== null) {
    foreach ($customResult['errors'] as $err) {
        $errors[] = $err;
    }
}

if ($errors !== []) {
    foreach ($errors as $err) {
        \Session::addMessageAfterRedirect($esc($err), false, ERROR);
    }
    \Html::back();
}

Settings::saveUserListSort($targetUserId, $listResult['pref']);

if ($customResult !== null) {
    $theme = $customResult['theme'];
    Settings::saveUserCustomTheme($targetUserId, $theme);

    if ($theme['enabled'] && $theme['active']) {
        $prevPalette = Settings::userExplicitPalette($targetUserId);
        Settings::recordUserPaletteTransition($targetUserId, $prevPalette, $theme['base_palette']);

        $user = new \User();
        $user->update([
            'id'      => $targetUserId,
            'palette' => $theme['base_palette'],
        ]);

        if ($targetUserId === $loginUid) {
            $_SESSION['glpipalette'] = $theme['base_palette'];
        }
    }
}

\Session::addMessageAfterRedirect($esc('Aurora Themes preferences saved.'));
\Html::back();
