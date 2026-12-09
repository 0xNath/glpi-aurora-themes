<?php

/**
 * Aurora Themes — My Settings > "Aurora Themes" tab (and Administration > Users > <User>).
 *
 * Lets each GLPI user opt in to purely aesthetic client-side list sorting (disabled
 * by default in both general and user configuration) and pick their preferred sort
 * mode and scopes.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

use CommonGLPI;
use Html;
use Preference;
use Session;
use User;

final class PreferenceTab extends CommonGLPI
{
    // Tabler icon shown next to the tab label, like every native GLPI tab.
    public const TAB_ICON = 'ti ti-palette';

    // Do not redeclare $rightname: see EntityTab.

    public static function getTypeName($nb = 0): string
    {
        return 'Aurora Themes';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if ($item instanceof Preference && (int) Session::getLoginUserID() > 0) {
            return self::createTabEntry(self::getTypeName(), 0, null, self::TAB_ICON);
        }
        if ($item instanceof User && (int) $item->getID() > 0 && Session::haveRight('user', READ)) {
            return self::createTabEntry(self::getTypeName(), 0, null, self::TAB_ICON);
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if ($item instanceof Preference) {
            $uid = (int) Session::getLoginUserID();
            if ($uid <= 0) {
                return false;
            }
            self::show($uid, true, true);
            return true;
        }

        if ($item instanceof User) {
            $uid = (int) $item->getID();
            if ($uid <= 0) {
                return false;
            }
            $loginUid = (int) Session::getLoginUserID();
            $isSelf = $uid === $loginUid;
            $canEdit = $isSelf || Session::haveRight('user', UPDATE);
            self::show($uid, $canEdit, $isSelf);
            return true;
        }

        return false;
    }

    private static function show(int $userId, bool $canEdit, bool $isSelf): void
    {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $disabledAttr = $canEdit ? '' : ' disabled';

        $config = Settings::structured();
        $userPref = Settings::userListSort($userId);
        $globalEnabled = $config['list_sort_enabled'];
        $globalDefaultLabel = Settings::LIST_SORT_MODES[$config['default_list_sort']] ?? 'GLPI Default (off)';

        $webDir = Settings::pluginWebDir();
        $action = $webDir . '/front/preference.form.php';
        $globalConfigUrl = $webDir . '/front/config.php';

        echo '<div class="card m-2" id="aurora-preference-tab">';
        echo '<form method="post" action="' . $esc($action) . '">';
        echo '<div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">';
        echo '<h3 class="card-title mb-0">Aurora Themes &mdash; Aesthetic List Sorting</h3>';
        if (Session::haveRight('config', UPDATE)) {
            echo '<a class="btn btn-sm btn-outline-secondary" href="' . $esc($globalConfigUrl) . '">Global plugin settings</a>';
        }
        echo '</div>';
        echo '<div class="card-body">';

        echo '<p class="text-secondary mb-3">';
        echo 'Purely visual client-side ordering for GLPI navigation menus, card grids, and non-form list tables. ';
        echo 'Disabled by default; never modifies GLPI forms, pagination, or server data.';
        echo '</p>';

        if (!$globalEnabled) {
            echo '<div class="alert alert-warning mb-3" role="note">';
            echo '<div>';
            echo '<strong>Disabled in global configuration:</strong> Aesthetic list sorting is currently turned off by the administrator ';
            echo '(<em>Setup &rarr; Plugins &rarr; Aurora Themes</em>). You can still save your personal preference below; it will take effect once enabled globally.';
            echo '</div>';
            echo '</div>';
        }

        echo '<input type="hidden" name="scopes_submitted" value="1">';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch">';
        echo '<input class="form-check-input" type="checkbox" id="aurora-user-sort-enabled" name="enabled" value="1"'
            . ($userPref['enabled'] ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label fw-semibold">Enable aesthetic list sorting for this user</span>';
        echo '</label>';
        echo '<div class="form-hint">Off by default. Turn this on to enable visual sorting and show the quick sort selector in the Aurora Themes entry of the user menu.</div>';
        echo '</div>';

        echo '<div class="row g-3 mb-3">';
        echo '<div class="col-md-6">';
        echo '<label class="form-label" for="aurora-user-sort-mode">List sorting mode</label>';
        echo '<select class="form-select" id="aurora-user-sort-mode" name="mode"' . $disabledAttr . '>';
        echo '<option value=""' . ($userPref['mode'] === '' ? ' selected' : '') . '>'
            . $esc('Use global default (' . $globalDefaultLabel . ')')
            . '</option>';
        foreach (Settings::LIST_SORT_MODES as $modeKey => $modeLabel) {
            $sel = $userPref['mode'] === $modeKey ? ' selected' : '';
            echo '<option value="' . $esc($modeKey) . '"' . $sel . '>' . $esc($modeLabel) . '</option>';
        }
        echo '</select>';
        echo '</div>';
        echo '</div>';

        $scopes = [
            [
                'name'    => 'menus',
                'label'   => 'Navigation menus & submenus (horizontal & sidebar)',
                'checked' => $userPref['menus'],
                'allowed' => $config['list_sort_menus'],
            ],
            [
                'name'    => 'cards',
                'label'   => 'Helpdesk & dashboard card grids',
                'checked' => $userPref['cards'],
                'allowed' => $config['list_sort_cards'],
            ],
            [
                'name'    => 'tables',
                'label'   => 'List tables (non-form rows)',
                'checked' => $userPref['tables'],
                'allowed' => $config['list_sort_tables'],
            ],
        ];

        echo '<div class="mb-3">';
        echo '<div class="form-label">Apply visual sorting to</div>';
        echo '<div class="d-flex flex-column gap-2">';
        foreach ($scopes as $scope) {
            $badge = $scope['allowed']
                ? ''
                : ' <span class="badge bg-secondary-lt ms-1">disabled globally</span>';
            echo '<label class="form-check form-switch mb-0">';
            echo '<input class="form-check-input" type="checkbox" name="' . $esc($scope['name']) . '" value="1"'
                . ($scope['checked'] ? ' checked' : '') . $disabledAttr . '>';
            echo '<span class="form-check-label">' . $esc($scope['label']) . $badge . '</span>';
            echo '</label>';
        }
        echo '</div>';
        echo '</div>';

        echo Html::hidden('users_id', ['value' => $userId]);

        echo '<div class="d-flex flex-wrap align-items-center gap-2 mt-3">';
        if ($canEdit) {
            echo '<button type="submit" name="save_aurora_user_pref" value="1" class="btn btn-primary">Save preferences</button>';
        }
        if ($isSelf) {
            echo '<button type="button" class="btn btn-outline-secondary" id="aurora-pref-reset-usage">Reset local click history</button>';
            echo '<span class="small text-secondary d-none" id="aurora-pref-reset-status" role="status" aria-live="polite"></span>';
        }
        echo '</div>';

        echo '</div>';
        Html::closeForm();
        echo '</div>';
    }
}
