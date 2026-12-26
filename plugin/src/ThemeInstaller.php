<?php

/**
 * Aurora Themes for GLPI 11 & 12: SCSS palette installer for GLPI_THEMES_DIR.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GlpiPlugin\Aurorathemes;

/**
 * Installs and removes bundled `.scss` palettes (plus the dynamically generated
 * `aurora-company.scss` brand palette) in GLPI's custom themes directory so they
 * appear natively in User Preferences -> Personalization -> Color palette.
 *
 * Always fails open: if the target directory is not writable (e.g. hardened container
 * filesystem), installation returns structured warnings without crashing GLPI, and the
 * plugin's compiled runtime stylesheet (`public/aurora-palettes.css`) keeps all themes working.
 */
final class ThemeInstaller
{
    private string $sourceDir;
    private ?string $targetDir;

    public function __construct(?string $sourceDir = null, ?string $targetDir = null)
    {
        $this->sourceDir = $sourceDir ?? dirname(__DIR__) . '/palettes';
        $this->targetDir = $targetDir ?? self::detectGlpiThemesDir();
    }

    public static function detectGlpiThemesDir(): ?string
    {
        if (class_exists(\Glpi\UI\ThemeManager::class)) {
            try {
                $dir = \Glpi\UI\ThemeManager::getInstance()->getCustomThemesDirectory();
                if (is_string($dir) && $dir !== '') {
                    return rtrim($dir, '/\\');
                }
            } catch (\Throwable) {
                // Fall back to constants below.
            }
        }

        if (defined('GLPI_THEMES_DIR') && is_string(GLPI_THEMES_DIR) && GLPI_THEMES_DIR !== '') {
            return rtrim(GLPI_THEMES_DIR, '/\\');
        }

        if (defined('GLPI_VAR_DIR') && is_string(GLPI_VAR_DIR) && GLPI_VAR_DIR !== '') {
            return rtrim(GLPI_VAR_DIR, '/\\') . '/_themes';
        }

        return null;
    }

    public function getTargetDir(): ?string
    {
        return $this->targetDir;
    }

    /**
     * Copy all static `.scss` palettes and generate `aurora-company.scss` into GLPI_THEMES_DIR.
     *
     * @param array<string, mixed>|null $config
     * @return array{installed: list<string>, errors: list<string>}
     */
    public function install(?array $config = null): array
    {
        $installed = [];
        $errors = [];

        $dirError = $this->ensureWritableTargetDir();
        if ($dirError !== null) {
            return ['installed' => [], 'errors' => [$dirError]];
        }

        foreach (PaletteRegistry::staticPalettes() as $palette) {
            $filename = basename($palette['file']);
            $src = $this->sourceDir . '/' . $filename;

            if (!is_file($src)) {
                $errors[] = "Missing source palette file: {$filename}";
                continue;
            }

            $contents = @file_get_contents($src);
            if ($contents === false) {
                $errors[] = "Failed to read source palette file: {$filename}";
                continue;
            }

            $writeErr = $this->writeAtomically($filename, $contents);
            if ($writeErr !== null) {
                $errors[] = $writeErr;
                continue;
            }

            $installed[] = $palette['id'];
        }

        $companyResult = $this->syncCompanyPalette($config ?? Settings::structured());
        if ($companyResult['error'] !== null) {
            $errors[] = $companyResult['error'];
        } else {
            $installed[] = PaletteRegistry::COMPANY_PALETTE_ID;
        }

        // Remove legacy >20-char SCSS filenames if present from an older install.
        foreach (array_keys(PaletteRegistry::LEGACY_ID_MAP) as $legacyId) {
            $legacyPath = $this->targetDir . '/' . basename($legacyId . '.scss');
            if (is_file($legacyPath)) {
                @unlink($legacyPath);
            }
        }

        return [
            'installed' => $installed,
            'errors'    => $errors,
        ];
    }

    /**
     * Regenerate `aurora-company.scss` in GLPI_THEMES_DIR from current company brand settings.
     *
     * @param array<string, mixed> $config
     * @return array{written: bool, error: ?string}
     */
    public function syncCompanyPalette(array $config): array
    {
        $dirError = $this->ensureWritableTargetDir();
        if ($dirError !== null) {
            return ['written' => false, 'error' => $dirError];
        }

        $scss = ThemeResolver::renderCompanyScss($config);
        $writeErr = $this->writeAtomically(PaletteRegistry::COMPANY_PALETTE_ID . '.scss', $scss);
        if ($writeErr !== null) {
            return ['written' => false, 'error' => $writeErr];
        }

        return ['written' => true, 'error' => null];
    }

