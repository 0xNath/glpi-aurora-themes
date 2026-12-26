<?php

/**
 * Aurora Themes for GLPI 11 & 12: curated color schemes, company & multi-entity branding,
 * per-profile theme rules, and smooth micro-interactions.
 *
 * Precedence order:
 *   1. User personal preference (always wins)
 *   2. Active GLPI profile rule (Administration > Profiles > Aurora Themes or plugin config)
 *   3. Active GLPI entity rule (Administration > Entities > Aurora Themes, with parent inheritance)
 *   4. Global company/plugin default palette
 *   5. GLPI built-in default
 *
 * @license GPL-3.0-or-later
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Aurorathemes\EntityTab;
use GlpiPlugin\Aurorathemes\PaletteRegistry;
use GlpiPlugin\Aurorathemes\PreferenceTab;
use GlpiPlugin\Aurorathemes\ProfileTab;
use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeResolver;

define('PLUGIN_AURORATHEMES_VERSION', '1.4.3');
define('PLUGIN_AURORATHEMES_MIN_GLPI', '11.0.0');
define('PLUGIN_AURORATHEMES_MAX_GLPI', '12.0.99');

spl_autoload_register(static function (string $class): void {
    $prefix = 'GlpiPlugin\\Aurorathemes\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

/**
 * @return array<string, mixed>
 */
function plugin_version_aurorathemes(): array
{
    return [
        'name'         => 'Aurora Themes',
        'version'      => PLUGIN_AURORATHEMES_VERSION,
        'author'       => 'glpi-aurora-themes contributors',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/0xNath/glpi-aurora-themes',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_AURORATHEMES_MIN_GLPI,
                'max' => PLUGIN_AURORATHEMES_MAX_GLPI,
            ],
            'php'  => [
                'min' => '8.2',
            ],
        ],
    ];
}

function plugin_aurorathemes_check_prerequisites(): bool
{
    if (version_compare(PHP_VERSION, '8.2.0', '<')) {
        echo 'Aurora Themes requires PHP 8.2 or newer.';
        return false;
    }
    return true;
}

/** @param bool $verbose */
function plugin_aurorathemes_check_config($verbose = false): bool
{
    return true;
}

