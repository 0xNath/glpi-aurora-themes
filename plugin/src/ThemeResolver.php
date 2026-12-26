<?php

/**
 * Aurora Themes for GLPI 11 & 12 — Deterministic theme, entity, and company color resolver.
 *
 * Precedence order:
 * 1. Explicit user preference (`glpi_users.palette`) — ALWAYS wins.
 * 2. Active GLPI profile rule (`profile_rules[profileId]`).
 * 3. Active GLPI entity rule (`entity_rules`, inheriting from the nearest configured parent entity).
 * 4. Global company/plugin default palette (`global_default_palette`).
 * 5. GLPI built-in default (no override).
 *
 * Note: When an entity defines brand colors, those colors automatically become the effective
 * brand palette for that entity (including when a profile uses `use_company_colors` or a user
 * picks `aurora-company`).
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

final class ThemeResolver
{
    public static function isValidHex(string $value): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', trim($value));
    }

    public static function sanitizeHex(string $value, string $fallback): string
    {
        $trimmed = strtolower(trim($value));
        return self::isValidHex($trimmed) ? $trimmed : strtolower($fallback);
    }

    public static function optionalHex(string $value): string
    {
        $trimmed = strtolower(trim($value));
        return self::isValidHex($trimmed) ? $trimmed : '';
    }

    /**
     * Convert `#rrggbb` into `r, g, b` for Tabler/Bootstrap `-rgb` CSS tokens.
     */
    public static function hexToRgb(string $hex): ?string
    {
        $trimmed = trim($hex);
        if (!self::isValidHex($trimmed)) {
            return null;
        }
        $r = hexdec(substr($trimmed, 1, 2));
        $g = hexdec(substr($trimmed, 3, 2));
        $b = hexdec(substr($trimmed, 5, 2));
        return "{$r}, {$g}, {$b}";
    }

    /**
     * Pick accessible foreground text (`#ffffff` or `#111827`) for a background hex color
     * using WCAG 2.1 relative luminance.
     */
    public static function contrastForeground(string $hex): string
    {
        $trimmed = trim($hex);
        if (!self::isValidHex($trimmed)) {
            return '#ffffff';
        }

        $channels = [
            hexdec(substr($trimmed, 1, 2)) / 255.0,
            hexdec(substr($trimmed, 3, 2)) / 255.0,
            hexdec(substr($trimmed, 5, 2)) / 255.0,
        ];

        $linear = array_map(static function (float $c): float {
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $channels);

        $luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
        $contrastDark = ($luminance + 0.05) / 0.06033;
        $contrastWhite = 1.05 / ($luminance + 0.05);
        return $contrastDark >= $contrastWhite ? '#111827' : '#ffffff';
    }

    /**
     * Build strictly validated CSS custom properties for a set of brand colors.
     *
     * @param array{
     *     primary?: string,
     *     secondary?: string,
     *     sidebar_bg?: string,
     *     sidebar_fg?: string
     * } $colors
     * @return array<string, string>
     */
    public static function buildColorVars(array $colors): array
    {
        $vars = [];

        $primary = self::optionalHex((string) ($colors['primary'] ?? ''));
        if ($primary !== '') {
            $rgb = self::hexToRgb($primary);
            $vars['--tblr-primary'] = $primary;
            $vars['--bs-primary'] = $primary;
            if ($rgb !== null) {
                $vars['--tblr-primary-rgb'] = $rgb;
                $vars['--bs-primary-rgb'] = $rgb;
                $vars['--tblr-primary-lt'] = "rgba({$rgb}, 0.15)";
                $vars['--glpi-mainmenu-active-bg'] = "rgba({$rgb}, 0.18)";
                $vars['--aurora-glow'] = "rgba({$rgb}, 0.24)";
                $vars['--glpi-form-header-bg'] = "rgba({$rgb}, 0.12)";
                $vars['--glpi-form-header-border-color'] = "rgba({$rgb}, 0.28)";
                $vars['--aurora-hover-bg'] = "rgba({$rgb}, 0.13)";
                $vars['--tblr-table-hover-bg'] = "rgba({$rgb}, 0.11)";
            }
            $vars['--tblr-primary-fg'] = self::contrastForeground($primary);
            $vars['--glpi-mainmenu-active-fg'] = $primary;
            $vars['--glpi-form-header-fg'] = $primary;
            $vars['--glpi-tabs-active-border-color'] = $primary;
            $vars['--glpi-illustrations-gradient-3'] = $primary;
        }

        $secondary = self::optionalHex((string) ($colors['secondary'] ?? ''));
        if ($secondary !== '') {
            $rgb = self::hexToRgb($secondary);
            $vars['--tblr-link-color'] = $secondary;
            $vars['--bs-link-color'] = $secondary;
            $vars['--tblr-link-hover-color'] = $secondary;
            $vars['--bs-link-hover-color'] = $secondary;
            if ($rgb !== null) {
                $vars['--tblr-link-color-rgb'] = $rgb;
                $vars['--glpi-badge-bg'] = "rgba({$rgb}, 0.18)";
            }
            $vars['--glpi-badge-fg'] = $secondary;
            $vars['--glpi-illustrations-gradient-2'] = $secondary;
        }

        $sidebarBg = self::optionalHex((string) ($colors['sidebar_bg'] ?? ''));
        if ($sidebarBg !== '') {
            $vars['--glpi-mainmenu-bg'] = $sidebarBg;
            $vars['--glpi-helpdesk-header'] = $sidebarBg;
            $vars['--aurora-scrollbar-track'] = $sidebarBg;
        }

        $sidebarFg = self::optionalHex((string) ($colors['sidebar_fg'] ?? ''));
        $effectiveSidebarFg = '';
        if ($sidebarFg !== '') {
            $effectiveSidebarFg = $sidebarFg;
        } elseif ($sidebarBg !== '') {
            $effectiveSidebarFg = self::contrastForeground($sidebarBg);
        }
        if ($effectiveSidebarFg !== '') {
            $vars['--glpi-mainmenu-fg'] = $effectiveSidebarFg;
            $fgRgb = self::hexToRgb($effectiveSidebarFg);
            if ($fgRgb !== null) {
                $vars['--glpi-mainmenu-fg-muted'] = "rgba({$fgRgb}, 0.78)";
            }
        }

        return $vars;
    }

    /**
     * Build CSS custom properties for the Company Brand palette from structured config.
     *
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    public static function companyVars(array $config): array
    {
        return self::buildColorVars([
            'primary'    => (string) ($config['company_primary'] ?? Settings::DEFAULTS['company_primary']),
            'secondary'  => (string) ($config['company_secondary'] ?? Settings::DEFAULTS['company_secondary']),
            'sidebar_bg' => (string) ($config['company_sidebar_bg'] ?? Settings::DEFAULTS['company_sidebar_bg']),
            'sidebar_fg' => (string) ($config['company_sidebar_fg'] ?? Settings::DEFAULTS['company_sidebar_fg']),
        ]);
    }

    /**
     * Walk an entity chain (`[activeEntityId, parentId, ..., 0]`) and return the nearest
     * configured entity rule along with the matched entity ID.
     *
     * @param list<int>                  $entityChain
     * @param array<int, array<string, mixed>> $entityRules
     * @return array{entity_id: int, rule: array<string, mixed>}|null
     */
    public static function resolveEntityRule(array $entityChain, array $entityRules): ?array
    {
        foreach ($entityChain as $eid) {
            if (!is_int($eid) || $eid < 0) {
                continue;
            }
            if (isset($entityRules[$eid]) && is_array($entityRules[$eid])) {
                return [
                    'entity_id' => $eid,
                    'rule'      => $entityRules[$eid],
                ];
            }
        }
        return null;
    }

    /**
     * Compute the effective theme and fallback context default for a user, active profile,
     * active entity ancestry chain, and optional per-user custom theme.
     *
     * @param array<string, mixed>      $config
     * @param list<int>                 $entityChain     Closest-first entity IDs (`[activeEntityId, parentId, ..., 0]`)
     * @param array<string, mixed>|null $userCustomTheme Optional per-user custom theme (`Settings::userCustomTheme()`).
     * @return array{
     *     source: 'user_custom'|'user'|'profile'|'entity'|'global'|'none',
     *     palette: string,
     *     selected_id: string,
     *     dark: bool,
     *     company_mode: 'dark'|'light',
     *     company_label: string,
     *     matched_entity_id: ?int,
     *     css_vars: array<string, string>,
     *     company_vars: array<string, string>,
     *     user_custom: ?array{
     *         enabled: bool,
     *         active: bool,
     *         id: string,
     *         name: string,
     *         base_palette: string,
     *         dark: bool,
     *         swatches: array{0: string, 1: string, 2: string, 3: string},
     *         css_vars: array<string, string>
     *     },
     *     profile_default: array{
     *         source: 'profile'|'entity'|'global'|'none',
     *         palette: string,
     *         dark: bool,
     *         label: string,
     *         css_vars: array<string, string>
     *     }
     * }
     */
    public static function resolve(
        string $userExplicitPalette,
        int $profileId,
        array $config,
        array $entityChain = [],
        ?array $userCustomTheme = null
    ): array {
        $userExplicitPalette = PaletteRegistry::normalizeLegacyId(trim($userExplicitPalette));
        $globalCompanyMode = ($config['company_base_mode'] ?? 'dark') === 'light' ? 'light' : 'dark';
        $globalCompanyLabel = Settings::companyPaletteLabel(
            is_string($config['company_name'] ?? null) ? $config['company_name'] : ''
        );
        $globalCompanyVars = self::companyVars($config);
        $globalDefault = is_string($config['global_default_palette'] ?? null)
            ? trim($config['global_default_palette'])
            : '';
        if (!PaletteRegistry::isValid($globalDefault, true)) {
            $globalDefault = '';
        }

        // Resolve nearest entity rule (if any) to compute entity-adapted brand colors and fallback palette.
        $entityRules = is_array($config['entity_rules'] ?? null) ? $config['entity_rules'] : [];
        $matchedEntity = self::resolveEntityRule($entityChain, $entityRules);
        $entityRule = $matchedEntity['rule'] ?? null;
        $matchedEntityId = $matchedEntity['entity_id'] ?? null;

        $effectiveBrandMode = $globalCompanyMode;
        $effectiveBrandLabel = $globalCompanyLabel;
        $effectiveBrandVars = $globalCompanyVars;
        $entityPalette = '';
        $entityCustomVars = [];

        if ($entityRule !== null) {
            $eMode = is_string($entityRule['base_mode'] ?? null) ? trim($entityRule['base_mode']) : '';
            if (in_array($eMode, ['dark', 'light'], true)) {
                $effectiveBrandMode = $eMode;
            }

            $eBrandName = is_string($entityRule['brand_name'] ?? null) ? trim($entityRule['brand_name']) : '';
            if ($eBrandName !== '') {
                $effectiveBrandLabel = Settings::companyPaletteLabel($eBrandName);
            }

            $entityCustomVars = self::buildColorVars([
                'primary'    => (string) ($entityRule['primary'] ?? ''),
                'secondary'  => (string) ($entityRule['secondary'] ?? ''),
                'sidebar_bg' => (string) ($entityRule['sidebar_bg'] ?? ''),
                'sidebar_fg' => (string) ($entityRule['sidebar_fg'] ?? ''),
            ]);
            if ($entityCustomVars !== []) {
                $effectiveBrandVars = array_merge($globalCompanyVars, $entityCustomVars);
            }

            $rawEntityPalette = is_string($entityRule['palette'] ?? null) ? trim($entityRule['palette']) : '';
            if (PaletteRegistry::isValid($rawEntityPalette, true)) {
                $entityPalette = $rawEntityPalette;
            }
        }

        $effectiveBrandDark = $effectiveBrandMode === 'dark';

        // Compute the non-user default: Profile > Entity > Global > None.
        $profileRules = is_array($config['profile_rules'] ?? null) ? $config['profile_rules'] : [];
        $profileRule = ($profileId > 0 && isset($profileRules[$profileId]) && is_array($profileRules[$profileId]))
            ? $profileRules[$profileId]
            : null;

        $contextDefault = [
            'source'   => 'none',
            'palette'  => '',
            'dark'     => false,
            'label'    => 'GLPI Default',
            'css_vars' => [],
        ];

        if ($profileRule !== null) {
            $rulePalette = is_string($profileRule['palette'] ?? null) ? trim($profileRule['palette']) : '';
            if (!PaletteRegistry::isValid($rulePalette, true)) {
                $rulePalette = '';
            }
            $useCompany = !empty($profileRule['use_company_colors']);
            $profileCustomVars = self::buildColorVars([
                'primary'    => (string) ($profileRule['primary'] ?? ''),
                'secondary'  => (string) ($profileRule['secondary'] ?? ''),
                'sidebar_bg' => (string) ($profileRule['sidebar_bg'] ?? ''),
                'sidebar_fg' => (string) ($profileRule['sidebar_fg'] ?? ''),
            ]);
            $hasProfileCustom = $profileCustomVars !== [];

            $effectivePalette = $rulePalette;
            $entityUseCompany = $entityRule !== null && !empty($entityRule['use_company_colors']);
            if ($effectivePalette === '') {
                if ($entityPalette !== '') {
                    $effectivePalette = $entityPalette;
                } elseif ($globalDefault !== '') {
                    $effectivePalette = $globalDefault;
                } elseif ($useCompany || $hasProfileCustom || $entityCustomVars !== [] || $entityUseCompany) {
                    $effectivePalette = PaletteRegistry::COMPANY_PALETTE_ID;
                }
            }

            if ($effectivePalette !== '') {
                $mergedVars = [];
                if ($effectivePalette === PaletteRegistry::COMPANY_PALETTE_ID || $useCompany) {
                    $mergedVars = $effectiveBrandVars;
                } elseif ($rulePalette === '' && $entityUseCompany) {
                    $mergedVars = $effectiveBrandVars;
                } elseif ($rulePalette === '' && $entityCustomVars !== []) {
                    $mergedVars = $entityCustomVars;
                }
                if ($hasProfileCustom) {
                    $mergedVars = array_merge($mergedVars, $profileCustomVars);
                }

                $contextDefault = [
                    'source'   => 'profile',
                    'palette'  => $effectivePalette,
                    'dark'     => self::isPaletteDark($effectivePalette, $effectiveBrandDark),
                    'label'    => self::paletteDisplayName($effectivePalette, $effectiveBrandLabel),
                    'css_vars' => $mergedVars,
                ];
            }
        } elseif ($entityRule !== null) {
            $useCompany = !empty($entityRule['use_company_colors']);
            $effectivePalette = $entityPalette;
            if ($effectivePalette === '') {
                if ($entityCustomVars !== [] || $useCompany) {
                    $effectivePalette = $globalDefault !== '' ? $globalDefault : PaletteRegistry::COMPANY_PALETTE_ID;
                } elseif ($globalDefault !== '') {
                    $effectivePalette = $globalDefault;
                }
            }

            if ($effectivePalette !== '') {
                $mergedVars = [];
                if ($effectivePalette === PaletteRegistry::COMPANY_PALETTE_ID || $useCompany) {
                    $mergedVars = $effectiveBrandVars;
                } elseif ($entityCustomVars !== []) {
                    $mergedVars = $entityCustomVars;
                }

                $contextDefault = [
                    'source'   => 'entity',
                    'palette'  => $effectivePalette,
                    'dark'     => self::isPaletteDark($effectivePalette, $effectiveBrandDark),
                    'label'    => self::paletteDisplayName($effectivePalette, $effectiveBrandLabel),
                    'css_vars' => $mergedVars,
                ];
            }
        } elseif ($globalDefault !== '') {
            $contextDefault = [
                'source'   => 'global',
                'palette'  => $globalDefault,
                'dark'     => self::isPaletteDark($globalDefault, $effectiveBrandDark),
                'label'    => self::paletteDisplayName($globalDefault, $effectiveBrandLabel),
                'css_vars' => $globalDefault === PaletteRegistry::COMPANY_PALETTE_ID ? $effectiveBrandVars : [],
            ];
        }

        $userCustomPayload = null;
        if (is_array($userCustomTheme) && !empty($userCustomTheme['enabled'])) {
            $rawBase = is_string($userCustomTheme['base_palette'] ?? null)
                ? PaletteRegistry::normalizeLegacyId(trim($userCustomTheme['base_palette']))
                : 'aurora-mocha';
            $customBase = PaletteRegistry::isValid($rawBase, false) ? $rawBase : 'aurora-mocha';

            $allBaseDefaults = PaletteRegistry::baseColorDefaults($config);
            $baseColors = $allBaseDefaults[$customBase] ?? Settings::USER_CUSTOM_THEME_DEFAULTS;

            $cPrimary = self::sanitizeHex((string) ($userCustomTheme['primary'] ?? ''), $baseColors['primary']);
            $cSecondary = self::sanitizeHex((string) ($userCustomTheme['secondary'] ?? ''), $baseColors['secondary']);
            $cSidebarBg = self::sanitizeHex((string) ($userCustomTheme['sidebar_bg'] ?? ''), $baseColors['sidebar_bg']);
            $cSidebarFg = self::sanitizeHex((string) ($userCustomTheme['sidebar_fg'] ?? ''), $baseColors['sidebar_fg']);

            $customVars = self::buildColorVars([
                'primary'    => $cPrimary,
                'secondary'  => $cSecondary,
                'sidebar_bg' => $cSidebarBg,
                'sidebar_fg' => $cSidebarFg,
            ]);
            if ($customBase === PaletteRegistry::COMPANY_PALETTE_ID) {
                $customVars = array_merge($effectiveBrandVars, $customVars);
            }

            $customDark = self::isPaletteDark($customBase, $effectiveBrandDark);
            $customBody = $customDark ? '#1c1d2c' : '#f4f6fa';
            $customLabel = Settings::userCustomThemeLabel(
                is_string($userCustomTheme['name'] ?? null) ? $userCustomTheme['name'] : ''
            );

            $userCustomPayload = [
                'enabled'      => true,
                'active'       => !empty($userCustomTheme['active']),
                'id'           => PaletteRegistry::CUSTOM_PALETTE_ID,
                'name'         => $customLabel,
                'base_palette' => $customBase,
                'dark'         => $customDark,
                'swatches'     => [$cSidebarBg, $customBody, $cPrimary, $cSecondary],
                'css_vars'     => $customVars,
            ];

            if ($userCustomPayload['active']) {
                return [
                    'source'            => 'user_custom',
                    'palette'           => $customBase,
                    'selected_id'       => PaletteRegistry::CUSTOM_PALETTE_ID,
                    'dark'              => $customDark,
                    'company_mode'      => $effectiveBrandMode,
                    'company_label'     => $effectiveBrandLabel,
                    'matched_entity_id' => $matchedEntityId,
                    'css_vars'          => $customVars,
                    'company_vars'      => $effectiveBrandVars,
                    'user_custom'       => $userCustomPayload,
                    'profile_default'   => $contextDefault,
                ];
            }
        }

        // Explicit user preference ALWAYS overrides profile, entity, and global rules.
        $userChoice = trim($userExplicitPalette);
        if ($userChoice !== '') {
            return [
                'source'            => 'user',
                'palette'           => $userChoice,
                'selected_id'       => $userChoice,
                'dark'              => self::isPaletteDark($userChoice, $effectiveBrandDark),
                'company_mode'      => $effectiveBrandMode,
                'company_label'     => $effectiveBrandLabel,
                'matched_entity_id' => $matchedEntityId,
                'css_vars'          => $userChoice === PaletteRegistry::COMPANY_PALETTE_ID ? $effectiveBrandVars : [],
                'company_vars'      => $effectiveBrandVars,
                'user_custom'       => $userCustomPayload,
                'profile_default'   => $contextDefault,
            ];
        }

        return [
            'source'            => $contextDefault['source'],
            'palette'           => $contextDefault['palette'],
            'selected_id'       => '',
            'dark'              => $contextDefault['dark'],
            'company_mode'      => $effectiveBrandMode,
            'company_label'     => $effectiveBrandLabel,
            'matched_entity_id' => $matchedEntityId,
            'css_vars'          => $contextDefault['css_vars'],
            'company_vars'      => $effectiveBrandVars,
            'user_custom'       => $userCustomPayload,
            'profile_default'   => $contextDefault,
        ];
    }

    /**
     * Render a native GLPI 11/12 SCSS palette file for `aurora-company` using the
     * configured company brand colors and base mode.
     *
     * @param array<string, mixed> $config
     */
    public static function renderCompanyScss(array $config): string
    {
        $mode = ($config['company_base_mode'] ?? 'dark') === 'light' ? 'light' : 'dark';
        $isDark = $mode === 'dark';
        $primary = self::sanitizeHex((string) ($config['company_primary'] ?? ''), Settings::DEFAULTS['company_primary']);
        $secondary = self::sanitizeHex((string) ($config['company_secondary'] ?? ''), Settings::DEFAULTS['company_secondary']);
        $sidebarBg = self::sanitizeHex((string) ($config['company_sidebar_bg'] ?? ''), Settings::DEFAULTS['company_sidebar_bg']);
        $sidebarFg = self::sanitizeHex((string) ($config['company_sidebar_fg'] ?? ''), Settings::DEFAULTS['company_sidebar_fg']);

        $primaryRgb = self::hexToRgb($primary) ?? '59, 130, 246';
        $secondaryRgb = self::hexToRgb($secondary) ?? '99, 102, 241';
        $sidebarFgRgb = self::hexToRgb($sidebarFg) ?? ($isDark ? '241, 245, 249' : '30, 41, 59');
        $primaryFg = self::contrastForeground($primary);

        $rawLabel = Settings::companyPaletteLabel(
            is_string($config['company_name'] ?? null) ? $config['company_name'] : ''
        );
        $themeLabel = trim((string) preg_replace('/[\/*\x00-\x1F\x7F]+/', ' ', $rawLabel));
        if ($themeLabel === '') {
            $themeLabel = 'Company Brand';
        }
        $header = "/* theme-name: {$themeLabel} */\n"
            . "// Aurora Themes: Company Brand (" . ($isDark ? 'Dark' : 'Light') . ") for GLPI 11 & 12\n"
            . "// Auto-generated from Aurora Themes plugin configuration.\n";
        if ($isDark) {
            $header .= "\$is-dark: true;\n";
        }

        $surfaceBlock = self::companySurfaceBlock($isDark, $primary, $primaryRgb);
        $bodySwatch = $isDark ? '#111827' : '#f4f6fa';

        return <<<SCSS
{$header}
:root[data-glpi-theme="aurora-company"] {
  --glpi-palette-color-1: {$sidebarBg};
  --glpi-palette-color-2: {$bodySwatch};
  --glpi-palette-color-3: {$primary};
  --glpi-palette-color-4: {$secondary};

{$surfaceBlock}

  --tblr-primary: {$primary};
  --bs-primary: {$primary};
  --tblr-primary-rgb: {$primaryRgb};
  --bs-primary-rgb: {$primaryRgb};
  --tblr-primary-fg: {$primaryFg};
  --tblr-primary-lt: rgba({$primaryRgb}, 0.15);
  --tblr-link-color: {$secondary};
  --bs-link-color: {$secondary};
  --tblr-link-color-rgb: {$secondaryRgb};
  --tblr-link-hover-color: {$primary};
  --bs-link-hover-color: {$primary};

  --glpi-mainmenu-bg: {$sidebarBg};
  --glpi-mainmenu-fg: {$sidebarFg};
  --glpi-mainmenu-fg-muted: rgba({$sidebarFgRgb}, 0.78);
  --glpi-mainmenu-active-bg: rgba({$primaryRgb}, 0.18);
  --glpi-mainmenu-active-fg: {$primary};
  --glpi-badge-bg: rgba({$primaryRgb}, 0.2);
  --glpi-badge-fg: {$primary};
  --glpi-helpdesk-header: {$sidebarBg};
  --glpi-illustrations-gradient-2: {$secondary};
  --glpi-illustrations-gradient-3: {$primary};

  --aurora-glow: rgba({$primaryRgb}, 0.24);
  --aurora-scrollbar-track: {$sidebarBg};
}

SCSS;
    }

    /**
     * Render runtime CSS delivered in `<head>` via `ajax/theme_css.php` so Company Brand
     * colors, light/dark surface tokens, and non-user defaults paint on the very first frame
     * with zero flash of a stale or fallback palette (zero FOUC).
     *
     * @param array<string, mixed> $resolved
     */
    public static function renderRuntimeCss(array $resolved, ?string $palettesDir = null): string
    {
        $companyMode = ($resolved['company_mode'] ?? 'dark') === 'light' ? 'light' : 'dark';
        $isCompanyDark = $companyMode === 'dark';
        $companyVars = is_array($resolved['company_vars'] ?? null) ? $resolved['company_vars'] : [];
        $cssVars = is_array($resolved['css_vars'] ?? null) ? $resolved['css_vars'] : [];
        $palette = is_string($resolved['palette'] ?? null) ? trim($resolved['palette']) : '';
        $source = is_string($resolved['source'] ?? null) ? trim($resolved['source']) : 'none';

        // Build the unscoped aurora-company rule strictly from global/entity $companyVars
        // (never profile or user_custom overrides) and deduplicate every CSS property.
        $primary = self::sanitizeHex(
            (string) ($companyVars['--tblr-primary'] ?? ''),
            Settings::DEFAULTS['company_primary']
        );
        $secondary = self::sanitizeHex(
            (string) ($companyVars['--tblr-link-color'] ?? ''),
            Settings::DEFAULTS['company_secondary']
        );
        $sidebarBg = self::sanitizeHex(
            (string) ($companyVars['--glpi-mainmenu-bg'] ?? ''),
            Settings::DEFAULTS['company_sidebar_bg']
        );
        $sidebarFg = self::sanitizeHex(
            (string) ($companyVars['--glpi-mainmenu-fg'] ?? ''),
            Settings::DEFAULTS['company_sidebar_fg']
        );

        $primaryRgb = self::hexToRgb($primary) ?? '59, 130, 246';
        $secondaryRgb = self::hexToRgb($secondary) ?? '99, 102, 241';
        $sidebarFgRgb = self::hexToRgb($sidebarFg) ?? ($isCompanyDark ? '241, 245, 249' : '30, 41, 59');
        $primaryFg = self::contrastForeground($primary);
        $bodySwatch = $isCompanyDark ? '#111827' : '#f4f6fa';

        $brandMap = [];
        $brandSchemeLine = $isCompanyDark ? 'color-scheme: dark;' : 'color-scheme: light;';
        $parseDecls = static function (string $block) use (&$brandSchemeLine): array {
            $map = [];
            foreach (preg_split('/\R/', $block) ?: [] as $line) {
                $trimmed = trim($line);
                if (preg_match('/^(color-scheme\s*:\s*(?:dark|light))\s*;$/', $trimmed, $m) === 1) {
                    $brandSchemeLine = $m[1] . ';';
                } elseif (preg_match('/^(--[a-z0-9-]+)\s*:\s*([^;]+)\s*;$/', $trimmed, $m) === 1) {
                    $prop = $m[1];
                    $val = trim($m[2]);
                    if (self::isSafeCssDeclaration($prop, $val)) {
                        $map[$prop] = $val;
                    }
                }
            }
            return $map;
        };

        $surfaceMap = $parseDecls(self::companySurfaceBlock($isCompanyDark, $primary, $primaryRgb));
        $brandMap = array_merge($surfaceMap, [
            '--glpi-palette-color-1'         => $sidebarBg,
            '--glpi-palette-color-2'         => $bodySwatch,
            '--glpi-palette-color-3'         => $primary,
            '--glpi-palette-color-4'         => $secondary,
            '--tblr-primary'                 => $primary,
            '--bs-primary'                   => $primary,
            '--tblr-primary-rgb'             => $primaryRgb,
            '--bs-primary-rgb'               => $primaryRgb,
            '--tblr-primary-fg'              => $primaryFg,
            '--tblr-primary-lt'              => "rgba({$primaryRgb}, 0.15)",
            '--tblr-link-color'              => $secondary,
            '--bs-link-color'                => $secondary,
            '--tblr-link-color-rgb'          => $secondaryRgb,
            '--tblr-link-hover-color'        => $primary,
            '--bs-link-hover-color'          => $primary,
            '--glpi-mainmenu-bg'             => $sidebarBg,
            '--glpi-mainmenu-fg'             => $sidebarFg,
            '--glpi-mainmenu-fg-muted'       => "rgba({$sidebarFgRgb}, 0.78)",
            '--glpi-mainmenu-active-bg'      => "rgba({$primaryRgb}, 0.18)",
            '--glpi-mainmenu-active-fg'      => $primary,
            '--glpi-badge-bg'                => "rgba({$primaryRgb}, 0.2)",
            '--glpi-badge-fg'                => $primary,
            '--glpi-helpdesk-header'         => $sidebarBg,
            '--glpi-illustrations-gradient-2' => $secondary,
            '--glpi-illustrations-gradient-3' => $primary,
            '--aurora-glow'                  => "rgba({$primaryRgb}, 0.24)",
            '--aurora-scrollbar-track'       => $sidebarBg,
        ]);

        foreach ($companyVars as $prop => $val) {
            if (!is_string($prop) || !is_string($val)) {
                continue;
            }
            $cleanVal = trim($val);
            if (!self::isSafeCssDeclaration($prop, $cleanVal)) {
                continue;
            }
            if (in_array($prop, ['--tblr-link-hover-color', '--bs-link-hover-color', '--glpi-badge-fg', '--glpi-badge-bg'], true)) {
                continue;
            }
            $brandMap[$prop] = $cleanVal;
        }

        $formatDeclMap = static function (array $map, ?string $scheme = null): string {
            $lines = [];
            if ($scheme !== null && $scheme !== '') {
                $lines[] = "  {$scheme}";
            }
            foreach ($map as $prop => $val) {
                $lines[] = "  {$prop}: {$val};";
            }
            return implode("\n", $lines);
        };

        $companyBrandDecls = $formatDeclMap($brandMap, $brandSchemeLine);

        $out = "/* Aurora Themes runtime palette CSS */\n";
        $out .= "html:root[data-glpi-theme=\"aurora-company\"] {\n{$companyBrandDecls}\n}\n";

        $safeVarMap = [];
        foreach ($cssVars as $prop => $val) {
            if (!is_string($prop) || !is_string($val)) {
                continue;
            }
            $cleanVal = trim($val);
            if (self::isSafeCssDeclaration($prop, $cleanVal)) {
                $safeVarMap[$prop] = $cleanVal;
            }
        }

        if ($source === 'user_custom' && $palette !== '' && PaletteRegistry::isValid($palette, false)) {
            if ($safeVarMap !== []) {
                $overrideCss = $formatDeclMap($safeVarMap);
                $out .= "\nhtml:root[data-glpi-theme=\"{$palette}\"]:not([data-aurora-hydrated]) {\n{$overrideCss}\n}\n";
            }

            if ($palette === PaletteRegistry::COMPANY_PALETTE_ID) {
                $preHydratedBody = $formatDeclMap(array_merge($brandMap, $safeVarMap), $brandSchemeLine);
            } else {
                $staticBlock = self::extractStaticPaletteBlock($palette, $palettesDir);
                $staticScheme = str_contains($staticBlock, 'color-scheme: light;')
                    ? 'color-scheme: light;'
                    : (str_contains($staticBlock, 'color-scheme: dark;') ? 'color-scheme: dark;' : null);
                $staticMap = $parseDecls($staticBlock);
                $preHydratedBody = $formatDeclMap(array_merge($staticMap, $safeVarMap), $staticScheme);
            }
            if ($preHydratedBody !== '') {
                $out .= "\nhtml:root:not([data-aurora-hydrated]) {\n{$preHydratedBody}\n}\n";
            }
        } else {
            if (
                $palette !== ''
                && $source !== 'user'
                && PaletteRegistry::isValid($palette, false)
                && $safeVarMap !== []
            ) {
                $out .= "\nhtml:root[data-glpi-theme=\"{$palette}\"]:not([data-aurora-hydrated]) {\n"
                    . $formatDeclMap($safeVarMap)
                    . "\n}\n";
            }

            // Emit pre-hydration rules for non-user defaults (global, profile, entity) so
            // the exact palette renders on first paint before footer JS hydrates <html>.
            if ($palette !== '' && $source !== 'user' && PaletteRegistry::isValid($palette, false)) {
                if ($palette === PaletteRegistry::COMPANY_PALETTE_ID) {
                    $preHydratedBody = $formatDeclMap(array_merge($brandMap, $safeVarMap), $brandSchemeLine);
                    $out .= "\nhtml:root:not([data-aurora-hydrated]) {\n{$preHydratedBody}\n}\n";
                } else {
                    $staticBlock = self::extractStaticPaletteBlock($palette, $palettesDir);
                    $staticScheme = str_contains($staticBlock, 'color-scheme: light;')
                        ? 'color-scheme: light;'
                        : (str_contains($staticBlock, 'color-scheme: dark;') ? 'color-scheme: dark;' : null);
                    $staticMap = $parseDecls($staticBlock);
                    $combinedMap = array_merge($staticMap, $safeVarMap);
                    if ($combinedMap !== []) {
                        $out .= "\nhtml:root:not([data-aurora-hydrated]) {\n"
                            . $formatDeclMap($combinedMap, $staticScheme)
                            . "\n}\n";
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Compute a deterministic cache-busting hash for the resolved runtime stylesheet URL.
     *
     * @param array<string, mixed> $resolved
     */
    public static function runtimeCssHash(array $resolved): string
    {
        $payload = json_encode([
            'v'            => defined('PLUGIN_AURORATHEMES_VERSION') ? (string) PLUGIN_AURORATHEMES_VERSION : 'dev',
            'source'       => (string) ($resolved['source'] ?? 'none'),
            'palette'      => (string) ($resolved['palette'] ?? ''),
            'company_mode' => (string) ($resolved['company_mode'] ?? 'dark'),
            'css_vars'     => is_array($resolved['css_vars'] ?? null) ? $resolved['css_vars'] : [],
            'company_vars' => is_array($resolved['company_vars'] ?? null) ? $resolved['company_vars'] : [],
        ]);

        return substr(hash('sha256', is_string($payload) ? $payload : ''), 0, 12);
    }

    private static function companySurfaceBlock(bool $isDark, string $primary, string $primaryRgb): string
    {
        if ($isDark) {
            return <<<SCSS
  color-scheme: dark;
  --tblr-dark: #111827;
  --tblr-light: #f1f5f9;
  --tblr-gray-50: #1e293b;
  --tblr-gray-100: #111827;
  --tblr-gray-200: #182234;
  --tblr-gray-300: #1f2b3f;
  --tblr-gray-400: #2d3a50;
  --tblr-gray-500: #475569;
  --tblr-gray-600: #94a3b8;
  --tblr-gray-700: #b6c3d6;
  --tblr-gray-800: #d8e1ee;
  --tblr-gray-900: #f1f5f9;
  --tblr-body-bg: #111827;
  --tblr-body-bg-rgb: 17, 24, 39;
  --tblr-body-color: #f1f5f9;
  --tblr-body-color-rgb: 241, 245, 249;
  --tblr-heading-color: #ffffff;
  --tblr-secondary: #c5d1e3;
  --tblr-secondary-rgb: 197, 209, 227;
  --tblr-secondary-fg: #111827;
  --tblr-secondary-color: #c5d1e3;
  --tblr-tertiary: #aebcd1;
  --tblr-muted: #aebcd1;
  --tblr-muted-rgb: 174, 188, 209;
  --tblr-bg-surface: #1c2434;
  --tblr-bg-surface-secondary: #151c29;
  --tblr-bg-surface-tertiary: #263146;
  --tblr-bg-surface-dark: #0b1120;
  --tblr-card-bg: #1c2434;
  --tblr-modal-bg: #1c2434;
  --tblr-dropdown-bg: #202a3d;
  --tblr-dropdown-link-color: #f1f5f9;
  --tblr-dropdown-link-hover-bg: #2b374f;
  --tblr-dropdown-link-hover-color: #ffffff;
  --tblr-border-color: #334155;
  --tblr-border-color-translucent: rgba(241, 245, 249, 0.13);
  --tblr-input-bg: #111827;
  --tblr-input-border-color: #475569;
  --tblr-input-disabled-bg: #0f172a;
  --tblr-table-bg: transparent;
  --tblr-table-color: #f1f5f9;
  --tblr-table-striped-bg: rgba(51, 65, 85, 0.35);
  --tblr-table-hover-bg: rgba({$primaryRgb}, 0.12);
  --tblr-table-border-color: #2d3a50;
  --tblr-badge-bg: #2b374f;
  --tblr-badge-color: #f1f5f9;
  --tblr-success: #34d399;
  --tblr-success-rgb: 52, 211, 153;
  --tblr-info: #38bdf8;
  --tblr-info-rgb: 56, 189, 248;
  --tblr-warning: #fbbf24;
  --tblr-warning-rgb: 251, 191, 36;
  --tblr-code-color: #93c5fd;
  --tblr-danger: #f87171;
  --tblr-danger-rgb: 248, 113, 113;
  --glpi-search-bg: #111827;
  --glpi-search-fg: #f1f5f9;
  --glpi-search-border-color: #475569;
  --glpi-tabs-bg: #151c29;
  --glpi-tabs-fg: #c5d1e3;
  --glpi-tabs-border-color: #334155;
  --glpi-tabs-active-bg: #263146;
  --glpi-tabs-active-fg: #ffffff;
  --glpi-itil-secondary-bg: #151c29;
  --glpi-timeline-itil-content-bg: #1b2d28;
  --glpi-timeline-itil-content-fg: #c6f6d5;
  --glpi-timeline-fup-bg: #202a3d;
  --glpi-timeline-fup-fg: #f1f5f9;
  --glpi-timeline-fup-border-color: #334155;
  --glpi-timeline-task-bg: #2e2618;
  --glpi-timeline-task-fg: #fef08a;
  --glpi-timeline-solution-bg: #1a2d3d;
  --glpi-timeline-solution-fg: #bae6fd;
  --glpi-timeline-document-bg: #183029;
  --glpi-timeline-document-fg: #99f6e4;
  --glpi-timeline-badge-bg: rgba(241, 245, 249, 0.12);
  --glpi-timeline-badge-fg: #f1f5f9;
  --glpi-helpdesk-tiles-section-bg: #111827;
  --glpi-helpdesk-tabs-section-bg: #0f172a;
  --aurora-surface-elevated: #243045;
  --aurora-th-bg: #171f2e;
  --aurora-th-fg: #d4deed;
  --aurora-icon-fg: #cbd5e1;
  --aurora-hover-bg: rgba({$primaryRgb}, 0.14);
  --aurora-card-shadow: 0 4px 20px rgba(7, 10, 18, 0.4);
  --aurora-scrollbar-thumb: #475569;
  --glpi-illustrations-gradient-1: #1f2937;
SCSS;
        }

        return <<<SCSS
  color-scheme: light;
  --tblr-dark: #1e293b;
  --tblr-light: #f8fafc;
  --tblr-gray-50: #f8fafc;
  --tblr-gray-100: #f1f5f9;
  --tblr-gray-200: #e2e8f0;
  --tblr-gray-300: #cbd5e1;
  --tblr-gray-400: #94a3b8;
  --tblr-gray-500: #64748b;
  --tblr-gray-600: #475569;
  --tblr-gray-700: #334155;
  --tblr-gray-800: #1e293b;
  --tblr-gray-900: #0f172a;
  --tblr-body-bg: #f4f6fa;
  --tblr-body-bg-rgb: 244, 246, 250;
  --tblr-body-color: #1e293b;
  --tblr-body-color-rgb: 30, 41, 59;
  --tblr-heading-color: #0f172a;
  --tblr-secondary: #475569;
  --tblr-secondary-rgb: 71, 85, 105;
  --tblr-secondary-fg: #ffffff;
  --tblr-secondary-color: #475569;
  --tblr-tertiary: #526074;
  --tblr-muted: #526074;
  --tblr-muted-rgb: 82, 96, 116;
  --tblr-bg-surface: #ffffff;
  --tblr-bg-surface-secondary: #eef2f7;
  --tblr-bg-surface-tertiary: #e2e8f0;
  --tblr-bg-surface-dark: #cbd5e1;
  --tblr-card-bg: #ffffff;
  --tblr-modal-bg: #ffffff;
  --tblr-dropdown-bg: #ffffff;
  --tblr-dropdown-link-color: #1e293b;
  --tblr-dropdown-link-hover-bg: #eef2f7;
  --tblr-dropdown-link-hover-color: {$primary};
  --tblr-border-color: #d1d5db;
  --tblr-border-color-translucent: rgba(30, 41, 59, 0.12);
  --tblr-input-bg: #ffffff;
  --tblr-input-border-color: #cbd5e1;
  --tblr-input-disabled-bg: #eef2f7;
  --tblr-table-bg: transparent;
  --tblr-table-color: #1e293b;
  --tblr-table-striped-bg: rgba(238, 242, 247, 0.65);
  --tblr-table-hover-bg: rgba({$primaryRgb}, 0.07);
  --tblr-table-border-color: #e5e7eb;
  --tblr-badge-bg: #e2e8f0;
  --tblr-badge-color: #1e293b;
  --tblr-success: #15803d;
  --tblr-success-rgb: 21, 128, 61;
  --tblr-info: #0369a1;
  --tblr-info-rgb: 3, 105, 161;
  --tblr-warning: #b45309;
  --tblr-warning-rgb: 180, 83, 9;
  --tblr-code-color: #be185d;
  --tblr-danger: #dc2626;
  --tblr-danger-rgb: 220, 38, 38;
  --glpi-search-bg: #f8fafc;
  --glpi-search-fg: #1e293b;
  --glpi-search-border-color: #cbd5e1;
  --glpi-tabs-bg: #eef2f7;
  --glpi-tabs-fg: #475569;
  --glpi-tabs-border-color: #d1d5db;
  --glpi-tabs-active-bg: #ffffff;
  --glpi-tabs-active-fg: #0f172a;
  --glpi-itil-secondary-bg: #f8fafc;
  --glpi-timeline-itil-content-bg: #e6f6ec;
  --glpi-timeline-itil-content-fg: #14532d;
  --glpi-timeline-fup-bg: #f8fafc;
  --glpi-timeline-fup-fg: #1e293b;
  --glpi-timeline-fup-border-color: #d1d5db;
  --glpi-timeline-task-bg: #fef3c7;
  --glpi-timeline-task-fg: #78350f;
  --glpi-timeline-solution-bg: #e0f2fe;
  --glpi-timeline-solution-fg: #0c4a6e;
  --glpi-timeline-document-bg: #dcfce7;
  --glpi-timeline-document-fg: #166534;
  --glpi-timeline-badge-bg: rgba(30, 41, 59, 0.08);
  --glpi-timeline-badge-fg: #1e293b;
  --glpi-helpdesk-tiles-section-bg: #f4f6fa;
  --glpi-helpdesk-tabs-section-bg: #eef2f7;
  --aurora-surface-elevated: #ffffff;
  --aurora-th-bg: #f1f5f9;
  --aurora-th-fg: #334155;
  --aurora-icon-fg: #475569;
  --aurora-hover-bg: rgba({$primaryRgb}, 0.08);
  --aurora-card-shadow: 0 2px 12px rgba(15, 23, 42, 0.06);
  --aurora-scrollbar-thumb: #cbd5e1;
  --glpi-illustrations-gradient-1: #e2e8f0;
SCSS;
    }

    private static function isSafeCssDeclaration(string $prop, string $value): bool
    {
        return preg_match('/^--(tblr|bs|glpi|aurora)-[a-z0-9-]+$/', $prop) === 1
            && preg_match('/^(transparent|#[0-9a-fA-F]{6}|\d{1,3},\s*\d{1,3},\s*\d{1,3}|rgba\(\d{1,3},\s*\d{1,3},\s*\d{1,3},\s*0?\.\d+\))$/', $value) === 1;
    }

    private static function extractStaticPaletteBlock(string $paletteId, ?string $palettesDir = null): string
    {
        $palettes = PaletteRegistry::staticPalettes();
        if (!isset($palettes[$paletteId])) {
            return '';
        }

        $dir = $palettesDir ?? (dirname(__DIR__) . '/palettes');
        $file = rtrim($dir, '/\\') . '/' . basename($palettes[$paletteId]['file']);
        if (!is_file($file)) {
            return '';
        }

        $raw = @file_get_contents($file);
        if (!is_string($raw)) {
            return '';
        }

        $pattern = '/:root\[data-glpi-theme="' . preg_quote($paletteId, '/') . '"\]\s*\{(.*?)\}/s';
        if (preg_match($pattern, $raw, $matches) !== 1) {
            return '';
        }

        $lines = preg_split('/\R/', $matches[1]) ?: [];
        $safeLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '//') || str_starts_with($trimmed, '$')) {
                continue;
            }
            if (preg_match('/^(color-scheme\s*:\s*(?:dark|light))\s*;$/', $trimmed, $m) === 1) {
                $safeLines[] = '  ' . $m[1] . ';';
                continue;
            }
            if (preg_match('/^(--[a-z0-9-]+)\s*:\s*([^;]+)\s*;$/', $trimmed, $m) === 1) {
                $prop = $m[1];
                $val = trim($m[2]);
                if (self::isSafeCssDeclaration($prop, $val)) {
                    $safeLines[] = "  {$prop}: {$val};";
                }
            }
        }

        return implode("\n", $safeLines);
    }

    private static function isPaletteDark(string $paletteId, bool $companyDark): bool
    {
        if ($paletteId === PaletteRegistry::COMPANY_PALETTE_ID) {
            return $companyDark;
        }
        return PaletteRegistry::isDark($paletteId);
    }

    private static function paletteDisplayName(string $paletteId, string $companyLabel): string
    {
        if ($paletteId === PaletteRegistry::COMPANY_PALETTE_ID) {
            return $companyLabel;
        }
        $meta = PaletteRegistry::get($paletteId);
        return $meta !== null ? $meta['name'] : $paletteId;
    }
}