    /**
     * Remove only the `.scss` palette files owned by Aurora Themes.
     *
     * @return array{removed: list<string>, errors: list<string>}
     */
    public function uninstall(): array
    {
        $removed = [];
        $errors = [];

        if ($this->targetDir === null || !is_dir($this->targetDir)) {
            return ['removed' => [], 'errors' => []];
        }

        foreach (PaletteRegistry::all() as $palette) {
            $filename = basename($palette['file']);
            $dst = $this->targetDir . '/' . $filename;

            if (!is_file($dst)) {
                continue;
            }

            if (@unlink($dst)) {
                $removed[] = $palette['id'];
            } else {
                $errors[] = "Failed to remove palette file: {$dst}";
            }
        }

        foreach (array_keys(PaletteRegistry::LEGACY_ID_MAP) as $legacyId) {
            $legacyPath = $this->targetDir . '/' . basename($legacyId . '.scss');
            if (is_file($legacyPath)) {
                @unlink($legacyPath);
            }
        }

        // Sweep any remaining `aurora-*.scss` or `aurora-*.css` owned by Aurora Themes
        // (never touches GLPI's built-in `auror.scss` / `auror_dark.scss`).
        $entries = @scandir($this->targetDir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if (preg_match('/^(?:aurora-[a-z0-9-]+\.s?css|\.aurora-[a-z0-9-]+\.scss\.tmp\.[a-zA-Z0-9._-]+)$/', $entry) !== 1) {
                    continue;
                }
                $full = $this->targetDir . '/' . $entry;
                if (!is_file($full)) {
                    continue;
                }
                if (@unlink($full)) {
                    $key = pathinfo($entry, PATHINFO_FILENAME);
                    if (!in_array($key, $removed, true)) {
                        $removed[] = $key;
                    }
                } else {
                    $errors[] = "Failed to remove palette file: {$full}";
                }
            }
        }

        return [
            'removed' => $removed,
            'errors'  => $errors,
        ];
    }

    /**
     * Best-effort eviction of compiled SCSS entries for Aurora palettes from GLPI's cache.
     */
    public function clearCompiledCssCache(): void
    {
        global $GLPI_CACHE;

        if (!is_object($GLPI_CACHE) || !defined('GLPI_VERSION')) {
            return;
        }

        $ver = (string) GLPI_VERSION;
        $ids = array_unique(array_merge(
            array_keys(PaletteRegistry::all()),
            array_keys(PaletteRegistry::LEGACY_ID_MAP)
        ));

        $keys = [];
        foreach ($ids as $id) {
            $keys[] = 'css_' . $ver . '_' . $id;
            $keys[] = 'css_' . $ver . '_' . $id . '.scss';
            $keys[] = 'css_' . $ver . '_sourcemap_' . $id;
            $keys[] = 'css_' . $ver . '_sourcemap_' . $id . '.scss';
        }

        try {
            if (method_exists($GLPI_CACHE, 'deleteMultiple')) {
                $GLPI_CACHE->deleteMultiple($keys);
            } elseif (method_exists($GLPI_CACHE, 'delete')) {
                foreach ($keys as $k) {
                    $GLPI_CACHE->delete($k);
                }
            }
        } catch (\Throwable) {
            // Fail open: cache eviction is best-effort.
        }
    }

    private function ensureWritableTargetDir(): ?string
    {
        if ($this->targetDir === null) {
            return 'GLPI custom themes directory could not be detected.';
        }

        if (!is_dir($this->targetDir) && !@mkdir($this->targetDir, 0755, true) && !is_dir($this->targetDir)) {
            return "Could not create themes directory: {$this->targetDir}";
        }

        if (!is_writable($this->targetDir)) {
            return "Themes directory is not writable: {$this->targetDir}";
        }

        return null;
    }

    private function writeAtomically(string $filename, string $contents): ?string
    {
        $dst = $this->targetDir . '/' . $filename;
        $tmp = $this->targetDir . '/.' . $filename . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(6));

        if (@file_put_contents($tmp, $contents) === false || !@rename($tmp, $dst)) {
            @unlink($tmp);
            return "Failed to write palette file: {$dst}";
        }

        return null;
    }
}
