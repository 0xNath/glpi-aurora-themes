<?php

/**
 * Aurora Themes for GLPI 11 & 12 — Plugin settings stored in GLPI's glpi_configs table.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

/**
 * Manages global company brand settings, per-profile rules, and per-entity rules
 * under GLPI's built-in Config storage (`context = 'plugin:aurorathemes'`).
 */
final class Settings
{
    public const CONTEXT = 'plugin:aurorathemes';
    public const USER_CONTEXT = 'plugin:aurorathemes:user';

    /** @var array<string, string> */
    public const LIST_SORT_MODES = [
        'default'       => 'GLPI Default (off)',
        'alpha_asc'     => 'Alphabetical (A -> Z)',
        'alpha_desc'    => 'Reverse (Z -> A)',
        'most_used'     => 'Most used first',
        'recently_used' => 'Recently used first',
    ];

    /**
     * Per-user list sorting defaults: disabled by default so users must opt in.
     *
     * @var array{enabled: bool, mode: string, menus: bool, cards: bool, tables: bool}
     */
    public const USER_LIST_SORT_DEFAULTS = [
        'enabled' => false,
        'mode'    => '',
        'menus'   => true,
        'cards'   => false,
        'tables'  => false,
    ];

    /**
     * Per-user custom theme defaults (disabled until opted into under My Settings > Aurora Themes).
     *
     * @var array{
     *     enabled: bool,
     *     active: bool,
     *     name: string,
     *     base_palette: string,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }
     */
    public const USER_CUSTOM_THEME_DEFAULTS = [
        'enabled'      => false,
        'active'       => false,
        'name'         => '',
        'base_palette' => 'aurora-mocha',
        'primary'      => '#cba6f7',
        'secondary'    => '#89b4fa',
        'sidebar_bg'   => '#141420',
        'sidebar_fg'   => '#e4e8fb',
    ];

