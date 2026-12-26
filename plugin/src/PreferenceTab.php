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
            if (!$isSelf && !Session::haveRight('user', READ)) {
                return false;
            }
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
        $palettes = PaletteRegistry::all($config);
        $baseDefaults = PaletteRegistry::baseColorDefaults($config);
        $baseDefaultsJson = json_encode($baseDefaults, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        $customTheme = Settings::userCustomTheme($userId, $config);
        $customEnabled = $customTheme['enabled'];
        $customLabel = Settings::userCustomThemeLabel($customTheme['name']);

        $userPref = Settings::userListSort($userId);
        $globalEnabled = $config['list_sort_enabled'];
        $globalDefaultLabel = Settings::LIST_SORT_MODES[$config['default_list_sort']] ?? 'GLPI Default (off)';

        $webDir = Settings::pluginWebDir();
        $action = $webDir . '/front/preference.form.php';
        $globalConfigUrl = $webDir . '/front/config.php';

        echo '<div class="card m-2" id="aurora-preference-tab">';
        echo '<form method="post" action="' . $esc($action) . '">';
        echo '<div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">';
        echo '<h3 class="card-title mb-0">Aurora Themes &mdash; Personal Preferences</h3>';
        if (Session::haveRight('config', UPDATE)) {
            echo '<a class="btn btn-sm btn-outline-secondary" href="' . $esc($globalConfigUrl) . '">Global plugin settings</a>';
        }
        echo '</div>';
        echo '<div class="card-body">';

        // --- Section 1: Personal Custom Theme ---
        echo '<h4 class="h3 mb-1">Personal Custom Theme</h4>';
        echo '<p class="text-secondary mb-3">';
        echo 'Customize any Aurora base theme with your own accent and sidebar colors (for example Catppuccin Mocha with vivid pink or violet accents). ';
        echo 'Stored strictly for your user account and also selectable from the top-right user menu.';
        echo '</p>';

        echo '<input type="hidden" name="custom_theme_submitted" value="1">';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch">';
        echo '<input class="form-check-input aurora-tab-custom-toggle" type="checkbox" id="aurora-user-custom-enabled" '
            . 'name="custom_theme_enabled" value="1" data-aurora-target-box="#aurora-user-custom-box"'
            . ($customEnabled ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label fw-semibold">Enable personal custom theme</span>';
        echo '</label>';
        echo '</div>';

        $boxHidden = $customEnabled ? '' : ' d-none';
        echo '<div class="' . trim($boxHidden) . '" id="aurora-user-custom-box" data-aurora-base-palettes="' . $esc($baseDefaultsJson) . '">';

        // Live preview banner
        echo '<div class="rounded border p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3" id="aurora-user-custom-preview" '
            . 'style="background:' . $esc($customTheme['sidebar_bg']) . ';color:' . $esc($customTheme['sidebar_fg']) . ';border-color:' . $esc($customTheme['primary']) . ' !important;">';
        echo '<div class="d-flex align-items-center gap-3">';
        echo '<span class="rounded-circle d-inline-block" id="aurora-user-preview-primary" style="width:28px;height:28px;background:' . $esc($customTheme['primary']) . ';border:2px solid rgba(255,255,255,0.25);"></span>';
        echo '<div>';
        echo '<div class="fw-bold" id="aurora-user-preview-title">' . $esc($customLabel) . '</div>';
        echo '<div class="small" style="opacity:0.8;">Live personal palette preview &mdash; <span id="aurora-user-preview-secondary" style="color:' . $esc($customTheme['secondary']) . ';font-weight:600;">Links &amp; secondary accent</span></div>';
        echo '</div>';
        echo '</div>';
        echo '</div>';

        echo '<div class="row g-3 mb-3 align-items-end">';
        echo '<div class="col-md-5">';
        echo '<label class="form-label" for="aurora-user-theme-name">Custom theme name</label>';
        echo '<input type="text" class="form-control" id="aurora-user-theme-name" name="custom_theme_name" maxlength="60" '
            . 'placeholder="My Custom Theme" value="' . $esc($customTheme['name']) . '"' . $disabledAttr . '>';
        echo '</div>';

        echo '<div class="col-md-7">';
        echo '<label class="form-label" for="aurora-user-theme-base">Base Aurora palette</label>';
        echo '<div class="input-group">';
        echo '<select class="form-select" id="aurora-user-theme-base" name="custom_theme_base"' . $disabledAttr . '>';
        foreach ($palettes as $pid => $meta) {
            $sel = $customTheme['base_palette'] === $pid ? ' selected' : '';
            echo '<option value="' . $esc($pid) . '"' . $sel . '>' . $esc($meta['name']) . '</option>';
        }
        echo '</select>';
        echo '<button type="button" class="btn btn-outline-secondary" id="aurora-user-load-base"' . $disabledAttr . '>Load base colors</button>';
        echo '</div>';
        echo '<div class="form-hint">Pick a starting palette (e.g. Catppuccin Mocha) and click <strong>Load base colors</strong> to populate its defaults before tweaking.</div>';
        echo '</div>';
        echo '</div>';

        $colorFields = [
            ['name' => 'custom_primary',    'id' => 'aurora-user-primary',    'key' => 'primary',    'label' => 'Primary accent',         'hint' => 'Buttons, active tab bar'],
            ['name' => 'custom_secondary',  'id' => 'aurora-user-secondary',  'key' => 'secondary',  'label' => 'Secondary / links',      'hint' => 'Links, badges & highlights'],
            ['name' => 'custom_sidebar_bg', 'id' => 'aurora-user-sidebar-bg', 'key' => 'sidebar_bg', 'label' => 'Sidebar background',     'hint' => 'Main navigation menu'],
            ['name' => 'custom_sidebar_fg', 'id' => 'aurora-user-sidebar-fg', 'key' => 'sidebar_fg', 'label' => 'Sidebar text & icons',   'hint' => 'Navigation labels & icons'],
        ];
        echo '<div class="row g-3 mb-3">';
        foreach ($colorFields as $cf) {
            $val = (string) $customTheme[$cf['key']];
            echo '<div class="col-sm-6 col-lg-3">';
            echo '<label class="form-label" for="' . $esc($cf['id']) . '">' . $esc($cf['label']) . '</label>';
            echo '<div class="input-group">';
            echo '<input type="color" class="form-control form-control-color aurora-color-input aurora-user-color-input" '
                . 'id="' . $esc($cf['id']) . '" name="' . $esc($cf['name']) . '" value="' . $esc($val) . '"' . $disabledAttr . '>';
            echo '<input type="text" class="form-control font-monospace aurora-hex-mirror" '
                . 'value="' . $esc($val) . '" maxlength="7" aria-label="' . $esc($cf['label']) . ' hex" '
                . 'data-aurora-target="' . $esc($cf['id']) . '"' . $disabledAttr . '>';
            echo '</div>';
            echo '<div class="form-hint">' . $esc($cf['hint']) . '</div>';
            echo '</div>';
        }
        echo '</div>';

        $applyChecked = ($customTheme['active'] || !$customEnabled) ? ' checked' : '';
        echo '<div class="mb-2">';
        echo '<label class="form-check form-switch">';
        echo '<input class="form-check-input" type="checkbox" id="aurora-user-custom-apply" name="custom_theme_apply" value="1"'
            . $applyChecked . $disabledAttr . '>';
        echo '<span class="form-check-label">Use my custom theme right now</span>';
        echo '</label>';
        echo '</div>';

        echo '</div>'; // /#aurora-user-custom-box

        echo '<hr class="my-4">';

        // --- Section 2: Navigation Menu Sorting ---
        echo '<h4 class="h3 mb-1">Navigation Menu Sorting</h4>';
        echo '<p class="text-secondary mb-3">';
        echo 'Purely visual client-side ordering strictly for GLPI navigation menus and submenus. ';
        echo 'Disabled by default; never alters GLPI data lists (Tickets, Computers, Assets, search tables), forms, or server data.';
        echo '</p>';

        if (!$globalEnabled) {
            echo '<div class="alert alert-warning mb-3" role="note">';
            echo '<div>';
            echo '<strong>Disabled in global configuration:</strong> Aesthetic menu sorting is currently turned off by the administrator ';
            echo '(<em>Setup &rarr; Plugins &rarr; Aurora Themes</em>). You can still save your personal preference below; it will take effect once enabled globally.';
            echo '</div>';
            echo '</div>';
        }

        echo '<input type="hidden" name="scopes_submitted" value="1">';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch">';
        echo '<input class="form-check-input" type="checkbox" id="aurora-user-sort-enabled" name="enabled" value="1"'
            . ($userPref['enabled'] ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label fw-semibold">Enable aesthetic navigation menu sorting for this user</span>';
        echo '</label>';
        echo '<div class="form-hint">Off by default. Turn this on to sort navigation menus and show the quick order selector in the Aurora Themes entry of the user menu.</div>';
        echo '</div>';

        echo '<div class="row g-3 mb-3">';
        echo '<div class="col-md-6">';
        echo '<label class="form-label" for="aurora-user-sort-mode">Navigation menu order</label>';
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

        echo '<div class="form-hint mb-3">Applies strictly to GLPI topbar, sidebar, and dropdown navigation menus; Tickets, Computers, Assets, and search tables are never altered.</div>';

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
