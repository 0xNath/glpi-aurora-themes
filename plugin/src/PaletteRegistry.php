<?php

/**
 * Aurora Themes for GLPI 11 & 12: curated color schemes and smooth micro-interactions.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

/**
 * Authoritative registry of all Aurora color palettes (5 curated palettes + dynamic Company Brand).
 *
 * Palette IDs double as:
 * - The `.scss` filename installed into GLPI's custom themes directory (`GLPI_THEMES_DIR`)
 * - The `data-glpi-theme="<id>"` attribute value on `:root`
 * - The allowlisted value accepted by the user preference AJAX endpoint and config form
 */
final class PaletteRegistry
{
    public const COMPANY_PALETTE_ID = 'aurora-company';
    public const CUSTOM_PALETTE_ID = 'aurora-custom';

    /**
     * GLPI 11 & 12 store user preferences in `glpi_users.palette CHAR(20)`.
     * Legacy >20-char IDs from early builds are transparently mapped to <=20-char IDs.
     *
     * @var array<string, string>
     */
    public const LEGACY_ID_MAP = [
        'aurora-catppuccin-mocha' => 'aurora-mocha',
        'aurora-catppuccin-latte' => 'aurora-latte',
    ];

    /**
     * Static `.scss` palettes shipped in `plugin/palettes/`.
     *
     * @return array<string, array{
     *     id: string,
     *     name: string,
     *     dark: bool,
     *     dynamic: bool,
     *     description: string,
     *     swatches: array{0: string, 1: string, 2: string, 3: string},
     *     file: string
     * }>
     */
    public static function staticPalettes(): array
    {
        return [
            'aurora-mocha' => [
                'id'          => 'aurora-mocha',
                'name'        => 'Catppuccin Mocha',
                'dark'        => true,
                'dynamic'     => false,
                'description' => 'Soothing pastel dark theme with warm slate surfaces and mauve accents',
                'swatches'    => ['#141420', '#222335', '#cba6f7', '#89b4fa'],
                'file'        => 'aurora-mocha.scss',
            ],
            'aurora-latte' => [
                'id'          => 'aurora-latte',
                'name'        => 'Catppuccin Latte',
                'dark'        => false,
                'dynamic'     => false,
                'description' => 'Crisp, soothing light theme with creamy surfaces and vibrant mauve accents',
                'swatches'    => ['#e6e9f2', '#ffffff', '#7c3aed', '#1d4ed8'],
                'file'        => 'aurora-latte.scss',
            ],
            'aurora-tokyo-night' => [
                'id'          => 'aurora-tokyo-night',
                'name'        => 'Tokyo Night',
                'dark'        => true,
                'dynamic'     => false,
                'description' => 'Deep indigo night palette inspired by neon-lit Tokyo streets',
                'swatches'    => ['#1a1b26', '#24283b', '#7aa2f7', '#bb9af7'],
                'file'        => 'aurora-tokyo-night.scss',
            ],
            'aurora-nord' => [
                'id'          => 'aurora-nord',
                'name'        => 'Nord',
                'dark'        => true,
                'dynamic'     => false,
                'description' => 'Arctic, north-bluish polar night palette with crisp frost accents',
                'swatches'    => ['#2e3440', '#3b4252', '#88c0d0', '#81a1c1'],
                'file'        => 'aurora-nord.scss',
            ],
            'aurora-dracula' => [
                'id'          => 'aurora-dracula',
                'name'        => 'Dracula',
                'dark'        => true,
                'dynamic'     => false,
                'description' => 'Iconic high-contrast dark theme with vivid purple, pink, and cyan accents',
                'swatches'    => ['#282a36', '#44475a', '#bd93f9', '#ff79c6'],
                'file'        => 'aurora-dracula.scss',
            ],
        ];
    }

