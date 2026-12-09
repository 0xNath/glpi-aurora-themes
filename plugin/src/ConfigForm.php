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

        $companyName = is_string($post['company_name'] ?? null) ? trim($post['company_name']) : '';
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
        $listSortMenus = array_key_exists('list_sort_submitted', $post)
            ? (!empty($post['list_sort_menus']) ? '1' : '0')
            : '1';
        $listSortCards = array_key_exists('list_sort_submitted', $post)
            ? (!empty($post['list_sort_cards']) ? '1' : '0')
            : '1';
        $listSortTables = array_key_exists('list_sort_submitted', $post)
            ? (!empty($post['list_sort_tables']) ? '1' : '0')
            : '1';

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

        $brandName = is_string($row['brand_name'] ?? null) ? trim($row['brand_name']) : '';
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

        $scopesSubmitted = array_key_exists('scopes_submitted', $post);
        $menus = $scopesSubmitted ? !empty($post['menus']) : true;
        $cards = $scopesSubmitted ? !empty($post['cards']) : true;
        $tables = $scopesSubmitted ? !empty($post['tables']) : true;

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