    /** @var array<string, string> */
    public const DEFAULTS = [
        'company_name'           => '',
        'company_base_mode'      => 'dark',
        'company_primary'        => '#3b82f6',
        'company_secondary'      => '#6366f1',
        'company_sidebar_bg'     => '#111827',
        'company_sidebar_fg'     => '#f3f4f6',
        'global_default_palette'     => '',
        'profile_rules'              => '{}',
        'entity_rules'               => '{}',
        'list_sort_enabled'          => '0',
        'default_list_sort'          => 'default',
        'list_sort_menus'            => '1',
        'list_sort_cards'            => '0',
        'list_sort_tables'           => '0',
        'last_native_global_palette' => '',
        'last_aurora_global_palette' => '',
        'plugin_activated'           => '',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    private static bool $suspending = false;

    public static function reset(): void
    {
        self::$cache = null;
    }

    /**
     * Persist whether Aurora Themes has completed activation in this GLPI instance.
     */
    public static function setPluginActivated(bool $activated): bool
    {
        if (!class_exists(\Config::class)) {
            return false;
        }
        try {
            \Config::setConfigurationValues(self::CONTEXT, ['plugin_activated' => $activated ? '1' : '0']);
            self::reset();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    public static function raw(): array
    {
        if (self::$cache === null) {
            $stored = [];
            try {
                if (class_exists(\Config::class)) {
                    $stored = \Config::getConfigurationValues(self::CONTEXT, array_keys(self::DEFAULTS));
                }
            } catch (\Throwable) {
                // Fail open: use defaults if GLPI Config is unavailable.
            }

            $merged = self::DEFAULTS;
            foreach (self::DEFAULTS as $key => $default) {
                if (array_key_exists($key, $stored) && $stored[$key] !== null) {
                    $merged[$key] = (string) $stored[$key];
                }
            }
            self::$cache = $merged;
        }

        return self::$cache;
    }

    public static function get(string $key): string
    {
        $all = self::raw();
        return $all[$key] ?? (self::DEFAULTS[$key] ?? '');
    }

    /**
     * Return structured configuration ready for ThemeResolver and admin forms.
     *
     * @return array{
     *     company_name: string,
     *     company_base_mode: 'dark'|'light',
     *     company_primary: string,
     *     company_secondary: string,
     *     company_sidebar_bg: string,
     *     company_sidebar_fg: string,
     *     global_default_palette: string,
     *     profile_rules: array<int, array{
     *         palette: string,
     *         use_company_colors: bool,
     *         primary: string,
     *         secondary: string,
     *         sidebar_bg: string,
     *         sidebar_fg: string
     *     }>,
     *     entity_rules: array<int, array{
     *         palette: string,
     *         brand_name: string,
     *         base_mode: ''|'dark'|'light',
     *         use_company_colors: bool,
     *         primary: string,
     *         secondary: string,
     *         sidebar_bg: string,
     *         sidebar_fg: string
     *     }>,
     *     list_sort_enabled: bool,
     *     default_list_sort: string,
     *     list_sort_menus: bool,
     *     list_sort_cards: bool,
     *     list_sort_tables: bool
     * }
     */
    public static function structured(): array
    {
        $raw = self::raw();
        $baseMode = $raw['company_base_mode'] === 'light' ? 'light' : 'dark';
        $rawGlobal = PaletteRegistry::normalizeLegacyId($raw['global_default_palette']);
        $globalDefault = PaletteRegistry::isValid($rawGlobal, true)
            ? $rawGlobal
            : '';
        $defaultListSort = array_key_exists($raw['default_list_sort'], self::LIST_SORT_MODES)
            ? $raw['default_list_sort']
            : 'default';

        return [
            'company_name'           => trim($raw['company_name']),
            'company_base_mode'      => $baseMode,
            'company_primary'        => ThemeResolver::sanitizeHex($raw['company_primary'], self::DEFAULTS['company_primary']),
            'company_secondary'      => ThemeResolver::sanitizeHex($raw['company_secondary'], self::DEFAULTS['company_secondary']),
            'company_sidebar_bg'     => ThemeResolver::sanitizeHex($raw['company_sidebar_bg'], self::DEFAULTS['company_sidebar_bg']),
            'company_sidebar_fg'     => ThemeResolver::sanitizeHex($raw['company_sidebar_fg'], self::DEFAULTS['company_sidebar_fg']),
            'global_default_palette' => $globalDefault,
            'profile_rules'          => self::decodeProfileRules($raw['profile_rules']),
            'entity_rules'           => self::decodeEntityRules($raw['entity_rules']),
            'list_sort_enabled'      => $raw['list_sort_enabled'] === '1',
            'default_list_sort'      => $defaultListSort,
            'list_sort_menus'        => $raw['list_sort_menus'] !== '0',
            'list_sort_cards'        => false,
            'list_sort_tables'       => false,
        ];
    }

    /**
     * @return array<int, array{
     *     palette: string,
     *     use_company_colors: bool,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }>
     */
    public static function decodeProfileRules(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        $rules = [];
        foreach ($decoded as $profileId => $entry) {
            if (!is_numeric($profileId) || (int) $profileId <= 0 || !is_array($entry)) {
                continue;
            }
            $pid = (int) $profileId;
            $palette = is_string($entry['palette'] ?? null) ? PaletteRegistry::normalizeLegacyId($entry['palette']) : '';
            if (!PaletteRegistry::isValid($palette, true)) {
                $palette = '';
            }

            $useCompany = !empty($entry['use_company_colors']);
            $primary = ThemeResolver::optionalHex(is_string($entry['primary'] ?? null) ? $entry['primary'] : '');
            $secondary = ThemeResolver::optionalHex(is_string($entry['secondary'] ?? null) ? $entry['secondary'] : '');
            $sidebarBg = ThemeResolver::optionalHex(is_string($entry['sidebar_bg'] ?? null) ? $entry['sidebar_bg'] : '');
            $sidebarFg = ThemeResolver::optionalHex(is_string($entry['sidebar_fg'] ?? null) ? $entry['sidebar_fg'] : '');

            if (
                $palette === ''
                && !$useCompany
                && $primary === ''
                && $secondary === ''
                && $sidebarBg === ''
                && $sidebarFg === ''
            ) {
                continue;
            }

            $rules[$pid] = [
                'palette'            => $palette,
                'use_company_colors' => $useCompany,
                'primary'            => $primary,
                'secondary'          => $secondary,
                'sidebar_bg'         => $sidebarBg,
                'sidebar_fg'         => $sidebarFg,
            ];
        }

        ksort($rules);
        return $rules;
    }

    /**
     * @return array<int, array{
     *     palette: string,
     *     brand_name: string,
     *     base_mode: ''|'dark'|'light',
     *     use_company_colors: bool,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }>
     */
    public static function decodeEntityRules(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        $rules = [];
        foreach ($decoded as $entityId => $entry) {
            // Entity 0 is GLPI's Root Entity and is valid.
            if (!is_numeric($entityId) || (int) $entityId < 0 || !is_array($entry)) {
                continue;
            }
            $eid = (int) $entityId;
            $palette = is_string($entry['palette'] ?? null) ? PaletteRegistry::normalizeLegacyId($entry['palette']) : '';
            if (!PaletteRegistry::isValid($palette, true)) {
                $palette = '';
            }

            $brandName = is_string($entry['brand_name'] ?? null) ? mb_substr(trim($entry['brand_name']), 0, 60) : '';
            $rawMode = is_string($entry['base_mode'] ?? null) ? trim($entry['base_mode']) : '';
            $baseMode = in_array($rawMode, ['dark', 'light'], true) ? $rawMode : '';
            $useCompany = !empty($entry['use_company_colors']);
            $primary = ThemeResolver::optionalHex(is_string($entry['primary'] ?? null) ? $entry['primary'] : '');
            $secondary = ThemeResolver::optionalHex(is_string($entry['secondary'] ?? null) ? $entry['secondary'] : '');
            $sidebarBg = ThemeResolver::optionalHex(is_string($entry['sidebar_bg'] ?? null) ? $entry['sidebar_bg'] : '');
            $sidebarFg = ThemeResolver::optionalHex(is_string($entry['sidebar_fg'] ?? null) ? $entry['sidebar_fg'] : '');

            if (
                $palette === ''
                && $brandName === ''
                && $baseMode === ''
                && !$useCompany
                && $primary === ''
                && $secondary === ''
                && $sidebarBg === ''
                && $sidebarFg === ''
            ) {
                continue;
            }

            $rules[$eid] = [
                'palette'            => $palette,
                'brand_name'         => $brandName,
                'base_mode'          => $baseMode,
                'use_company_colors' => $useCompany,
                'primary'            => $primary,
                'secondary'          => $secondary,
                'sidebar_bg'         => $sidebarBg,
                'sidebar_fg'         => $sidebarFg,
            ];
        }

        ksort($rules);
        return $rules;
    }

    /**
     * Save or remove a single GLPI profile rule without modifying other profiles.
     *
     * @param array{
     *     palette: string,
     *     use_company_colors: bool,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }|null $rule
     */
    public static function saveProfileRule(int $profileId, ?array $rule): bool
    {
        if ($profileId <= 0 || !class_exists(\Config::class)) {
            return false;
        }

        $rules = self::structured()['profile_rules'];
        if ($rule === null) {
            unset($rules[$profileId]);
        } else {
            $rules[$profileId] = $rule;
        }
        ksort($rules);

        $encoded = json_encode($rules, JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return false;
        }

        \Config::setConfigurationValues(self::CONTEXT, ['profile_rules' => $encoded]);
        self::reset();
        return true;
    }

    /**
     * Save or remove a single GLPI entity rule without modifying other entities.
     * Passing null removes the entity's direct override so it inherits from its parent entity.
     *
     * @param array{
     *     palette: string,
     *     brand_name: string,
     *     base_mode: ''|'dark'|'light',
     *     use_company_colors: bool,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }|null $rule
     */
    public static function saveEntityRule(int $entityId, ?array $rule): bool
    {
        if ($entityId < 0 || !class_exists(\Config::class)) {
            return false;
        }

        $rules = self::structured()['entity_rules'];
        if ($rule === null) {
            unset($rules[$entityId]);
        } else {
            $rules[$entityId] = $rule;
        }
        ksort($rules);

        $encoded = json_encode($rules, JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return false;
        }

        \Config::setConfigurationValues(self::CONTEXT, ['entity_rules' => $encoded]);
        self::reset();
        return true;
    }

    /**
     * Return the active GLPI entity followed by its ancestor entity IDs (closest-first, ending at Root 0).
     *
     * @return list<int>
     */
    public static function activeEntityChain(): array
    {
        $activeId = isset($_SESSION['glpiactive_entity']) && is_numeric($_SESSION['glpiactive_entity'])
            ? (int) $_SESSION['glpiactive_entity']
            : 0;
        if ($activeId < 0) {
            $activeId = 0;
        }

        return self::entityChainFor($activeId);
    }

    /**
     * Return [$entityId, parentId, ..., 0] ordered closest-first.
     *
     * @return list<int>
     */
    public static function entityChainFor(int $entityId): array
    {
        if ($entityId < 0) {
            return [];
        }

        $chain = [$entityId];
        if ($entityId === 0) {
            return $chain;
        }

        try {
            if (function_exists('getAncestorsOf')) {
                $ancestors = \getAncestorsOf('glpi_entities', $entityId);
                if (is_array($ancestors) && $ancestors !== []) {
                    // getAncestorsOf returns root-first (0 -> ... -> parent); reverse to walk closest-first.
                    $ordered = array_reverse(array_values(array_map('intval', $ancestors)));
                    foreach ($ordered as $anc) {
                        if ($anc >= 0 && !in_array($anc, $chain, true)) {
                            $chain[] = $anc;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Fail open: keep active entity + Root fallback.
        }

        if (!in_array(0, $chain, true)) {
            $chain[] = 0;
        }

        return $chain;
    }

    /**
     * Decode a stored per-user list sorting JSON payload into a normalized array.
     *
     * @return array{enabled: bool, mode: string, menus: bool, cards: bool, tables: bool}
     */
    public static function decodeUserListSort(?string $json): array
    {
        $out = self::USER_LIST_SORT_DEFAULTS;
        if (!is_string($json) || trim($json) === '') {
            return $out;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $out;
        }

        $mode = is_string($decoded['mode'] ?? null) ? trim($decoded['mode']) : '';
        if ($mode !== '' && !array_key_exists($mode, self::LIST_SORT_MODES)) {
            $mode = '';
        }

        return [
            'enabled' => !empty($decoded['enabled']),
            'mode'    => $mode,
            'menus'   => array_key_exists('menus', $decoded) ? (bool) $decoded['menus'] : true,
            'cards'   => false,
            'tables'  => false,
        ];
    }

    /**
     * Read a GLPI user's personal list sorting preference from glpi_configs
     * (`context = 'plugin:aurorathemes:user'`, `name = 'u_<id>'`).
     *
     * @return array{enabled: bool, mode: string, menus: bool, cards: bool, tables: bool}
     */
    public static function userListSort(int $userId): array
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return self::USER_LIST_SORT_DEFAULTS;
        }

        try {
            $key = 'u_' . $userId;
            $stored = \Config::getConfigurationValues(self::USER_CONTEXT, [$key]);
            if (array_key_exists($key, $stored) && is_string($stored[$key])) {
                return self::decodeUserListSort($stored[$key]);
            }
        } catch (\Throwable) {
            // Fail open: disabled by default.
        }

        return self::USER_LIST_SORT_DEFAULTS;
    }

    /**
     * Persist a GLPI user's personal list sorting preference.
     *
     * @param array{enabled: bool, mode: string, menus: bool, cards: bool, tables: bool} $pref
     */
    public static function saveUserListSort(int $userId, array $pref): bool
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return false;
        }

        $mode = is_string($pref['mode'] ?? null) ? trim($pref['mode']) : '';
        if ($mode !== '' && !array_key_exists($mode, self::LIST_SORT_MODES)) {
            $mode = '';
        }

        $normalized = [
            'enabled' => !empty($pref['enabled']),
            'mode'    => $mode,
            'menus'   => array_key_exists('menus', $pref) ? (bool) $pref['menus'] : true,
            'cards'   => false,
            'tables'  => false,
        ];

        $encoded = json_encode($normalized, JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return false;
        }

        \Config::setConfigurationValues(self::USER_CONTEXT, ['u_' . $userId => $encoded]);
        return true;
    }

    /**
     * Display label for a user's personal custom theme.
     */
    public static function userCustomThemeLabel(?string $name = null): string
    {
        $clean = trim((string) $name);
        return $clean !== '' ? $clean : 'My Custom Theme';
    }

    /**
     * Decode a stored per-user custom theme JSON payload into a normalized structure.
     *
     * @param array<string, mixed>|null $config
     * @return array{
     *     enabled: bool,
     *     active: bool,
     *     name: string,
     *     base_palette: string,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }
     */
    public static function decodeUserCustomTheme(?string $json, ?array $config = null): array
    {
        $out = self::USER_CUSTOM_THEME_DEFAULTS;
        if (!is_string($json) || trim($json) === '') {
            return $out;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $out;
        }

        $basePalette = is_string($decoded['base_palette'] ?? null)
            ? PaletteRegistry::normalizeLegacyId(trim($decoded['base_palette']))
            : 'aurora-mocha';
        if (!PaletteRegistry::isValid($basePalette, false)) {
            $basePalette = 'aurora-mocha';
        }

        $allBaseDefaults = PaletteRegistry::baseColorDefaults($config);
        $baseColors = $allBaseDefaults[$basePalette] ?? self::USER_CUSTOM_THEME_DEFAULTS;

        $rawName = is_string($decoded['name'] ?? null) ? trim($decoded['name']) : '';
        $cleanName = preg_replace('/[\x00-\x1F\x7F]+/', '', $rawName) ?? '';
        if (mb_strlen($cleanName) > 60) {
            $cleanName = mb_substr($cleanName, 0, 60);
        }

        $enabled = !empty($decoded['enabled']);
        $active = $enabled && !empty($decoded['active']);

        return [
            'enabled'      => $enabled,
            'active'       => $active,
            'name'         => $cleanName,
            'base_palette' => $basePalette,
            'primary'      => ThemeResolver::sanitizeHex((string) ($decoded['primary'] ?? ''), $baseColors['primary']),
            'secondary'    => ThemeResolver::sanitizeHex((string) ($decoded['secondary'] ?? ''), $baseColors['secondary']),
            'sidebar_bg'   => ThemeResolver::sanitizeHex((string) ($decoded['sidebar_bg'] ?? ''), $baseColors['sidebar_bg']),
            'sidebar_fg'   => ThemeResolver::sanitizeHex((string) ($decoded['sidebar_fg'] ?? ''), $baseColors['sidebar_fg']),
        ];
    }

    /**
     * Read a GLPI user's personal custom theme from glpi_configs
     * (`context = 'plugin:aurorathemes:user'`, `name = 't_<id>'`).
     *
     * @return array{
     *     enabled: bool,
     *     active: bool,
     *     name: string,
     *     base_palette: string,
     *     primary: string,
     *     secondary: string,
     *     sidebar_bg: string,
     *     sidebar_fg: string
     * }
     */
    public static function userCustomTheme(int $userId, ?array $config = null): array
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return self::USER_CUSTOM_THEME_DEFAULTS;
        }

        try {
            $key = 't_' . $userId;
            $stored = \Config::getConfigurationValues(self::USER_CONTEXT, [$key]);
            if (array_key_exists($key, $stored) && is_string($stored[$key])) {
                return self::decodeUserCustomTheme($stored[$key], $config);
            }
        } catch (\Throwable) {
            // Fail open: disabled by default.
        }

        return self::USER_CUSTOM_THEME_DEFAULTS;
    }

    /**
     * Persist a GLPI user's personal custom theme under `t_<id>`.
     *
     * @param array{
     *     enabled?: bool,
     *     active?: bool,
     *     name?: string,
     *     base_palette?: string,
     *     primary?: string,
     *     secondary?: string,
     *     sidebar_bg?: string,
     *     sidebar_fg?: string
     * } $theme
     */
    public static function saveUserCustomTheme(int $userId, array $theme): bool
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return false;
        }

