<?php

/**
 * Aurora Themes — Administration > Entities > <Entity> > "Aurora Themes" tab.
 *
 * Allows multi-entity branding (e.g. subsidiaries, clients, departments) with automatic
 * inheritance from parent entities up to Root Entity (0). User preferences and active
 * profile rules remain cleanly prioritized above entity defaults.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

use CommonGLPI;
use Entity;
use Html;
use Session;

final class EntityTab extends CommonGLPI
{
    // Tabler icon shown next to the tab label, like every native GLPI tab.
    public const TAB_ICON = 'ti ti-palette';

    // Do not redeclare $rightname: GLPI 12 types it as string while GLPI 11 leaves it untyped.
    // Rights are checked explicitly in getTabNameForItem() and displayTabContentForItem().

    public static function getTypeName($nb = 0): string
    {
        return 'Aurora Themes';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (!$item instanceof Entity) {
            return '';
        }
        $entityId = (int) $item->getID();
        return $entityId >= 0 && Session::haveRight('entity', READ) && Session::haveAccessToEntity($entityId)
            ? self::createTabEntry(self::getTypeName(), 0, null, self::TAB_ICON)
            : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!$item instanceof Entity) {
            return false;
        }
        $entityId = (int) $item->getID();
        if ($entityId < 0 || !Session::haveRight('entity', READ) || !Session::haveAccessToEntity($entityId)) {
            return false;
        }
        self::show($entityId);
        return true;
    }

    private static function show(int $entityId): void
    {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $canEdit = Session::haveRight('entity', UPDATE) && Session::haveAccessToEntity($entityId);
        $disabledAttr = $canEdit ? '' : ' disabled';

        $config = Settings::structured();
        $palettes = PaletteRegistry::all($config);
        $directRule = $config['entity_rules'][$entityId] ?? null;
        $isCustom = $entityId === 0 || $directRule !== null;

        // Compute what this entity currently inherits from ancestors when no direct rule is set.
        $chain = Settings::entityChainFor($entityId);
        $ancestorChain = array_values(array_filter($chain, static fn(int $id): bool => $id !== $entityId));
        $inheritedMatch = ThemeResolver::resolveEntityRule($ancestorChain, $config['entity_rules']);
        $inheritedSummary = 'Global company default';
        if ($inheritedMatch !== null) {
            $parentId = $inheritedMatch['entity_id'];
            $parentLabel = "Entity #{$parentId}";
            if (class_exists(\Dropdown::class)) {
                $name = \Dropdown::getDropdownName('glpi_entities', $parentId);
                if (is_string($name) && $name !== '' && $name !== '&nbsp;') {
                    $parentLabel = $name;
                }
            }
            $inheritedSummary = "Inherited from {$parentLabel}";
        } elseif ($config['global_default_palette'] !== '') {
            $inheritedSummary = 'Global default (' . ($palettes[$config['global_default_palette']]['name'] ?? $config['global_default_palette']) . ')';
        }

        $rule = $directRule ?? [
            'palette'            => '',
            'brand_name'         => '',
            'base_mode'          => '',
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
        $action = $webDir . '/front/entity.form.php';

        echo '<div class="card m-2" id="aurora-entity-tab">';
        echo '<form method="post" action="' . $esc($action) . '">';
        echo '<div class="card-header"><h3 class="card-title mb-0">Aurora Themes &mdash; Entity Branding</h3></div>';
        echo '<div class="card-body">';

        echo '<p class="text-secondary mb-3">';
        echo 'Define a default palette and brand colors for this entity (and any child entities that inherit from it). ';
        echo '<strong>Precedence:</strong> User personal preference &rarr; Active Profile rule &rarr; This Entity (or parent) &rarr; Global default.';
        echo '</p>';

        if ($entityId > 0) {
            echo '<div class="mb-3">';
            echo '<label class="form-label" for="aurora-entity-mode">Entity theme mode</label>';
            echo '<select class="form-select aurora-entity-mode-select" id="aurora-entity-mode" name="entity_mode"' . $disabledAttr . '>';
            echo '<option value="inherit"' . (!$isCustom ? ' selected' : '') . '>Inherit from parent entity</option>';
            echo '<option value="custom"' . ($isCustom ? ' selected' : '') . '>Customize theme &amp; colors for this entity</option>';
            echo '</select>';
            if (!$isCustom) {
                echo '<div class="form-hint">Currently effective: <strong>' . $esc($inheritedSummary) . '</strong>.</div>';
            }
            echo '</div>';
        } else {
            echo Html::hidden('entity_mode', ['value' => 'custom']);
        }

        $fieldsHiddenCls = $isCustom ? '' : ' d-none';
        echo '<div class="aurora-entity-custom-fields' . $fieldsHiddenCls . '">';

        if ($canEdit) {
            $extractEndpoint = $webDir . '/ajax/extract_colors.php';
            echo '<div class="rounded border aurora-extractor-box p-3 mb-3" data-aurora-extractor="entity" data-aurora-endpoint="' . $esc($extractEndpoint) . '">';
            echo '<label class="form-label fw-semibold" for="aurora-entity-url">Auto-detect colors from entity website</label>';
            echo '<div class="input-group">';
            echo '<input type="url" class="form-control aurora-extract-url" id="aurora-entity-url" '
                . 'placeholder="https://subsidiary.example.com" autocomplete="url">';
            echo '<button type="button" class="btn btn-outline-primary aurora-extract-btn">Detect &amp; Apply Colors</button>';
            echo '</div>';
            echo '<div class="form-hint">Retrieves brand colors from the entity website and fills the fields below. Click <strong>Save entity theme</strong> to persist.</div>';
            echo '<div class="small mt-2 d-none aurora-extract-status" role="status" aria-live="polite"></div>';
            echo '<div class="d-flex flex-wrap align-items-center gap-2 mt-2 d-none aurora-extract-swatches"></div>';
            echo '</div>';
        }

        echo '<div class="row g-3 mb-3">';
        echo '<div class="col-md-4">';
        echo '<label class="form-label" for="aurora-entity-palette">Default palette for this entity</label>';
        echo '<select class="form-select" id="aurora-entity-palette" name="palette"' . $disabledAttr . '>';
        echo '<option value=""' . ($rule['palette'] === '' ? ' selected' : '') . '>Inherit global default / Company Brand</option>';
        foreach ($palettes as $pid => $meta) {
            $sel = $rule['palette'] === $pid ? ' selected' : '';
            echo '<option value="' . $esc($pid) . '"' . $sel . '>' . $esc($meta['name']) . '</option>';
        }
        echo '</select>';
        echo '</div>';

        echo '<div class="col-md-4">';
        echo '<label class="form-label" for="aurora-entity-brand">Entity brand label (optional)</label>';
        echo '<input type="text" class="form-control" id="aurora-entity-brand" name="brand_name" maxlength="60" '
            . 'placeholder="e.g. Subsidiary B" value="' . $esc($rule['brand_name']) . '"' . $disabledAttr . '>';
        echo '</div>';

        echo '<div class="col-md-4">';
        echo '<label class="form-label" for="aurora-entity-base-mode">Surface mode (for Company Brand)</label>';
        echo '<select class="form-select" id="aurora-entity-base-mode" name="base_mode"' . $disabledAttr . '>';
        echo '<option value=""' . ($rule['base_mode'] === '' ? ' selected' : '') . '>Inherit global setting (' . $esc($config['company_base_mode']) . ')</option>';
        echo '<option value="dark"' . ($rule['base_mode'] === 'dark' ? ' selected' : '') . '>Dark surface</option>';
        echo '<option value="light"' . ($rule['base_mode'] === 'light' ? ' selected' : '') . '>Light surface</option>';
        echo '</select>';
        echo '</div>';
        echo '</div>';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch">';
        echo '<input class="form-check-input" type="checkbox" name="use_company_colors" value="1"'
            . ($rule['use_company_colors'] ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label">Tint the chosen palette with company / entity brand colors</span>';
        echo '</label>';
        echo '</div>';

        echo '<div class="mb-3">';
        echo '<label class="form-check form-switch mb-2">';
        echo '<input class="form-check-input aurora-tab-custom-toggle" type="checkbox" name="custom_colors_enabled" value="1" '
            . 'data-aurora-target-box="#aurora-entity-color-box"'
            . ($hasCustomColors ? ' checked' : '') . $disabledAttr . '>';
        echo '<span class="form-check-label fw-semibold">Override brand colors for this entity</span>';
        echo '</label>';

        $boxHidden = $hasCustomColors ? '' : ' d-none';
        echo '<div class="row g-3 mt-1' . $boxHidden . '" id="aurora-entity-color-box">';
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

        echo '</div>'; // .aurora-entity-custom-fields

        echo Html::hidden('entities_id', ['value' => $entityId]);
        if ($canEdit) {
            echo '<div class="mt-3">';
            echo '<button type="submit" name="save_aurora_entity" value="1" class="btn btn-primary">Save entity theme</button>';
            echo '</div>';
        }

        echo '</div>';
        Html::closeForm();
        echo '</div>';
    }
}
