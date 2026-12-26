<?php

/**
 * Aurora Themes — Administration > Profiles > <Profile> > "Aurora Themes" tab.
 *
 * Edits the exact same per-profile rule exposed on Setup > Plugins > Aurora Themes,
 * directly inside the GLPI Profile administration screen.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

use CommonGLPI;
use Html;
use Profile;
use Session;

final class ProfileTab extends CommonGLPI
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
        if (!$item instanceof Profile) {
            return '';
        }
        return (int) $item->getID() > 0 && Session::haveRight('profile', READ)
            ? self::createTabEntry(self::getTypeName(), 0, null, self::TAB_ICON)
            : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!$item instanceof Profile) {
            return false;
        }
        $profileId = (int) $item->getID();
        if ($profileId <= 0 || !Session::haveRight('profile', READ)) {
            return false;
        }
        self::show($profileId);
        return true;
    }

    private static function show(int $profileId): void
    {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $canEdit = Session::haveRight('profile', UPDATE);
        $disabledAttr = $canEdit ? '' : ' disabled';

        $config = Settings::structured();
        $palettes = PaletteRegistry::all($config);
        $rule = $config['profile_rules'][$profileId] ?? [
            'palette'            => '',
            'use_company_colors' => false,
            'primary'            => '',
            'secondary'          => '',
            'sidebar_bg'         => '',
            'sidebar_fg'         => '',
        ];

        $hasCustomColors = $rule['primary'] !== ''
            || $rule['secondary'] !== ''
            || $rule['sidebar_bg'] !== ''
            || $rule['sidebar_fg'] !== '';

        $cPrimary = $rule['primary'] !== '' ? $rule['primary'] : $config['company_primary'];
        $cSecondary = $rule['secondary'] !== '' ? $rule['secondary'] : $config['company_secondary'];
        $cSidebarBg = $rule['sidebar_bg'] !== '' ? $rule['sidebar_bg'] : $config['company_sidebar_bg'];
        $cSidebarFg = $rule['sidebar_fg'] !== '' ? $rule['sidebar_fg'] : $config['company_sidebar_fg'];

        $webDir = Settings::pluginWebDir();
        $action = $webDir . '/front/profile.form.php';
        $globalConfigUrl = $webDir . '/front/config.php';

        echo '<div class="card m-2" id="aurora-profile-tab">';
        echo '<form method="post" action="' . $esc($action) . '">';
        echo '<div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">';
        echo '<h3 class="card-title mb-0">Aurora Themes &mdash; Profile Default Theme</h3>';
        if (Session::haveRight('config', UPDATE)) {
            echo '<a class="btn btn-sm btn-outline-secondary" href="' . $esc($globalConfigUrl) . '">Global Company Brand settings</a>';
        }
        echo '</div>';
        echo '<div class="card-body">';

        echo '<p class="text-secondary mb-3">';
        echo 'Assign a default theme and optional company/profile color overrides for users active under this profile. ';
        echo 'Users can always override this choice in their personal preferences or the topbar quick-switcher.';
        echo '</p>';

        echo '<div class="row g-3 mb-3">';
        echo '<div class="col-md-6">';
        echo '<label class="form-label" for="aurora-profile-palette">Default palette for this profile</label>';
        echo '<select class="form-select" id="aurora-profile-palette" name="palette"' . $disabledAttr . '>';
        echo '<option value=""' . ($rule['palette'] === '' ? ' selected' : '') . '>Inherit entity / global default</option>';
        foreach ($palettes as $pid => $meta) {
            $sel = $rule['palette'] === $pid ? ' selected' : '';
            echo '<option value="' . $esc($pid) . '"' . $sel . '>' . $esc($meta['name']) . '</option>';
        }
        echo '</select>';
        echo '</div>';
        echo '</div>';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch">';
        echo '<input class="form-check-input" type="checkbox" name="use_company_colors" value="1"'
            . ($rule['use_company_colors'] ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label">Tint this profile\'s palette with company / entity brand colors</span>';
        echo '</label>';
        echo '</div>';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch mb-2">';
        echo '<input class="form-check-input aurora-tab-custom-toggle" type="checkbox" name="custom_colors_enabled" value="1" '
            . 'data-aurora-target-box="#aurora-profile-color-box"'
            . ($hasCustomColors ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label fw-semibold">Override with custom colors for this profile</span>';
        echo '</label>';

        $boxHidden = $hasCustomColors ? '' : ' d-none';
        echo '<div class="row g-3 mt-1' . $boxHidden . '" id="aurora-profile-color-box">';
        $fields = [
            ['name' => 'primary',    'label' => 'Primary color',      'val' => $cPrimary],
            ['name' => 'secondary',  'label' => 'Secondary / link',   'val' => $cSecondary],
            ['name' => 'sidebar_bg', 'label' => 'Sidebar background', 'val' => $cSidebarBg],
            ['name' => 'sidebar_fg', 'label' => 'Sidebar text',       'val' => $cSidebarFg],
        ];
        foreach ($fields as $f) {
            echo '<div class="col-sm-6 col-lg-3">';
            echo '<label class="form-label small">' . $esc($f['label']) . '</label>';
            echo '<input type="color" class="form-control form-control-color w-100" '
                . 'name="' . $esc($f['name']) . '" value="' . $esc($f['val']) . '"' . $disabledAttr . '>';
            echo '</div>';
        }
        echo '</div>';
        echo '</div>';

        echo Html::hidden('profiles_id', ['value' => $profileId]);
        if ($canEdit) {
            echo '<div class="mt-3">';
            echo '<button type="submit" name="save_aurora_profile" value="1" class="btn btn-primary">Save profile theme</button>';
            echo '</div>';
        }

        echo '</div>';
        Html::closeForm();
        echo '</div>';
    }
}