        $encodedInput = json_encode($theme, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encodedInput)) {
            return false;
        }
        $normalized = self::decodeUserCustomTheme($encodedInput);
        $encoded = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            return false;
        }

        \Config::setConfigurationValues(self::USER_CONTEXT, ['t_' . $userId => $encoded]);
        return true;
    }

    /**
     * Toggle whether an enabled personal custom theme is currently active for a user.
     */
    public static function setUserCustomThemeActive(int $userId, bool $active): bool
    {
        $current = self::userCustomTheme($userId);
        if ($active && !$current['enabled']) {
            return false;
        }
        if ($current['active'] === $active) {
            return true;
        }
        $current['active'] = $active;
        return self::saveUserCustomTheme($userId, $current);
    }

    /**
     * Resolve effective client-side list sorting configuration by combining global
     * admin settings and the user's personal preference.
     *
     * Both general config and user preference default to disabled; sorting is active
     * only when enabled in general config AND enabled in the user's preference.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $userPref
     * @return array{
     *     enabled: bool,
     *     globalEnabled: bool,
     *     userEnabled: bool,
     *     mode: string,
     *     defaultMode: string,
     *     scopes: array{menus: bool, cards: bool, tables: bool}
     * }
     */
    public static function resolveListSort(array $config, array $userPref): array
    {
        $globalEnabled = !empty($config['list_sort_enabled']);
        $userEnabled = !empty($userPref['enabled']);
        $effectiveEnabled = $globalEnabled && $userEnabled;

        $globalMode = is_string($config['default_list_sort'] ?? null)
            && array_key_exists($config['default_list_sort'], self::LIST_SORT_MODES)
            ? $config['default_list_sort']
            : 'default';

        $userMode = is_string($userPref['mode'] ?? null) ? trim($userPref['mode']) : '';
        if ($userMode !== '' && !array_key_exists($userMode, self::LIST_SORT_MODES)) {
            $userMode = '';
        }

        $effectiveMode = $effectiveEnabled
            ? ($userMode !== '' ? $userMode : $globalMode)
            : 'default';

        $globalMenus = array_key_exists('list_sort_menus', $config) ? (bool) $config['list_sort_menus'] : true;
        $userMenus = array_key_exists('menus', $userPref) ? (bool) $userPref['menus'] : true;

        return [
            'enabled'       => $effectiveEnabled,
            'globalEnabled' => $globalEnabled,
            'userEnabled'   => $userEnabled,
            'mode'          => $effectiveMode,
            'defaultMode'   => $globalMode,
            'scopes'        => [
                'menus'  => $effectiveEnabled && $globalMenus && $userMenus,
                'cards'  => false,
                'tables' => false,
            ],
        ];
    }

    /**
     * Validate and sanitize a native (non-Aurora) GLPI palette key.
     * Returns '' when empty, invalid, or an Aurora palette.
     */
    public static function normalizeNativePalette(string $palette): string
    {
        $trimmed = trim($palette);
        if ($trimmed === '' || PaletteRegistry::isAuroraPalette($trimmed)) {
            return '';
        }
        if (preg_match('/^[a-zA-Z0-9_-]{1,20}$/', $trimmed) !== 1) {
            return '';
        }

        return $trimmed;
    }

    /**
     * Pure state transition deciding what native GLPI palette to remember for a user
     * (or global GLPI config) when their palette changes from $oldPalette to $newPalette.
     */
    public static function computeNextNativePalette(
        string $currentSaved,
        string $oldPalette,
        string $newPalette
    ): string {
        $safeSaved = self::normalizeNativePalette($currentSaved);
        $oldTrimmed = trim($oldPalette);
        $newTrimmed = trim($newPalette);

        // User explicitly switched to a native GLPI palette -> remember this new native choice.
        if ($newTrimmed !== '' && !PaletteRegistry::isAuroraPalette($newTrimmed)) {
            return self::normalizeNativePalette($newTrimmed);
        }

        // User switched into an Aurora palette -> capture their previous native palette (if any).
        if (PaletteRegistry::isAuroraPalette($newTrimmed)) {
            if (!PaletteRegistry::isAuroraPalette($oldTrimmed)) {
                return self::normalizeNativePalette($oldTrimmed);
            }
            return $safeSaved;
        }

        // $newTrimmed === '': user cleared palette override to GLPI / profile default.
        // If they cleared from a native palette, remember '' (GLPI default); if clearing
        // from an Aurora palette (e.g. "Profile default"), preserve the earlier native backup.
        return PaletteRegistry::isAuroraPalette($oldTrimmed) ? $safeSaved : '';
    }

    /**
     * Pure state transition deciding what Aurora palette to remember for a user
     * (or global config) when they explicitly change their palette while Aurora is active.
     *
     * Selecting an Aurora palette saves it so deactivate/uninstall -> activate/reinstall
     * restores it. Explicitly selecting a native GLPI palette or resetting to default
     * clears the saved Aurora palette so reactivation respects that choice.
     */
    public static function computeNextAuroraPalette(string $newPalette): string
    {
        $normalized = PaletteRegistry::normalizeLegacyId($newPalette);
        return PaletteRegistry::isValid($normalized, false) ? $normalized : '';
    }

    /**
     * Pure restore decision used when Aurora Themes is deactivated or uninstalled.
     *
     * Returns null when the user's current DB palette is NOT an Aurora palette (do not touch it).
     * Otherwise returns ['palette' => ?string] where null restores GLPI's default inheritance.
     *
     * @return array{palette: ?string}|null
     */
    public static function computeRestoredPalette(string $currentDbPalette, string $savedNativePalette): ?array
    {
        if (!PaletteRegistry::isAuroraPalette($currentDbPalette)) {
            return null;
        }

        $safeNative = self::normalizeNativePalette($savedNativePalette);
        return ['palette' => $safeNative !== '' ? $safeNative : null];
    }

    /**
     * Pure resume decision used when Aurora Themes is reactivated or reinstalled.
     *
     * Returns null when the user has no saved Aurora palette to restore.
     * Otherwise returns the Aurora palette to re-apply plus the refreshed native backup
     * (capturing any native theme change the user made while the plugin was disabled).
     *
     * @return array{palette: string, native_backup: string}|null
     */
    public static function computeResumedPalette(
        string $currentDbPalette,
        string $savedAuroraPalette,
        string $savedNativePalette
    ): ?array {
        $aurora = PaletteRegistry::normalizeLegacyId($savedAuroraPalette);
        if (!PaletteRegistry::isValid($aurora, false)) {
            return null;
        }

        $nativeBackup = PaletteRegistry::isAuroraPalette($currentDbPalette)
            ? self::normalizeNativePalette($savedNativePalette)
            : self::normalizeNativePalette($currentDbPalette);

        return [
            'palette'       => $aurora,
            'native_backup' => $nativeBackup,
        ];
    }

    /**
     * Read a GLPI user's last remembered native GLPI palette (`context = 'plugin:aurorathemes:user'`, `name = 'p_<id>'`).
     */
    public static function userLastNativePalette(int $userId): string
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return '';
        }

        try {
            $key = 'p_' . $userId;
            $stored = \Config::getConfigurationValues(self::USER_CONTEXT, [$key]);
            if (array_key_exists($key, $stored) && is_string($stored[$key])) {
                return self::normalizeNativePalette($stored[$key]);
            }
        } catch (\Throwable) {
            // Fail open.
        }

        return '';
    }

    /**
     * Persist a GLPI user's last remembered native GLPI palette.
     */
    public static function saveUserLastNativePalette(int $userId, string $palette): bool
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return false;
        }

        try {
            $safe = self::normalizeNativePalette($palette);
            \Config::setConfigurationValues(self::USER_CONTEXT, ['p_' . $userId => $safe]);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Read a GLPI user's saved Aurora palette (`context = 'plugin:aurorathemes:user'`, `name = 'a_<id>'`).
     */
    public static function userSavedAuroraPalette(int $userId): string
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return '';
        }

        try {
            $key = 'a_' . $userId;
            $stored = \Config::getConfigurationValues(self::USER_CONTEXT, [$key]);
            if (array_key_exists($key, $stored) && is_string($stored[$key])) {
                $normalized = PaletteRegistry::normalizeLegacyId($stored[$key]);
                return PaletteRegistry::isValid($normalized, false) ? $normalized : '';
            }
        } catch (\Throwable) {
            // Fail open.
        }

        return '';
    }

    /**
     * Persist (or clear with '') a GLPI user's saved Aurora palette for reactivation/reinstall.
     */
    public static function saveUserAuroraPalette(int $userId, string $palette): bool
    {
        if ($userId <= 0 || !class_exists(\Config::class)) {
            return false;
        }

        try {
            $normalized = PaletteRegistry::normalizeLegacyId($palette);
            $safe = PaletteRegistry::isValid($normalized, false) ? $normalized : '';
            \Config::setConfigurationValues(self::USER_CONTEXT, ['a_' . $userId => $safe]);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Update a user's remembered native and Aurora palettes across an explicit palette change.
     */
    public static function recordUserPaletteTransition(int $userId, string $oldPalette, string $newPalette): void
    {
        if (self::$suspending || $userId <= 0) {
            return;
        }

        $currentNative = self::userLastNativePalette($userId);
        $nextNative = self::computeNextNativePalette($currentNative, $oldPalette, $newPalette);
        if ($nextNative !== $currentNative) {
            self::saveUserLastNativePalette($userId, $nextNative);
        }

        $currentAurora = self::userSavedAuroraPalette($userId);
        $nextAurora = self::computeNextAuroraPalette($newPalette);
        if ($nextAurora !== $currentAurora) {
            self::saveUserAuroraPalette($userId, $nextAurora);
        }
    }

    /**
     * Update GLPI's remembered global native and Aurora palettes across a core/palette change.
     */
    public static function recordGlobalPaletteTransition(string $oldPalette, string $newPalette): void
    {
        if (self::$suspending || !class_exists(\Config::class)) {
            return;
        }

        try {
            $updates = [];
            $currentNative = self::normalizeNativePalette(self::get('last_native_global_palette'));
            $nextNative = self::computeNextNativePalette($currentNative, $oldPalette, $newPalette);
            if ($nextNative !== $currentNative) {
                $updates['last_native_global_palette'] = $nextNative;
            }

            $currentAurora = PaletteRegistry::normalizeLegacyId(self::get('last_aurora_global_palette'));
            if (!PaletteRegistry::isValid($currentAurora, false)) {
                $currentAurora = '';
            }
            $nextAurora = self::computeNextAuroraPalette($newPalette);
            if ($nextAurora !== $currentAurora) {
                $updates['last_aurora_global_palette'] = $nextAurora;
            }

            if ($updates !== []) {
                \Config::setConfigurationValues(self::CONTEXT, $updates);
                self::reset();
            }
        } catch (\Throwable) {
            // Fail open.
        }
    }

    /**
     * Snapshot existing native GLPI palettes (per user and global core/palette) on plugin install
     * without overwriting any previously saved Aurora palette choices.
     */
    public static function snapshotExistingNativePalettes(): void
    {
        global $CFG_GLPI, $DB;

        try {
            if (class_exists(\Config::class)) {
                $globalPalette = is_array($CFG_GLPI ?? null) && is_string($CFG_GLPI['palette'] ?? null)
                    ? $CFG_GLPI['palette']
                    : '';
                if ($globalPalette === '') {
                    $coreCfg = \Config::getConfigurationValues('core', ['palette']);
                    $globalPalette = is_string($coreCfg['palette'] ?? null) ? $coreCfg['palette'] : '';
                }
                $safeGlobal = self::normalizeNativePalette($globalPalette);
                if ($safeGlobal !== '') {
                    \Config::setConfigurationValues(self::CONTEXT, ['last_native_global_palette' => $safeGlobal]);
                    self::reset();
                }
            }

            if (isset($DB) && method_exists($DB, 'request') && class_exists(\Config::class)) {
                $iterator = $DB->request([
                    'SELECT' => ['id', 'palette'],
                    'FROM'   => 'glpi_users',
                    'WHERE'  => [
                        'NOT' => ['palette' => null],
                    ],
                ]);
                $toStore = [];
                foreach ($iterator as $row) {
                    $uid = (int) ($row['id'] ?? 0);
                    $pal = is_string($row['palette'] ?? null) ? $row['palette'] : '';
                    $safe = self::normalizeNativePalette($pal);
                    if ($uid > 0 && $safe !== '') {
                        $toStore['p_' . $uid] = $safe;
                    }
                }
                if ($toStore !== []) {
                    \Config::setConfigurationValues(self::USER_CONTEXT, $toStore);
                }
            }
        } catch (\Throwable) {
            // Fail open: never block plugin installation.
        }
    }

    /**
     * Suspend Aurora Themes on plugin deactivate or uninstall:
     * 1. Save each affected user's (and global core/palette's) current Aurora palette so
     *    reactivation or reinstallation restores it automatically.
     * 2. Restore every affected user's `glpi_users.palette`, global `core/palette`, and
     *    active `$_SESSION['glpipalette']` back to their last native GLPI theme.
     *
     * Idempotent: running uninstall after deactivate preserves previously saved Aurora choices.
     *
     * @return array{users_restored: int, global_restored: bool}
     */
    public static function suspendAuroraPalettes(): array
    {
        global $CFG_GLPI, $DB;

        $usersRestored = 0;
        $globalRestored = false;
        $restoredGlobalPalette = '';

        self::$suspending = true;
        try {
            // 1. Save & restore global core/palette if it currently points to an Aurora palette.
            if (class_exists(\Config::class)) {
                $coreCfg = \Config::getConfigurationValues('core', ['palette']);
                $currentGlobal = is_string($coreCfg['palette'] ?? null) ? trim($coreCfg['palette']) : '';
                $savedGlobal = self::normalizeNativePalette(self::get('last_native_global_palette'));

                if (PaletteRegistry::isAuroraPalette($currentGlobal)) {
                    $normalizedAurora = PaletteRegistry::normalizeLegacyId($currentGlobal);
                    if (PaletteRegistry::isValid($normalizedAurora, false)) {
                        \Config::setConfigurationValues(self::CONTEXT, ['last_aurora_global_palette' => $normalizedAurora]);
                        self::reset();
                    }
                    $restoredGlobalPalette = $savedGlobal !== '' ? $savedGlobal : 'auror';
                    \Config::setConfigurationValues('core', ['palette' => $restoredGlobalPalette]);
                    if (is_array($CFG_GLPI ?? null)) {
                        $CFG_GLPI['palette'] = $restoredGlobalPalette;
                    }
                    $globalRestored = true;
                } else {
                    $restoredGlobalPalette = $currentGlobal !== '' ? $currentGlobal : 'auror';
                }
            }

            // 2. Load all remembered per-user native palettes in one query.
            $savedNativeByUser = [];
            if (class_exists(\Config::class)) {
                $allUserCfg = \Config::getConfigurationValues(self::USER_CONTEXT);
                foreach ($allUserCfg as $key => $val) {
                    if (is_string($key) && str_starts_with($key, 'p_') && is_string($val)) {
                        $uid = (int) substr($key, 2);
                        if ($uid > 0) {
                            $savedNativeByUser[$uid] = self::normalizeNativePalette($val);
                        }
                    }
                }
            }

            // 3. Save current Aurora palette (`a_<uid>`) and restore native palette for every Aurora user.
            $restoredPerUser = [];
            $auroraToRemember = [];
            if (isset($DB) && method_exists($DB, 'request') && method_exists($DB, 'update')) {
                $iterator = $DB->request([
                    'SELECT' => ['id', 'palette'],
                    'FROM'   => 'glpi_users',
                    'WHERE'  => [
                        'palette' => ['LIKE', 'aurora-%'],
                    ],
                ]);
                foreach ($iterator as $row) {
                    $uid = (int) ($row['id'] ?? 0);
                    $cur = is_string($row['palette'] ?? null) ? $row['palette'] : '';
                    if ($uid <= 0) {
                        continue;
                    }
                    $decision = self::computeRestoredPalette($cur, $savedNativeByUser[$uid] ?? '');
                    if ($decision === null) {
                        continue;
                    }
                    $normalizedAurora = PaletteRegistry::normalizeLegacyId($cur);
                    if (PaletteRegistry::isValid($normalizedAurora, false)) {
                        $auroraToRemember['a_' . $uid] = $normalizedAurora;
                    }
                    $DB->update('glpi_users', ['palette' => $decision['palette']], ['id' => $uid]);
                    $restoredPerUser[$uid] = $decision['palette'] ?? '';
                    $usersRestored++;
                }
            }

            if ($auroraToRemember !== [] && class_exists(\Config::class)) {
                \Config::setConfigurationValues(self::USER_CONTEXT, $auroraToRemember);
            }

            // 4. Immediately update the active web session if it currently holds an Aurora palette.
            $sessionPalette = is_string($_SESSION['glpipalette'] ?? null) ? $_SESSION['glpipalette'] : '';
            if (PaletteRegistry::isAuroraPalette($sessionPalette)) {
                $loginUid = class_exists(\Session::class) ? (int) \Session::getLoginUserID() : 0;
                $userRestored = $restoredPerUser[$loginUid] ?? ($savedNativeByUser[$loginUid] ?? '');
                $_SESSION['glpipalette'] = $userRestored !== ''
                    ? $userRestored
                    : ($restoredGlobalPalette !== '' ? $restoredGlobalPalette : 'auror');
            }
        } catch (\Throwable) {
            // Fail open: never block plugin deactivation or uninstallation.
        } finally {
            self::$suspending = false;
        }

        return [
            'users_restored'  => $usersRestored,
            'global_restored' => $globalRestored,
        ];
    }

    /**
     * Backward-compatible alias for suspendAuroraPalettes().
     *
     * @return array{users_restored: int, global_restored: bool}
     */
    public static function restoreNativePalettesOnUninstall(): array
    {
        return self::suspendAuroraPalettes();
    }

    /**
     * Resume saved Aurora Themes preferences on plugin reactivate or reinstall:
     * 1. Refreshes each user's (and global) native palette backup if changed while disabled.
     * 2. Re-applies each user's saved Aurora palette (`a_<uid>`) and global `last_aurora_global_palette`.
     * 3. Updates the active admin session (`$_SESSION['glpipalette']`) immediately.
     *
     * @return array{users_resumed: int, global_resumed: bool}
     */
    public static function resumeAuroraPalettes(): array
    {
        global $CFG_GLPI, $DB;

        $usersResumed = 0;
        $globalResumed = false;
        $resumedGlobalPalette = '';

        try {
            // 1. Resume global core/palette if an Aurora global palette was previously active.
            if (class_exists(\Config::class)) {
                $savedGlobalAurora = PaletteRegistry::normalizeLegacyId(self::get('last_aurora_global_palette'));
                if (PaletteRegistry::isValid($savedGlobalAurora, false)) {
                    $coreCfg = \Config::getConfigurationValues('core', ['palette']);
                    $currentGlobal = is_string($coreCfg['palette'] ?? null) ? trim($coreCfg['palette']) : '';
                    if (!PaletteRegistry::isAuroraPalette($currentGlobal)) {
                        $safeNative = self::normalizeNativePalette($currentGlobal);
                        if ($safeNative !== '') {
                            \Config::setConfigurationValues(self::CONTEXT, ['last_native_global_palette' => $safeNative]);
                            self::reset();
                        }
                    }
                    \Config::setConfigurationValues('core', ['palette' => $savedGlobalAurora]);
                    if (is_array($CFG_GLPI ?? null)) {
                        $CFG_GLPI['palette'] = $savedGlobalAurora;
                    }
                    $resumedGlobalPalette = $savedGlobalAurora;
                    $globalResumed = true;
                }
            }

            // 2. Load saved Aurora (`a_<uid>`) and native (`p_<uid>`) preferences in one query.
            $savedAuroraByUser = [];
            $savedNativeByUser = [];
            if (class_exists(\Config::class)) {
                $allUserCfg = \Config::getConfigurationValues(self::USER_CONTEXT);
                foreach ($allUserCfg as $key => $val) {
                    if (!is_string($key) || !is_string($val)) {
                        continue;
                    }
                    if (str_starts_with($key, 'a_')) {
                        $uid = (int) substr($key, 2);
                        $norm = PaletteRegistry::normalizeLegacyId($val);
                        if ($uid > 0 && PaletteRegistry::isValid($norm, false)) {
                            $savedAuroraByUser[$uid] = $norm;
                        }
                    } elseif (str_starts_with($key, 'p_')) {
                        $uid = (int) substr($key, 2);
                        if ($uid > 0) {
                            $savedNativeByUser[$uid] = self::normalizeNativePalette($val);
                        }
                    }
                }
            }

            // 3. Re-apply saved Aurora palette for each user (preserving updated native backup).
            $resumedPerUser = [];
            $nativeUpdates = [];
            if ($savedAuroraByUser !== [] && isset($DB) && method_exists($DB, 'request') && method_exists($DB, 'update')) {
                $iterator = $DB->request([
                    'SELECT' => ['id', 'palette'],
                    'FROM'   => 'glpi_users',
                    'WHERE'  => [
                        'id' => array_keys($savedAuroraByUser),
                    ],
                ]);
                foreach ($iterator as $row) {
                    $uid = (int) ($row['id'] ?? 0);
                    if ($uid <= 0 || !isset($savedAuroraByUser[$uid])) {
                        continue;
                    }
                    $cur = is_string($row['palette'] ?? null) ? $row['palette'] : '';
                    $decision = self::computeResumedPalette(
                        $cur,
                        $savedAuroraByUser[$uid],
                        $savedNativeByUser[$uid] ?? ''
                    );
                    if ($decision === null) {
                        continue;
                    }
                    if ($decision['native_backup'] !== ($savedNativeByUser[$uid] ?? '')) {
                        $nativeUpdates['p_' . $uid] = $decision['native_backup'];
                    }
                    if ($cur !== $decision['palette']) {
                        $DB->update('glpi_users', ['palette' => $decision['palette']], ['id' => $uid]);
                        $usersResumed++;
                    }
                    $resumedPerUser[$uid] = $decision['palette'];
                }
            }

            if ($nativeUpdates !== [] && class_exists(\Config::class)) {
                \Config::setConfigurationValues(self::USER_CONTEXT, $nativeUpdates);
            }

            // 4. Immediately update active admin session if their palette was resumed.
            $loginUid = class_exists(\Session::class) ? (int) \Session::getLoginUserID() : 0;
            if ($loginUid > 0 && isset($resumedPerUser[$loginUid])) {
                $_SESSION['glpipalette'] = $resumedPerUser[$loginUid];
            } elseif ($resumedGlobalPalette !== '' && $loginUid > 0 && self::userExplicitPalette($loginUid) === '') {
                $_SESSION['glpipalette'] = $resumedGlobalPalette;
            }
        } catch (\Throwable) {
            // Fail open: never block plugin activation.
        }

        return [
            'users_resumed'  => $usersResumed,
            'global_resumed' => $globalResumed,
        ];
    }

    /**
     * Read the logged-in user's explicit personal palette from glpi_users.palette.
     *
     * Unlike $_SESSION['glpipalette'] (which falls back to GLPI's global default when
     * the user never picked a palette), glpi_users.palette is NULL/empty when no
     * personal override is set, allowing profile/entity/company defaults to take effect.
     */
    public static function userExplicitPalette(int $userId): string
    {
        if ($userId <= 0 || !class_exists(\User::class)) {
            return '';
        }

        try {
            $user = new \User();
            if (!$user->getFromDB($userId)) {
                return '';
            }
            $palette = $user->fields['palette'] ?? null;
            return is_string($palette) ? trim($palette) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Display label for the dynamic Company / Entity Brand palette.
     */
    public static function companyPaletteLabel(?string $companyName = null): string
    {
        $name = trim($companyName ?? self::get('company_name'));
        return $name !== '' ? $name . ' Brand' : 'Company Brand';
    }

    /**
     * Web-relative base URL for Aurora Themes assets and endpoints (GLPI 11 & 12 safe).
     *
     * In both GLPI 11 and GLPI 12, RequestRouterTrait routes `/plugins/aurorathemes/*`
     * across all `GLPI_PLUGINS_DIRECTORIES` (including out-of-tree marketplace directories
     * such as `/var/lib/GLPI/marketplace`). By contrast, GLPI's legacy web-dir helper was
     * removed in GLPI 12 and breaks on GLPI 11 when `GLPI_MARKETPLACE_DIR` lies outside
     * `GLPI_ROOT` or when `$full = false` omits `$CFG_GLPI['root_doc']`.
     */
    public static function pluginWebDir(?string $rootDocOverride = null): string
    {
        if ($rootDocOverride !== null) {
            $rawRootDoc = $rootDocOverride;
        } else {
            global $CFG_GLPI;
            $rawRootDoc = is_array($CFG_GLPI ?? null) && is_string($CFG_GLPI['root_doc'] ?? null)
                ? $CFG_GLPI['root_doc']
                : '';
        }

        $rootDoc = rtrim(trim($rawRootDoc), '/');

        return $rootDoc . '/plugins/aurorathemes';
    }
}