    /**
     * All palettes including the dynamic Company Brand palette.
     *
     * @param array<string, mixed>|null $config
     * @return array<string, array{
     *     id: string,
     *     name: string,
     *     dark: bool,
     *     dynamic: bool,
     *     description: string,
     *     swatches: array{0: string, 1: string, 2: string, 3: string},
     *     file: string
     * }>
     */
    public static function all(?array $config = null): array
    {
        $isDark = ($config['company_base_mode'] ?? 'dark') !== 'light';
        $sidebarBg = ThemeResolver::sanitizeHex(
            (string) ($config['company_sidebar_bg'] ?? Settings::DEFAULTS['company_sidebar_bg']),
            Settings::DEFAULTS['company_sidebar_bg']
        );
        $primary = ThemeResolver::sanitizeHex(
            (string) ($config['company_primary'] ?? Settings::DEFAULTS['company_primary']),
            Settings::DEFAULTS['company_primary']
        );
        $secondary = ThemeResolver::sanitizeHex(
            (string) ($config['company_secondary'] ?? Settings::DEFAULTS['company_secondary']),
            Settings::DEFAULTS['company_secondary']
        );
        $bodyBg = $isDark ? '#111827' : '#f4f6fa';
        $label = Settings::companyPaletteLabel(
            is_string($config['company_name'] ?? null) ? $config['company_name'] : ''
        );

        $company = [
            self::COMPANY_PALETTE_ID => [
                'id'          => self::COMPANY_PALETTE_ID,
                'name'        => $label,
                'dark'        => $isDark,
                'dynamic'     => true,
                'description' => 'Custom company brand palette configured in Setup > Plugins > Aurora Themes',
                'swatches'    => [$sidebarBg, $bodyBg, $primary, $secondary],
                'file'        => self::COMPANY_PALETTE_ID . '.scss',
            ],
        ];

        return $company + self::staticPalettes();
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    /**
     * Normalize legacy >20-char palette IDs into current CHAR(20)-safe IDs.
     */
    public static function normalizeLegacyId(string $id): string
    {
        $trimmed = trim($id);
        return self::LEGACY_ID_MAP[$trimmed] ?? $trimmed;
    }

    /**
     * Return true when the given palette ID belongs to Aurora Themes (current, legacy, or
     * any `aurora-*` palette). Built-in GLPI themes such as `auror` / `auror_dark` return false.
     */
    public static function isAuroraPalette(string $id): bool
    {
        $trimmed = trim($id);
        if ($trimmed === '') {
            return false;
        }

        return array_key_exists($trimmed, self::all())
            || array_key_exists($trimmed, self::LEGACY_ID_MAP)
            || str_starts_with($trimmed, 'aurora-');
    }

    /**
     * Validate a palette identifier. An empty string represents resetting to the profile/GLPI default.
     */
    public static function isValid(string $id, bool $allowEmpty = false): bool
    {
        if ($id === '') {
            return $allowEmpty;
        }

        return array_key_exists($id, self::all());
    }

    public static function isDark(string $id, ?array $config = null): bool
    {
        $palettes = self::all($config);
        return isset($palettes[$id]) && $palettes[$id]['dark'];
    }

    /**
     * @param array<string, mixed>|null $config
     * @return array{
     *     id: string,
     *     name: string,
     *     dark: bool,
     *     dynamic: bool,
     *     description: string,
     *     swatches: array{0: string, 1: string, 2: string, 3: string},
     *     file: string
     * }|null
     */
    public static function get(string $id, ?array $config = null): ?array
    {
        $palettes = self::all($config);
        return $palettes[$id] ?? null;
    }

    /**
     * Authoritative 4-color defaults for every base palette so per-user custom
     * themes can load a clean starting point in User Preferences and sanitize
     * missing values safely.
     *
     * @param array<string, mixed>|null $config
     * @return array<string, array{primary: string, secondary: string, sidebar_bg: string, sidebar_fg: string}>
     */
    public static function baseColorDefaults(?array $config = null): array
    {
        return [
            'aurora-mocha' => [
                'primary'    => '#cba6f7',
                'secondary'  => '#89b4fa',
                'sidebar_bg' => '#141420',
                'sidebar_fg' => '#e4e8fb',
            ],
            'aurora-latte' => [
                'primary'    => '#7c3aed',
                'secondary'  => '#1d4ed8',
                'sidebar_bg' => '#e6e9f2',
                'sidebar_fg' => '#1e293b',
            ],
            'aurora-tokyo-night' => [
                'primary'    => '#7aa2f7',
                'secondary'  => '#bb9af7',
                'sidebar_bg' => '#12131d',
                'sidebar_fg' => '#e2e8f8',
            ],
            'aurora-nord' => [
                'primary'    => '#88c0d0',
                'secondary'  => '#8fbcbb',
                'sidebar_bg' => '#1e222b',
                'sidebar_fg' => '#eceff4',
            ],
            'aurora-dracula' => [
                'primary'    => '#bd93f9',
                'secondary'  => '#ff79c6',
                'sidebar_bg' => '#191a24',
                'sidebar_fg' => '#f8f8f2',
            ],
            self::COMPANY_PALETTE_ID => [
                'primary'    => ThemeResolver::sanitizeHex(
                    (string) ($config['company_primary'] ?? ''),
                    Settings::DEFAULTS['company_primary']
                ),
                'secondary'  => ThemeResolver::sanitizeHex(
                    (string) ($config['company_secondary'] ?? ''),
                    Settings::DEFAULTS['company_secondary']
                ),
                'sidebar_bg' => ThemeResolver::sanitizeHex(
                    (string) ($config['company_sidebar_bg'] ?? ''),
                    Settings::DEFAULTS['company_sidebar_bg']
                ),
                'sidebar_fg' => ThemeResolver::sanitizeHex(
                    (string) ($config['company_sidebar_fg'] ?? ''),
                    Settings::DEFAULTS['company_sidebar_fg']
                ),
            ],
        ];
    }

    /**
     * Compact JSON-serializable payload sent to the browser quick-switcher.
     *
     * @param array<string, mixed>|null $config
     * @return list<array{id: string, name: string, dark: bool, swatches: array{0: string, 1: string, 2: string, 3: string}}>
     */
    public static function toClientPayload(?array $config = null): array
    {
        $out = [];
        foreach (self::all($config) as $palette) {
            $out[] = [
                'id'       => $palette['id'],
                'name'     => $palette['name'],
                'dark'     => $palette['dark'],
                'swatches' => $palette['swatches'],
            ];
        }
        return $out;
    }
}
