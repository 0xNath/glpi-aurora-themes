<?php

/**
 * Aurora Themes — Form handler for Administration > Entities > <Entity> > Aurora Themes.
 *
 * Protected by GLPI's CSRF check, entity UPDATE right, and entity access check.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\ConfigForm;
use GlpiPlugin\Aurorathemes\Settings;

\Session::checkRight('entity', UPDATE);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    \Html::back();
}

$esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$entityId = isset($_POST['entities_id']) && is_numeric($_POST['entities_id'])
    ? (int) $_POST['entities_id']
    : -1;

if ($entityId < 0 || !\Session::haveAccessToEntity($entityId)) {
    \Session::addMessageAfterRedirect($esc('You do not have permission to update Aurora Themes for this entity.'), false, ERROR);
    \Html::back();
}

$result = ConfigForm::validateSingleEntityRule($_POST, $entityId);
if ($result['errors'] !== []) {
    foreach ($result['errors'] as $err) {
        \Session::addMessageAfterRedirect($esc($err), false, ERROR);
    }
    \Html::back();
}

Settings::saveEntityRule($entityId, $result['rule']);
\Session::addMessageAfterRedirect($esc('Entity theme settings saved.'));
\Html::back();
