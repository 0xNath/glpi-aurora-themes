<?php

/**
 * Aurora Themes for GLPI 11 & 12 — Validation for global config, ProfileTab, and EntityTab forms.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

final class ConfigForm
{
    /**
     * Validate and normalize submitted global configuration form values.
     *
     * @param array<string, mixed> $post
     * @param list<int>            $validProfileIds
     * @return array{values: array<string, string>, errors: list<string>}
     */
    public static function validate(array $post, array $validProfileIds): array
    {
        $errors = [];

        $rawCompanyName = is_string($post['company_name'] ?? null) ? trim($post['company_name']) : '';
        $companyName = preg_replace('/[\x00-\x1F\x7F]+/', '', $rawCompanyName) ?? '';
        if (mb_strlen($companyName) > 60) {
            $errors[] = 'Company brand name must be 60 characters or fewer.';
        }

        $baseMode = is_string($post['company_base_mode'] ?? null) ? trim($post['company_base_mode']) : 'dark';
        if (!in_array($baseMode, ['dark', 'light'], true)) {
            $errors[] = 'Company base mode must be either dark or light.';
            $baseMode = 'dark';
        }

        $requiredColors = [
            'company_primary'    => 'Company primary color',
            'company_secondary'  => 'Company secondary/link color',
            'company_sidebar_bg' => 'Company sidebar background color',
            'company_sidebar_fg' => 'Company sidebar text color',
        ];

        $validatedColors = [];
        foreach ($requiredColors as $field => $label) {
            $raw = is_string($post[$field] ?? null) ? strtolower(trim($post[$field])) : '';
            if (!ThemeResolver::isValidHex($raw)) {
                $errors[] = "{$label} must be a valid 6-digit hex color (e.g. #3b82f6).";
                $validatedColors[$field] = Settings::DEFAULTS[$field];
            } else {
                $validatedColors[$field] = $raw;
            }
        }

        $globalDefault = is_string($post['global_default_palette'] ?? null)
            ? trim($post['global_default_palette'])
            : '';
        if (!PaletteRegistry::isValid($globalDefault, true)) {
            $errors[] = 'Invalid global default palette selected.';
            $globalDefault = '';
        }

        $listSortEnabled = !empty($post['list_sort_enabled']) ? '1' : '0';
        $defaultListSort = is_string($post['default_list_sort'] ?? null)
            ? trim($post['default_list_sort'])
            : 'default';
        if (!array_key_exists($defaultListSort, Settings::LIST_SORT_MODES)) {
            $errors[] = 'Invalid default list sorting mode selected.';
            $defaultListSort = 'default';
        }
        $listSortMenus = '1';
        $listSortCards = '0';
        $listSortTables = '0';

        $validProfileSet = array_fill_keys($validProfileIds, true);
        $rawProfiles = is_array($post['profiles'] ?? null) ? $post['profiles'] : [];
        $profileRules = [];

        foreach ($rawProfiles as $pidKey => $row) {
            if (!is_numeric($pidKey) || !is_array($row)) {
                continue;
            }
            $pid = (int) $pidKey;
            if ($pid <= 0 || ($validProfileIds !== [] && !isset($validProfileSet[$pid]))) {
                continue;
            }

            $single = self::validateSingleProfileRule($row, "profile #{$pid}");
            foreach ($single['errors'] as $e) {
                $errors[] = $e;
            }
            if ($single['rule'] !== null) {
                $profileRules[$pid] = $single['rule'];
            }
        }

        ksort($profileRules);

        $encodedRules = json_encode($profileRules, JSON_UNESCAPED_SLASHES);
        if (!is_string($encodedRules)) {
            $encodedRules = '{}';
        }

        return [
            'values' => [
                'company_name'           => $companyName,
                'company_base_mode'      => $baseMode,
                'company_primary'        => $validatedColors['company_primary'],
                'company_secondary'      => $validatedColors['company_secondary'],
                'company_sidebar_bg'     => $validatedColors['company_sidebar_bg'],
                'company_sidebar_fg'     => $validatedColors['company_sidebar_fg'],
                'global_default_palette' => $globalDefault,
                'profile_rules'          => $encodedRules,
                'list_sort_enabled'      => $listSortEnabled,
                'default_list_sort'      => $defaultListSort,
                'list_sort_menus'        => $listSortMenus,
                'list_sort_cards'        => $listSortCards,
                'list_sort_tables'       => $listSortTables,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Validate a single profile rule (shared between global config page and ProfileTab).
     *
     * @param array<string, mixed> $row
     * @return array{
     *     rule: array{
     *         palette: string,
     *         use_company_colors: bool,
     *         primary: string,
     *         secondary: string,
     *         sidebar_bg: string,
     *         sidebar_fg: string
     *     }|null,
     *     errors: list<string>
     * }
     */
    public static function validateSingleProfileRule(array $row, string $contextLabel = 'profile'): array
    {
        $errors = [];

        $palette = is_string($row['palette'] ?? null) ? trim($row['palette']) : '';
        if (!PaletteRegistry::isValid($palette, true)) {
            $errors[] = "Invalid palette selected for {$contextLabel}.";
            $palette = '';
        }

        $useCompany = !empty($row['use_company_colors']);
        $customEnabled = !empty($row['custom_colors_enabled']);

        $colors = self::validateOptionalColors($row, $customEnabled, $contextLabel, $errors);

        if (
            $palette === ''
            && !$useCompany
            && $colors['primary'] === ''
            && $colors['secondary'] === ''
            && $colors['sidebar_bg'] === ''
            && $colors['sidebar_fg'] === ''
        ) {
            return ['rule' => null, 'errors' => $errors];
        }

        return [
            'rule' => [
                'palette'            => $palette,
                'use_company_colors' => $useCompany,
                'primary'            => $colors['primary'],
                'secondary'          => $colors['secondary'],
                'sidebar_bg'         => $colors['sidebar_bg'],
                'sidebar_fg'         => $colors['sidebar_fg'],
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Validate a single entity rule submitted from Administration > Entities > Aurora Themes.
     *
     * @param array<string, mixed> $row
     * @return array{
     *     rule: array{
     *         palette: string,
     *         brand_name: string,
     *         base_mode: ''|'dark'|'light',
     *         use_company_colors: bool,
     *         primary: string,
     *         secondary: string,
     *         sidebar_bg: string,
     *         sidebar_fg: string
     *     }|null,
     *     errors: list<string>
     * }
     */
    public static function validateSingleEntityRule(array $row, int $entityId): array
    {
        $errors = [];
        $label = "entity #{$entityId}";

        // Sub-entities can explicitly choose to inherit from their parent entity.
        $mode = is_string($row['entity_mode'] ?? null) ? trim($row['entity_mode']) : 'custom';
        if ($entityId > 0 && $mode === 'inherit') {
            return ['rule' => null, 'errors' => []];
        }

        $palette = is_string($row['palette'] ?? null) ? trim($row['palette']) : '';
        if (!PaletteRegistry::isValid($palette, true)) {
            $errors[] = "Invalid palette selected for {$label}.";
            $palette = '';
        }

        $rawBrandName = is_string($row['brand_name'] ?? null) ? trim($row['brand_name']) : '';
        $brandName = preg_replace('/[\x00-\x1F\x7F]+/', '', $rawBrandName) ?? '';
        if (mb_strlen($brandName) > 60) {
            $errors[] = 'Entity brand name must be 60 characters or fewer.';
        }

        $baseMode = is_string($row['base_mode'] ?? null) ? trim($row['base_mode']) : '';
        if (!in_array($baseMode, ['', 'dark', 'light'], true)) {
            $errors[] = "Invalid base surface mode for {$label}.";
            $baseMode = '';
        }

        $useCompany = !empty($row['use_company_colors']);
        $customEnabled = !empty($row['custom_colors_enabled']);
        $colors = self::validateOptionalColors($row, $customEnabled, $label, $errors);

        if (
            $palette === ''
            && $brandName === ''
            && $baseMode === ''
            && !$useCompany
            && $colors['primary'] === ''
            && $colors['secondary'] === ''
            && $colors['sidebar_bg'] === ''
            && $colors['sidebar_fg'] === ''
        ) {
            return ['rule' => null, 'errors' => $errors];
        }

        return [
            'rule' => [
                'palette'            => $palette,
                'brand_name'         => $brandName,
                'base_mode'          => $baseMode,
                'use_company_colors' => $useCompany,
                'primary'            => $colors['primary'],
                'secondary'          => $colors['secondary'],
                'sidebar_bg'         => $colors['sidebar_bg'],
                'sidebar_fg'         => $colors['sidebar_fg'],
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Validate a user's personal list sorting preference submitted from
     * My Settings > Aurora Themes or Administration > Users > <User> > Aurora Themes.
     *
     * @param array<string, mixed> $post
     * @return array{
     *     pref: array{enabled: bool, mode: string, menus: bool, cards: bool, tables: bool},
     *     errors: list<string>
     * }
     */
    public static function validateUserListSort(array $post): array
    {
        $errors = [];

        $enabled = !empty($post['enabled']);
        $mode = is_string($post['mode'] ?? null) ? trim($post['mode']) : '';
        if ($mode !== '' && !array_key_exists($mode, Settings::LIST_SORT_MODES)) {
            $errors[] = 'Invalid list sorting mode selected.';
            $mode = '';
        }

        $menus = true;
        $cards = false;
        $tables = false;

        return [
            'pref' => [
                'enabled' => $enabled,
                'mode'    => $mode,
                'menus'   => $menus,
                'cards'   => $cards,
                'tables'  => $tables,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Validate a user's personal custom theme submission from
     * My Settings > Aurora Themes or Administration > Users > <User> > Aurora Themes.
     *
     * @param array<string, mixed>      $post
     * @param array<string, mixed>|null $config
     * @return array{
     *     theme: array{
     *         enabled: bool,
     *         active: bool,
     *         name: string,
     *         base_palette: string,
     *         primary: string,
     *         secondary: string,
     *         sidebar_bg: string,
     *         sidebar_fg: string
     *     },
     *     errors: list<string>
     * }
     */
    public static function validateUserCustomTheme(array $post, ?array $config = null): array
    {
        $errors = [];

        $enabled = !empty($post['custom_theme_enabled']);
        $apply = !empty($post['custom_theme_apply']);

        $rawName = is_string($post['custom_theme_name'] ?? null) ? trim($post['custom_theme_name']) : '';
        $name = preg_replace('/[\x00-\x1F\x7F]+/', '', $rawName) ?? '';
        if (mb_strlen($name) > 60) {
            $errors[] = 'Custom theme name must be 60 characters or fewer.';
            $name = mb_substr($name, 0, 60);
        }

        $basePalette = is_string($post['custom_theme_base'] ?? null)
            ? PaletteRegistry::normalizeLegacyId(trim($post['custom_theme_base']))
            : 'aurora-mocha';
        if (!PaletteRegistry::isValid($basePalette, false)) {
            $errors[] = 'Invalid base palette selected for custom theme.';
            $basePalette = 'aurora-mocha';
        }

        $allBaseDefaults = PaletteRegistry::baseColorDefaults($config);
        $baseColors = $allBaseDefaults[$basePalette] ?? Settings::USER_CUSTOM_THEME_DEFAULTS;

        $colorFields = [
            'custom_primary'    => ['key' => 'primary',    'label' => 'Primary color'],
            'custom_secondary'  => ['key' => 'secondary',  'label' => 'Secondary / link color'],
            'custom_sidebar_bg' => ['key' => 'sidebar_bg', 'label' => 'Sidebar background color'],
            'custom_sidebar_fg' => ['key' => 'sidebar_fg', 'label' => 'Sidebar text color'],
        ];

        $validatedColors = [];
        foreach ($colorFields as $postKey => $meta) {
            $fallback = $baseColors[$meta['key']];
            $raw = is_string($post[$postKey] ?? null) ? strtolower(trim($post[$postKey])) : '';
            if ($enabled && !ThemeResolver::isValidHex($raw)) {
                $errors[] = "{$meta['label']} must be a valid 6-digit hex color (e.g. {$fallback}).";
                $validatedColors[$meta['key']] = $fallback;
            } else {
                $validatedColors[$meta['key']] = ThemeResolver::sanitizeHex($raw, $fallback);
            }
        }

        return [
            'theme' => [
                'enabled'      => $enabled,
                'active'       => $enabled && $apply,
                'name'         => $name,
                'base_palette' => $basePalette,
                'primary'      => $validatedColors['primary'],
                'secondary'    => $validatedColors['secondary'],
                'sidebar_bg'   => $validatedColors['sidebar_bg'],
                'sidebar_fg'   => $validatedColors['sidebar_fg'],
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $errors
     * @return array{primary: string, secondary: string, sidebar_bg: string, sidebar_fg: string}
     */
    private static function validateOptionalColors(array $row, bool $enabled, string $contextLabel, array &$errors): array
    {
        $out = [
            'primary'    => '',
            'secondary'  => '',
            'sidebar_bg' => '',
            'sidebar_fg' => '',
        ];

        if (!$enabled) {
            return $out;
        }

        foreach (array_keys($out) as $cKey) {
            $val = is_string($row[$cKey] ?? null) ? strtolower(trim($row[$cKey])) : '';
            if ($val === '') {
                continue;
            }
            if (!ThemeResolver::isValidHex($val)) {
                $errors[] = "Invalid hex color for {$contextLabel} ({$cKey}).";
                continue;
            }
            $out[$cKey] = $val;
        }

        return $out;
    }
}
