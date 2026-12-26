<?php

/**
 * Aurora Themes install, activate, deactivate, uninstall, and palette-tracking hooks.
 *
 * Lifecycle contract:
 * - Deactivate & Uninstall: remove Aurora SCSS files + compiled CSS cache, save each
 *   user's current Aurora palette (`a_<uid>`) and global Aurora palette, restore every
 *   affected user's `glpi_users.palette`, global `core/palette`, and `$_SESSION['glpipalette']`
 *   back to their last native GLPI theme, and preserve plugin preferences in `glpi_configs`
 *   so reactivation or reinstallation restores everything seamlessly.
 * - Activate (and Reinstall -> Activate): reinstall Aurora SCSS files into GLPI_THEMES_DIR,
 *   capture any native palette changes made while disabled, and restore each user's saved
 *   Aurora palette and plugin preferences automatically.
 *
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeInstaller;

/**
 * Per-request guard preventing duplicate activate/deactivate work when both
 * plugin_aurorathemes_{activate,deactivate}() and PRE_ITEM_UPDATE(Plugin) fire.
 */
function plugin_aurorathemes_lifecycle_guard(?string $action = null): string
{
    static $lastAction = '';
    if ($action !== null) {
        $lastAction = $action;
    }
    return $lastAction;
}

/**
 * @param array<string, mixed> $params
 */
function plugin_aurorathemes_install(array $params = []): bool
{
    try {
        // Snapshot every user's current native GLPI theme (and global core/palette)
        // without overwriting any previously saved Aurora palette preferences.
        Settings::snapshotExistingNativePalettes();

        // Only write SCSS files immediately when upgrading an already-activated plugin;
        // on a fresh install (NOTACTIVATED), plugin_aurorathemes_activate() installs them.
        if (class_exists(\Plugin::class) && (new \Plugin())->isActivated('aurorathemes')) {
            $installer = new ThemeInstaller();
            $result = $installer->install(Settings::structured());

            if (!empty($result['errors']) && class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
                \Toolbox::logInFile(
                    'aurorathemes',
                    'install warnings (runtime CSS remains active): ' . implode('; ', $result['errors']) . "\n"
                );
            }
        }
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'install warning: ' . $e->getMessage() . "\n");
        }
    }

    return true;
}

function plugin_aurorathemes_activate(): void
{
    if (plugin_aurorathemes_lifecycle_guard() === 'activate') {
        return;
    }
    plugin_aurorathemes_lifecycle_guard('activate');

    try {
        $installer = new ThemeInstaller();
        $result = $installer->install(Settings::structured());

        if (!empty($result['errors']) && class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile(
                'aurorathemes',
                'activate warnings (runtime CSS remains active): ' . implode('; ', $result['errors']) . "\n"
            );
        }

        // Re-apply saved Aurora palettes (updating native backups if changed while disabled).
        Settings::resumeAuroraPalettes();
        Settings::setPluginActivated(true);
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'activate warning: ' . $e->getMessage() . "\n");
        }
    }
}

function plugin_aurorathemes_deactivate(): void
{
    if (plugin_aurorathemes_lifecycle_guard() === 'deactivate') {
        return;
    }
    plugin_aurorathemes_lifecycle_guard('deactivate');

    try {
        $installer = new ThemeInstaller();
        $installer->uninstall();
        $installer->clearCompiledCssCache();

        // Save each user's current Aurora palette and restore their last native GLPI theme.
        Settings::suspendAuroraPalettes();
        Settings::setPluginActivated(false);
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'deactivate warning: ' . $e->getMessage() . "\n");
        }
    }
}

function plugin_aurorathemes_uninstall(): bool
{
    try {
        $installer = new ThemeInstaller();
        $installer->uninstall();
        $installer->clearCompiledCssCache();

        // Save any active Aurora palettes and restore every user's last native GLPI theme
        // (and global core/palette + active session). Stored preferences in glpi_configs
        // are intentionally preserved so reinstalling restores users' Aurora preferences.
        Settings::suspendAuroraPalettes();
        Settings::setPluginActivated(false);
        Settings::reset();
        plugin_aurorathemes_lifecycle_guard('');
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'uninstall warning: ' . $e->getMessage() . "\n");
        }
    }

    return true;
}

/**
 * Fallback for GLPI versions that transition plugin activation state via Plugin::update()
 * without invoking plugin_aurorathemes_{activate,deactivate}() directly.
 */
function plugin_aurorathemes_pre_plugin_update(\CommonDBTM $item): void
{
    try {
        if (
            ($item->fields['directory'] ?? '') !== 'aurorathemes'
            || !isset($item->input)
            || !is_array($item->input)
            || !array_key_exists('state', $item->input)
            || !class_exists(\Plugin::class)
        ) {
            return;
        }
        $oldState = (int) ($item->fields['state'] ?? -1);
        $newState = (int) $item->input['state'];
        if ($oldState === $newState) {
            return;
        }
        if ($oldState === \Plugin::ACTIVATED && $newState !== \Plugin::ACTIVATED) {
            plugin_aurorathemes_deactivate();
        } elseif ($newState === \Plugin::ACTIVATED) {
            plugin_aurorathemes_activate();
        }
    } catch (\Throwable) {
        // Fail open.
    }
}

/**
 * Remember each user's last native GLPI theme whenever their palette is updated
 * through GLPI's native UI (My Settings > Personalization or Administration > Users).
 */
function plugin_aurorathemes_pre_user_update(\CommonDBTM $item): void
{
    try {
        if (!isset($item->input) || !is_array($item->input) || !array_key_exists('palette', $item->input)) {
            return;
        }
        $uid = (int) $item->getID();
        if ($uid <= 0) {
            return;
        }
        $oldPalette = is_string($item->fields['palette'] ?? null) ? $item->fields['palette'] : '';
        $newPalette = is_string($item->input['palette']) ? $item->input['palette'] : '';
        Settings::recordUserPaletteTransition($uid, $oldPalette, $newPalette);

        $custom = Settings::userCustomTheme($uid);
        if ($custom['active'] && $newPalette !== $custom['base_palette']) {
            Settings::setUserCustomThemeActive($uid, false);
        }
    } catch (\Throwable) {
        // Fail open: never block user preference updates.
    }
}

/**
 * Remember GLPI's last native global palette when changed under Setup > General.
 */
function plugin_aurorathemes_pre_config_update(\CommonDBTM $item): void
{
    try {
        if (
            ($item->fields['context'] ?? '') !== 'core'
            || ($item->fields['name'] ?? '') !== 'palette'
            || !isset($item->input)
            || !is_array($item->input)
            || !array_key_exists('value', $item->input)
        ) {
            return;
        }
        $oldPalette = is_string($item->fields['value'] ?? null) ? $item->fields['value'] : '';
        $newPalette = is_string($item->input['value']) ? $item->input['value'] : '';
        Settings::recordGlobalPaletteTransition($oldPalette, $newPalette);
    } catch (\Throwable) {
        // Fail open.
    }
}
