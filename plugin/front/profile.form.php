<?php

/**
 * Aurora Themes — Form handler for Administration > Profiles > <Profile> > Aurora Themes.
 *
 * Protected by GLPI's CSRF check and profile UPDATE right.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\ConfigForm;
use GlpiPlugin\Aurorathemes\Settings;

\Session::checkRight('profile', UPDATE);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    \Html::back();
}

$esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$profileId = isset($_POST['profiles_id']) && is_numeric($_POST['profiles_id'])
    ? (int) $_POST['profiles_id']
    : 0;

$profile = new \Profile();
if ($profileId <= 0 || !$profile->can($profileId, UPDATE)) {
    \Session::addMessageAfterRedirect($esc('Invalid GLPI profile.'), false, ERROR);
    \Html::back();
}

$result = ConfigForm::validateSingleProfileRule($_POST, "profile #{$profileId}");
if ($result['errors'] !== []) {
    foreach ($result['errors'] as $err) {
        \Session::addMessageAfterRedirect($esc($err), false, ERROR);
    }
    \Html::back();
}

Settings::saveProfileRule($profileId, $result['rule']);
\Session::addMessageAfterRedirect($esc('Profile theme settings saved.'));
\Html::back();