function plugin_init_aurorathemes(): void
{
    global $PLUGIN_HOOKS;

    // Stylesheets & scripts served from plugin/public/.
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['aurorathemes'] = [
        'aurora-palettes.css',
        'aurora-design.css',
        'aurora-animations.css',
        'aurora-switcher.css',
    ];
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['aurorathemes'] = [
        'aurora-list-sort.js',
        'aurora-switcher.js',
        'aurora-config.js',
    ];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['aurorathemes'] = [
        \User::class   => 'plugin_aurorathemes_pre_user_update',
        \Config::class => 'plugin_aurorathemes_pre_config_update',
        \Plugin::class => 'plugin_aurorathemes_pre_plugin_update',
    ];

    // Fail-open: never allow an init exception to deactivate the plugin in GLPI.
    try {
        if (class_exists(\Plugin::class)) {
            // Administration > Entities > Aurora Themes (multi-entity branding with parent inheritance).
            \Plugin::registerClass(EntityTab::class, ['addtabon' => ['Entity']]);
            // Administration > Profiles > Aurora Themes (per-profile default theme & colors).
            \Plugin::registerClass(ProfileTab::class, ['addtabon' => ['Profile']]);
            // My Settings > Aurora Themes & Administration > Users > Aurora Themes (per-user list sorting).
            \Plugin::registerClass(PreferenceTab::class, ['addtabon' => ['Preference', 'User']]);
        }

        if (class_exists(\Session::class) && \Session::haveRight('config', UPDATE)) {
            $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['aurorathemes'] = 'front/config.php';
        }

        // GLPI 11/12 does not invoke plugin_<key>_activate() or PRE_ITEM_UPDATE while NOTACTIVATED,
        // so finish activation once idempotently on the first active bootstrap.
        if (Settings::get('plugin_activated') !== '1') {
            if (!function_exists('plugin_aurorathemes_activate')) {
                require_once __DIR__ . '/hook.php';
            }
            plugin_aurorathemes_activate();
        }

        $uid = class_exists(\Session::class) ? (int) \Session::getLoginUserID() : 0;
        if ($uid <= 0) {
            return;
        }

        $profileId = is_array($_SESSION['glpiactiveprofile'] ?? null)
            ? (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)
            : 0;
        $entityChain = Settings::activeEntityChain();

        $config = Settings::structured();
        $userExplicitPalette = Settings::userExplicitPalette($uid);

        // Keep both the user's last native GLPI theme and active Aurora theme backed up
        // for seamless suspend (deactivate/uninstall) and resume (reactivate/reinstall).
        if ($userExplicitPalette !== '') {
            if (!PaletteRegistry::isAuroraPalette($userExplicitPalette)) {
                $safeNative = Settings::normalizeNativePalette($userExplicitPalette);
                if ($safeNative !== '' && Settings::userLastNativePalette($uid) !== $safeNative) {
                    Settings::saveUserLastNativePalette($uid, $safeNative);
                }
            } else {
                $normalizedAurora = PaletteRegistry::normalizeLegacyId($userExplicitPalette);
                if (
                    PaletteRegistry::isValid($normalizedAurora, false)
                    && Settings::userSavedAuroraPalette($uid) !== $normalizedAurora
                ) {
                    Settings::saveUserAuroraPalette($uid, $normalizedAurora);
                }
            }
        }

        $userCustomTheme = Settings::userCustomTheme($uid, $config);
        $resolved = ThemeResolver::resolve($userExplicitPalette, $profileId, $config, $entityChain, $userCustomTheme);

        // Reflect active entity brand colors/label in the quick-switcher's Company Brand entry.
        $clientConfig = $config;
        $clientConfig['company_base_mode'] = $resolved['company_mode'];
        if (isset($resolved['company_vars']['--tblr-primary'])) {
            $clientConfig['company_primary'] = $resolved['company_vars']['--tblr-primary'];
        }
        if (isset($resolved['company_vars']['--tblr-link-color'])) {
            $clientConfig['company_secondary'] = $resolved['company_vars']['--tblr-link-color'];
        }
        if (isset($resolved['company_vars']['--glpi-mainmenu-bg'])) {
            $clientConfig['company_sidebar_bg'] = $resolved['company_vars']['--glpi-mainmenu-bg'];
        }
        $clientPalettes = PaletteRegistry::toClientPayload($clientConfig);
        foreach ($clientPalettes as &$entry) {
            if ($entry['id'] === PaletteRegistry::COMPANY_PALETTE_ID) {
                $entry['name'] = $resolved['company_label'];
            }
        }
        unset($entry);

        if ($resolved['user_custom'] !== null) {
            array_unshift($clientPalettes, [
                'id'           => PaletteRegistry::CUSTOM_PALETTE_ID,
                'name'         => $resolved['user_custom']['name'],
                'dark'         => $resolved['user_custom']['dark'],
                'swatches'     => $resolved['user_custom']['swatches'],
                'base_palette' => $resolved['user_custom']['base_palette'],
                'css_vars'     => $resolved['user_custom']['css_vars'],
            ]);
        }

        $webDir = Settings::pluginWebDir();

        $palettesJson = json_encode(
            $clientPalettes,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );

        $resolvedJson = json_encode(
            $resolved,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );

        $resolvedListSort = Settings::resolveListSort($config, Settings::userListSort($uid));
        $resolvedListSort['ajaxUrl'] = rtrim($webDir, '/') . '/ajax/preference.php';
        $listSortJson = json_encode(
            $resolvedListSort,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );

        $themeCssHash = ThemeResolver::runtimeCssHash($resolved);

        $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['aurorathemes'] = [
            [
                'tag'        => 'link',
                'properties' => [
                    'rel'  => 'stylesheet',
                    'type' => 'text/css',
                    'href' => rtrim($webDir, '/') . '/ajax/theme_css.php?v=' . $themeCssHash,
                ],
            ],
            [
                'tag'        => 'meta',
                'properties' => [
                    'name'    => 'aurora-themes-ajax',
                    'content' => rtrim($webDir, '/') . '/ajax/preference.php',
                ],
            ],
            [
                'tag'        => 'meta',
                'properties' => [
                    'name'    => 'aurora-themes-active',
                    'content' => $resolved['palette'],
                ],
            ],
            [
                'tag'        => 'meta',
                'properties' => [
                    'name'    => 'aurora-themes-list',
                    'content' => $palettesJson,
                ],
            ],
            [
                'tag'        => 'meta',
                'properties' => [
                    'name'    => 'aurora-themes-resolved',
                    'content' => $resolvedJson,
                ],
            ],
            [
                'tag'        => 'meta',
                'properties' => [
                    'name'    => 'aurora-themes-list-sort',
                    'content' => $listSortJson,
                ],
            ],
        ];
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'init skipped: ' . $e->getMessage() . "\n");
        }
    }
}
