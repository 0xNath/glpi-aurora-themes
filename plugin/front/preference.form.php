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

$result = ConfigForm::validateUserListSort($_POST);
if ($result['errors'] !== []) {
    foreach ($result['errors'] as $err) {
        \Session::addMessageAfterRedirect($esc($err), false, ERROR);
    }
    \Html::back();
}

Settings::saveUserListSort($targetUserId, $result['pref']);
\Session::addMessageAfterRedirect($esc('Aurora Themes list sorting preferences saved.'));
\Html::back();
