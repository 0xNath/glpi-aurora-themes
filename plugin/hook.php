<?php

/**
 * Aurora Themes install and uninstall hooks.
 *
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeInstaller;

/**
 * @param array<string, mixed> $params
 */
function plugin_aurorathemes_install(array $params = []): bool
{
    try {
        // Snapshot every user's current native GLPI theme (and global core/palette)
        // before Aurora palettes are installed so uninstall can restore them cleanly.
        Settings::snapshotExistingNativePalettes();

        $installer = new ThemeInstaller();
        $result = $installer->install(Settings::structured());

        if (!empty($result['errors']) && class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile(
                'aurorathemes',
                'install warnings (runtime CSS remains active): ' . implode('; ', $result['errors']) . "\n"
            );
        }
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'install warning: ' . $e->getMessage() . "\n");
        }
    }

    return true;
}

function plugin_aurorathemes_uninstall(): bool
{
    try {
        $installer = new ThemeInstaller();
        $installer->uninstall();
        $installer->clearCompiledCssCache();

        // Restore every user's last native GLPI theme (and global core/palette + active session)
        // BEFORE deleting Aurora's stored preferences.
        Settings::restoreNativePalettesOnUninstall();

        if (class_exists(\Config::class)) {
            \Config::deleteConfigurationValues(Settings::CONTEXT, array_keys(Settings::DEFAULTS));
            $userKeys = array_keys(\Config::getConfigurationValues(Settings::USER_CONTEXT));
            if ($userKeys !== []) {
                \Config::deleteConfigurationValues(Settings::USER_CONTEXT, $userKeys);
            }
        }
        Settings::reset();
    } catch (\Throwable $e) {
        if (class_exists(\Toolbox::class) && method_exists(\Toolbox::class, 'logInFile')) {
            \Toolbox::logInFile('aurorathemes', 'uninstall warning: ' . $e->getMessage() . "\n");
        }
    }

    return true;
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
