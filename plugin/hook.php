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
