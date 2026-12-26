<?php

/**
 * Standalone PHP unit tests for Aurora Themes (zero external dependencies).
 *
 * Run with: php plugin/tests/run.php
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/PaletteRegistry.php';
require_once dirname(__DIR__) . '/src/Settings.php';
require_once dirname(__DIR__) . '/src/ThemeResolver.php';
require_once dirname(__DIR__) . '/src/ThemeInstaller.php';
require_once dirname(__DIR__) . '/src/ConfigForm.php';
require_once dirname(__DIR__) . '/src/WebsiteColorExtractor.php';

use GlpiPlugin\Aurorathemes\ConfigForm;
use GlpiPlugin\Aurorathemes\PaletteRegistry;
use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeInstaller;
use GlpiPlugin\Aurorathemes\ThemeResolver;
use GlpiPlugin\Aurorathemes\WebsiteColorExtractor;

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $message): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    assertTrue($expected === $actual, "{$message} (expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

// 1. Registry completeness and SCSS file consistency
$staticPalettes = PaletteRegistry::staticPalettes();
$allPalettes = PaletteRegistry::all();
assertSame(5, count($staticPalettes), 'Registry must expose 5 static curated palettes');
assertSame(6, count($allPalettes), 'Registry must expose 6 total palettes including aurora-company');
assertTrue(isset($allPalettes['aurora-company']), 'aurora-company must be registered');

// GLPI 11 & 12 schema invariant: glpi_users.palette is CHAR(20)
foreach ($allPalettes as $id => $_meta) {
    assertTrue(
        strlen($id) <= 20,
        "Palette ID '{$id}' (" . strlen($id) . ' chars) must fit in glpi_users.palette CHAR(20)'
    );
}

$palettesDir = dirname(__DIR__) . '/palettes';
$runtimeCss = file_get_contents(dirname(__DIR__) . '/public/aurora-palettes.css');
assertTrue(is_string($runtimeCss) && $runtimeCss !== '', 'Runtime aurora-palettes.css must be readable');
assertTrue(str_contains($runtimeCss, ':root[data-glpi-theme="aurora-company"]'), 'Runtime CSS must include aurora-company base styles');
assertTrue(str_contains($runtimeCss, '[data-aurora-company-mode="light"]'), 'Runtime CSS must include light mode for aurora-company');

foreach ($staticPalettes as $id => $meta) {
    assertSame($id, $meta['id'], "Palette key must match id for {$id}");
    assertSame(4, count($meta['swatches']), "Palette {$id} must define 4 swatch colors");
    foreach ($meta['swatches'] as $hex) {
        assertTrue(ThemeResolver::isValidHex($hex), "Swatch {$hex} in {$id} must be a 6-digit hex color");
    }

    $scssPath = $palettesDir . '/' . $meta['file'];
    assertTrue(is_file($scssPath), "SCSS file must exist for {$id}");
    $scss = (string) file_get_contents($scssPath);

    assertTrue(
        str_contains($scss, ':root[data-glpi-theme="' . $id . '"]'),
        "SCSS for {$id} must scope rules to :root[data-glpi-theme=\"{$id}\"]"
    );
    assertTrue(
        str_contains($scss, '--glpi-palette-color-1:') && str_contains($scss, '--glpi-palette-color-4:'),
        "SCSS for {$id} must define GLPI palette swatch variables 1..4"
    );
    assertSame(
        $meta['dark'],
        str_contains($scss, '$is-dark: true;'),
        "SCSS for {$id} must declare \$is-dark: true iff dark=true"
    );
    assertTrue(
        str_contains($runtimeCss, ':root[data-glpi-theme="' . $id . '"]'),
        "Runtime aurora-palettes.css must include {$id}"
    );
}

// 2. Allowlist and hex validation (including injection resistance)
assertTrue(PaletteRegistry::isValid('aurora-tokyo-night'), 'Valid static palette must pass');
assertTrue(PaletteRegistry::isValid('aurora-company'), 'Dynamic company palette must pass');
assertTrue(!PaletteRegistry::isValid(''), 'Empty palette must fail when allowEmpty=false');
assertTrue(PaletteRegistry::isValid('', true), 'Empty palette must pass when allowEmpty=true');
assertTrue(!PaletteRegistry::isValid('../etc/passwd', true), 'Path traversal must be rejected');
assertTrue(!PaletteRegistry::isValid('unknown-theme', true), 'Unknown palette must be rejected');

assertTrue(ThemeResolver::isValidHex('#1a2b3c'), 'Valid 6-digit hex must pass');
assertTrue(!ThemeResolver::isValidHex('#fff'), '3-digit hex must be rejected');
assertTrue(!ThemeResolver::isValidHex('#112233; background: red'), 'CSS injection payload must be rejected');
assertSame('59, 130, 246', ThemeResolver::hexToRgb('#3b82f6'), 'hexToRgb must convert #3b82f6 accurately');
assertSame('#ffffff', ThemeResolver::contrastForeground('#111827'), 'Dark background must yield white text');
assertSame('#111827', ThemeResolver::contrastForeground('#f9fafb'), 'Light background must yield dark text');

// 3. Precedence & Company/Profile resolution tests
$sampleConfig = [
    'company_name'           => 'Acme',
    'company_base_mode'      => 'dark',
    'company_primary'        => '#0f62fe',
    'company_secondary'      => '#38bdf8',
    'company_sidebar_bg'     => '#0b192c',
    'company_sidebar_fg'     => '#f1f5f9',
    'global_default_palette' => 'aurora-nord',
    'profile_rules'          => [
        1 => [
            'palette'            => 'aurora-latte',
            'use_company_colors' => true,
            'primary'            => '',
            'secondary'          => '',
            'sidebar_bg'         => '',
            'sidebar_fg'         => '',
        ],
        4 => [
            'palette'            => 'aurora-company',
            'use_company_colors' => false,
            'primary'            => '#e11d48',
            'secondary'          => '',
            'sidebar_bg'         => '#1f1018',
            'sidebar_fg'         => '',
        ],
    ],
];

// 3a. Profile #1 without user override -> Latte tinted with company colors
$resProfile1 = ThemeResolver::resolve('', 1, $sampleConfig);
assertSame('profile', $resProfile1['source'], 'No user override should resolve from profile');
assertSame('aurora-latte', $resProfile1['palette'], 'Profile #1 should get Catppuccin Latte');
assertSame(false, $resProfile1['dark'], 'Catppuccin Latte is light');
assertSame('#0f62fe', $resProfile1['css_vars']['--tblr-primary'] ?? '', 'Company primary should tint profile #1');
assertSame('#0b192c', $resProfile1['css_vars']['--glpi-mainmenu-bg'] ?? '', 'Company sidebar should tint profile #1');

// 3b. Profile #4 (Super-Admin) without user override -> Company Brand + custom crimson overrides
$resProfile4 = ThemeResolver::resolve('', 4, $sampleConfig);
assertSame('profile', $resProfile4['source'], 'Profile #4 should resolve from profile rule');
assertSame('aurora-company', $resProfile4['palette'], 'Profile #4 should use aurora-company');
assertSame('#e11d48', $resProfile4['css_vars']['--tblr-primary'] ?? '', 'Profile #4 custom primary overrides company primary');
assertSame('#38bdf8', $resProfile4['css_vars']['--tblr-link-color'] ?? '', 'Profile #4 keeps company secondary when not overridden');
assertSame('#1f1018', $resProfile4['css_vars']['--glpi-mainmenu-bg'] ?? '', 'Profile #4 custom sidebar_bg applies');
assertSame('#ffffff', $resProfile4['css_vars']['--glpi-mainmenu-fg'] ?? '', 'Auto-contrast sidebar_fg computed for dark custom sidebar');

// 3c. Explicit user preference ALWAYS overrides profile rule and drops profile color overrides!
$resUserOverride = ThemeResolver::resolve('aurora-dracula', 4, $sampleConfig);
assertSame('user', $resUserOverride['source'], 'Explicit user choice must win over profile rule');
assertSame('aurora-dracula', $resUserOverride['palette'], 'User Dracula choice must be active');
assertSame([], $resUserOverride['css_vars'], 'Profile color overrides must NOT bleed into user personal theme');
assertSame('aurora-company', $resUserOverride['profile_default']['palette'], 'Profile default must still be exposed for reset button');
assertSame('Acme Brand', $resUserOverride['company_label'], 'Company brand label must reflect company_name');

// 3d. Explicit user preference for built-in GLPI palette is respected
$resBuiltinUser = ThemeResolver::resolve('auror', 1, $sampleConfig);
assertSame('user', $resBuiltinUser['source'], 'Built-in GLPI user palette must not be overwritten');
assertSame('auror', $resBuiltinUser['palette'], 'Built-in GLPI palette must be preserved');

// 3e. Explicit user preference for aurora-company uses company_vars
$resCompanyUser = ThemeResolver::resolve('aurora-company', 1, $sampleConfig);
assertSame('user', $resCompanyUser['source'], 'User choice of aurora-company has source=user');
assertSame('#0f62fe', $resCompanyUser['css_vars']['--tblr-primary'] ?? '', 'User aurora-company choice receives company primary');

// 3f. Profile without rule falls back to global_default_palette
$resGlobal = ThemeResolver::resolve('', 99, $sampleConfig);
assertSame('global', $resGlobal['source'], 'Unconfigured profile must inherit global default');
assertSame('aurora-nord', $resGlobal['palette'], 'Global default Nord must apply');

// 4. Generated Company Brand SCSS (dark & light)
$darkScss = ThemeResolver::renderCompanyScss($sampleConfig);
assertTrue(str_contains($darkScss, '$is-dark: true;'), 'Dark company SCSS must include $is-dark: true');
assertTrue(str_contains($darkScss, ':root[data-glpi-theme="aurora-company"]'), 'Company SCSS must target aurora-company');
assertTrue(str_contains($darkScss, '--tblr-primary: #0f62fe;'), 'Company SCSS must embed primary color');

$lightConfig = $sampleConfig;
$lightConfig['company_base_mode'] = 'light';
$lightScss = ThemeResolver::renderCompanyScss($lightConfig);
assertTrue(!str_contains($lightScss, '$is-dark: true;'), 'Light company SCSS must NOT declare $is-dark: true');
assertTrue(str_contains($lightScss, 'color-scheme: light;'), 'Light company SCSS must declare light color-scheme');

// 5. ConfigForm validation
$validPost = [
    'company_name'           => 'Acme',
    'company_base_mode'      => 'light',
    'company_primary'        => '#0F62FE',
    'company_secondary'      => '#2563EB',
    'company_sidebar_bg'     => '#0B192C',
    'company_sidebar_fg'     => '#F8FAFC',
    'global_default_palette' => 'aurora-company',
    'profiles'               => [
        '1' => [
            'palette'               => 'aurora-latte',
            'use_company_colors'    => '1',
            'custom_colors_enabled' => '',
            'primary'               => '#ff0000', // ignored because custom_colors_enabled is unchecked
        ],
        '4' => [
            'palette'               => 'aurora-tokyo-night',
            'use_company_colors'    => '',
            'custom_colors_enabled' => '1',
            'primary'               => '#E11D48',
            'secondary'             => '#FB7185',
            'sidebar_bg'            => '#1F1018',
            'sidebar_fg'            => '#FFE4E6',
        ],
        '999' => [
            'palette' => 'aurora-nord', // unknown profile ID must be ignored
        ],
    ],
];
$formOk = ConfigForm::validate($validPost, [1, 4]);
assertSame([], $formOk['errors'], 'Valid config form submission must produce zero errors');
assertSame('#0f62fe', $formOk['values']['company_primary'], 'Primary hex must be normalized to lowercase');
$decodedRules = Settings::decodeProfileRules($formOk['values']['profile_rules']);
assertSame([1, 4], array_keys($decodedRules), 'Only valid configured profile IDs must be stored');
assertSame('', $decodedRules[1]['primary'], 'Disabled custom profile pickers must not be stored');
assertSame('#e11d48', $decodedRules[4]['primary'], 'Enabled custom profile primary must be normalized and stored');

$badPost = [
    'company_name'           => str_repeat('A', 65),
    'company_base_mode'      => 'neon',
    'company_primary'        => 'red',
    'company_secondary'      => '#123456',
    'company_sidebar_bg'     => '#123456',
    'company_sidebar_fg'     => '#123456',
    'global_default_palette' => '../hack',
    'profiles'               => [
        '1' => [
            'palette'               => 'aurora-nord',
            'custom_colors_enabled' => '1',
            'primary'               => 'javascript:alert(1)',
        ],
    ],
];
$formBad = ConfigForm::validate($badPost, [1]);
assertTrue(count($formBad['errors']) >= 5, 'Malformed config submission must collect all validation errors');

// 6. ThemeInstaller install, syncCompanyPalette, uninstall & fail-open
$tmpDir = sys_get_temp_dir() . '/aurora-themes-test-' . bin2hex(random_bytes(6));
mkdir($tmpDir, 0755, true);
file_put_contents($tmpDir . '/custom-company.scss', ':root[data-glpi-theme="custom-company"] {}');
file_put_contents($tmpDir . '/aurora-catppuccin-mocha.scss', '/* legacy */');

$installer = new ThemeInstaller($palettesDir, $tmpDir);
$installResult = $installer->install($sampleConfig);
assertSame(6, count($installResult['installed']), 'Installer must install 5 static + 1 company SCSS files');
assertSame([], $installResult['errors'], 'Installer must report zero errors on writable dir');
assertTrue(is_file($tmpDir . '/aurora-mocha.scss'), 'Installed static SCSS file must exist');
assertTrue(!is_file($tmpDir . '/aurora-catppuccin-mocha.scss'), 'Installer must clean up legacy >20-char SCSS files');
assertTrue(is_file($tmpDir . '/aurora-company.scss'), 'Generated aurora-company.scss must exist');
assertTrue(
    str_contains((string) file_get_contents($tmpDir . '/aurora-company.scss'), '#0f62fe'),
    'Installed aurora-company.scss must contain configured primary color'
);
assertTrue(is_file($tmpDir . '/custom-company.scss'), 'Pre-existing custom theme must remain untouched');

$syncResult = $installer->syncCompanyPalette($lightConfig);
assertTrue($syncResult['written'], 'syncCompanyPalette must succeed');
assertTrue(
    str_contains((string) file_get_contents($tmpDir . '/aurora-company.scss'), 'color-scheme: light;'),
    'syncCompanyPalette must update aurora-company.scss in place'
);

$uninstallResult = $installer->uninstall();
assertSame(6, count($uninstallResult['removed']), 'Uninstaller must remove all 6 Aurora SCSS files');
assertSame([], $uninstallResult['errors'], 'Uninstaller must report zero errors');
assertTrue(!is_file($tmpDir . '/aurora-company.scss'), 'Removed company SCSS file must no longer exist');
assertTrue(is_file($tmpDir . '/custom-company.scss'), 'Uninstaller must never delete unrelated custom themes');

// Fail-open on read-only directory
chmod($tmpDir, 0555);
$roResult = $installer->install($sampleConfig);
chmod($tmpDir, 0755);
assertSame([], $roResult['installed'], 'Read-only directory must install 0 files');
assertTrue(count($roResult['errors']) > 0, 'Read-only directory must return structured error without throwing');

@unlink($tmpDir . '/custom-company.scss');
@rmdir($tmpDir);

// 7. Reduced-motion accessibility check
$animCss = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-animations.css');
assertTrue(
    str_contains($animCss, 'prefers-reduced-motion: reduce'),
    'aurora-animations.css must respect prefers-reduced-motion'
);

// 8. Multi-entity inheritance, profile + entity interaction, and tab form validation
$multiEntityConfig = $sampleConfig;
$multiEntityConfig['entity_rules'] = [
    0 => [
        'palette'            => 'aurora-company',
        'brand_name'         => 'Holding Group',
        'base_mode'          => 'dark',
        'use_company_colors' => true,
        'primary'            => '',
        'secondary'          => '',
        'sidebar_bg'         => '',
        'sidebar_fg'         => '',
    ],
    5 => [
        'palette'            => 'aurora-company',
        'brand_name'         => 'Subsidiary B',
        'base_mode'          => 'light',
        'use_company_colors' => false,
        'primary'            => '#16a34a',
        'secondary'          => '#0d9488',
        'sidebar_bg'         => '#052e16',
        'sidebar_fg'         => '#dcfce7',
    ],
];

// 8a. Child entity 12 inherits from parent entity 5 when user has no override and profile has no rule
$resSubEntity = ThemeResolver::resolve('', 99, $multiEntityConfig, [12, 5, 0]);
assertSame('entity', $resSubEntity['source'], 'Child entity without direct rule must resolve from parent entity');
assertSame(5, $resSubEntity['matched_entity_id'], 'Matched entity ID must be nearest configured ancestor (5)');
assertSame('aurora-company', $resSubEntity['palette'], 'Child entity inherits Subsidiary B palette');
assertSame('light', $resSubEntity['company_mode'], 'Subsidiary B light mode must propagate');
assertSame(false, $resSubEntity['dark'], 'Light entity company palette must set dark=false');
assertSame('Subsidiary B Brand', $resSubEntity['company_label'], 'Entity brand label must propagate');
assertSame('#16a34a', $resSubEntity['css_vars']['--tblr-primary'] ?? '', 'Entity primary color must apply');

// 8b. Profile #1 (Latte + use_company_colors) inside Subsidiary B gets Subsidiary B's green brand tint!
$resProfileInEntity = ThemeResolver::resolve('', 1, $multiEntityConfig, [12, 5, 0]);
assertSame('profile', $resProfileInEntity['source'], 'Profile rule takes precedence over entity palette');
assertSame('aurora-latte', $resProfileInEntity['palette'], 'Profile #1 keeps Catppuccin Latte');
assertSame('aurora-mocha', PaletteRegistry::normalizeLegacyId('aurora-catppuccin-mocha'), 'Legacy mocha ID must migrate transparently');
assertSame('aurora-latte', PaletteRegistry::normalizeLegacyId('aurora-catppuccin-latte'), 'Legacy latte ID must migrate transparently');
assertSame('#16a34a', $resProfileInEntity['css_vars']['--tblr-primary'] ?? '', 'use_company_colors tints profile with active entity brand primary');
assertSame('#052e16', $resProfileInEntity['css_vars']['--glpi-mainmenu-bg'] ?? '', 'use_company_colors tints profile with active entity sidebar');

// 8c. Explicit user override STILL beats both profile and entity rules
$resUserBeatsAll = ThemeResolver::resolve('aurora-nord', 1, $multiEntityConfig, [12, 5, 0]);
assertSame('user', $resUserBeatsAll['source'], 'User preference must override both profile and entity');
assertSame('aurora-nord', $resUserBeatsAll['palette'], 'User Nord choice wins');
assertSame([], $resUserBeatsAll['css_vars'], 'No entity/profile CSS vars leak into user Nord theme');

// 8d. Explicit user choice of aurora-company adapts to Subsidiary B's brand colors
$resUserCompanyInSub = ThemeResolver::resolve('aurora-company', 99, $multiEntityConfig, [12, 5, 0]);
assertSame('user', $resUserCompanyInSub['source'], 'User choice of aurora-company has source=user');
assertSame('#16a34a', $resUserCompanyInSub['css_vars']['--tblr-primary'] ?? '', 'User aurora-company choice adopts active entity primary');

// 8e. decodeEntityRules accepts Root Entity (0) and rejects negative IDs
$decodedEntities = Settings::decodeEntityRules(json_encode([
    '-1' => ['palette' => 'aurora-nord'],
    '0'  => ['palette' => 'aurora-company', 'brand_name' => 'Root Corp', 'base_mode' => 'light'],
    '5'  => ['palette' => 'aurora-tokyo-night', 'primary' => '#16A34A'],
]));
assertSame([0, 5], array_keys($decodedEntities), 'decodeEntityRules must accept entity 0 and reject negative IDs');
assertSame('#16a34a', $decodedEntities[5]['primary'], 'Entity hex colors must be normalized to lowercase');

// 8f. ConfigForm::validateSingleEntityRule (inherit vs custom & error rejection)
$entityInherit = ConfigForm::validateSingleEntityRule(['entity_mode' => 'inherit', 'palette' => 'aurora-nord'], 5);
assertSame(null, $entityInherit['rule'], 'Sub-entity set to inherit must return null rule');
assertSame([], $entityInherit['errors'], 'Sub-entity inherit must have zero errors');

$entityCustomOk = ConfigForm::validateSingleEntityRule([
    'entity_mode'           => 'custom',
    'palette'               => 'aurora-company',
    'brand_name'            => 'Subsidiary B',
    'base_mode'             => 'light',
    'use_company_colors'    => '1',
    'custom_colors_enabled' => '1',
    'primary'               => '#16A34A',
    'secondary'             => '#0D9488',
    'sidebar_bg'            => '#052E16',
    'sidebar_fg'            => '#DCFCE7',
], 5);
assertSame([], $entityCustomOk['errors'], 'Valid entity tab form must pass');
assertSame('#16a34a', $entityCustomOk['rule']['primary'] ?? '', 'Entity primary must be stored');

$entityCustomBad = ConfigForm::validateSingleEntityRule([
    'entity_mode'           => 'custom',
    'palette'               => 'bad-palette',
    'brand_name'            => str_repeat('X', 70),
    'base_mode'             => 'ultra',
    'custom_colors_enabled' => '1',
    'primary'               => 'not-a-color',
], 5);
assertTrue(count($entityCustomBad['errors']) >= 4, 'Invalid entity tab form must report all errors');

// 8g. GLPI 11/12 compatibility invariant: tabs must not redeclare $rightname
$entityTabSrc = (string) file_get_contents(dirname(__DIR__) . '/src/EntityTab.php');
$profileTabSrc = (string) file_get_contents(dirname(__DIR__) . '/src/ProfileTab.php');
assertTrue(!preg_match('/static\s+(?:string\s+)?\$rightname/', $entityTabSrc), 'EntityTab must not redeclare $rightname (GLPI 11/12 compat)');
assertTrue(!preg_match('/static\s+(?:string\s+)?\$rightname/', $profileTabSrc), 'ProfileTab must not redeclare $rightname (GLPI 11/12 compat)');

// 9. GLPI 12 compatibility regressions:
//    - Hooks::CSRF_COMPLIANT was removed in GLPI 12 (throwing in plugin_init_* skipped hook.php!)
//    - Plugin::getWebDir() was removed in GLPI 12 (must guard with method_exists or use root_doc)
//    - ThemeManager parses `/* theme-name: ... */` for human-readable custom palette names
$phpFiles = array_merge(
    [dirname(__DIR__) . '/setup.php', dirname(__DIR__) . '/hook.php'],
    glob(dirname(__DIR__) . '/src/*.php') ?: [],
    glob(dirname(__DIR__) . '/front/*.php') ?: [],
    glob(dirname(__DIR__) . '/ajax/*.php') ?: []
);
foreach ($phpFiles as $phpFile) {
    $src = (string) file_get_contents($phpFile);
    $rel = basename($phpFile);
    assertTrue(
        !str_contains($src, 'CSRF_COMPLIANT'),
        "{$rel} must not reference Hooks::CSRF_COMPLIANT (removed in GLPI 12)"
    );
    if (str_contains($src, '::getWebDir(')) {
        assertTrue(
            false,
            "{$rel} must not call Plugin::getWebDir() (removed in GLPI 12 and broken on GLPI 11 for out-of-tree GLPI_MARKETPLACE_DIR such as /var/lib/GLPI/marketplace)"
        );
    }
}

foreach ($staticPalettes as $id => $meta) {
    $scss = (string) file_get_contents($palettesDir . '/' . $meta['file']);
    assertTrue(
        preg_match('/^\/\*\s*theme-name:\s*' . preg_quote($meta['name'], '/') . '\s*\*\//m', $scss) === 1,
        "SCSS for {$id} must declare /* theme-name: {$meta['name']} */ for GLPI ThemeManager"
    );
}
assertTrue(
    preg_match('/^\/\*\s*theme-name:\s*Acme Brand\s*\*\//m', $darkScss) === 1,
    'renderCompanyScss must declare /* theme-name: <Company> Brand */ for GLPI ThemeManager'
);

// 10. WebsiteColorExtractor: SSRF protection, CSS parsing, and brand role assignment
$publicDns = static fn(string $host): array => ['93.184.216.34'];
$mixedDns = static fn(string $host): array => ['93.184.216.34', '169.254.169.254'];

assertTrue(WebsiteColorExtractor::validateTargetUrl('https://example.com', $publicDns)['ok'], 'Public HTTPS URL must be accepted');
assertTrue(WebsiteColorExtractor::validateTargetUrl('example.com', $publicDns)['ok'], 'Bare public domain should default to https:// and pass');
assertSame('https://example.com', WebsiteColorExtractor::validateTargetUrl('example.com', $publicDns)['url'] ?? '', 'Bare domain must normalize to https://');

$blockedUrls = [
    'file:///etc/passwd',
    'ftp://example.com/style.css',
    'gopher://127.0.0.1:6379/',
    'https://user:pass@example.com/',
    'https://example.com:8080/',
    'http://localhost/',
    'https://intranet.local/',
    'https://metadata.internal/',
    'http://127.0.0.1/',
    'http://10.0.0.5/',
    'http://172.16.0.1/',
    'http://192.168.1.1/',
    'http://169.254.169.254/latest/meta-data/',
    'http://100.64.0.1/',
    'http://[::1]/',
    'http://[fc00::1]/',
];
foreach ($blockedUrls as $badUrl) {
    assertTrue(!WebsiteColorExtractor::validateTargetUrl($badUrl, $publicDns)['ok'], "SSRF check must block {$badUrl}");
}
assertTrue(!WebsiteColorExtractor::validateTargetUrl('https://rebind.example.com', $mixedDns)['ok'], 'Host resolving to any private/metadata IP must be blocked');
assertTrue(!WebsiteColorExtractor::isPublicIp('::ffff:127.0.0.1'), 'IPv4-mapped loopback IPv6 must be blocked');
assertTrue(WebsiteColorExtractor::isPublicIp('93.184.216.34'), 'Public IPv4 must pass');

// Color normalization
assertSame('#0f62fe', WebsiteColorExtractor::normalizeCssColor('#0F62FE'), '6-digit hex normalization');
assertSame('#ff00aa', WebsiteColorExtractor::normalizeCssColor('#f0a'), '3-digit hex expansion');
assertSame('#0f62fe', WebsiteColorExtractor::normalizeCssColor('rgb(15, 98, 254)'), 'rgb() normalization');
assertSame('#0f62fe', WebsiteColorExtractor::normalizeCssColor('rgba(15, 98, 254, 0.85)'), 'opaque rgba() normalization');
assertSame(null, WebsiteColorExtractor::normalizeCssColor('rgba(15, 98, 254, 0.1)'), 'near-transparent rgba() must be ignored');
assertSame('#0080ff', WebsiteColorExtractor::normalizeCssColor('hsl(210, 100%, 50%)'), 'hsl() conversion');

// Relative URL resolution
assertSame('https://acme.test/assets/app.css', WebsiteColorExtractor::resolveRelativeUrl('https://acme.test/pages/home', '/assets/app.css'), 'Root-relative URL');
assertSame('https://cdn.acme.test/app.css', WebsiteColorExtractor::resolveRelativeUrl('https://acme.test/', '//cdn.acme.test/app.css'), 'Protocol-relative URL');
assertSame('https://acme.test/pages/main.css', WebsiteColorExtractor::resolveRelativeUrl('https://acme.test/pages/index.html', 'main.css'), 'Directory-relative URL');
assertSame(null, WebsiteColorExtractor::resolveRelativeUrl('https://acme.test/', 'javascript:alert(1)'), 'javascript: URL rejected');

// Full HTML + CSS extraction (light site with dark branded header)
$sampleHtml = <<<HTML
<!doctype html>
<html>
<head>
  <title>Welcome to Acme Cloud | Acme Cloud</title>
  <meta property="og:site_name" content="Acme Cloud">
  <meta name="theme-color" content="#0f62fe">
  <style>
    :root { --brand-primary: #0f62fe; --brand-accent: #14b8a6; }
    body { background-color: #ffffff; color: #111827; }
    header.navbar { background-color: #0b192c; }
  </style>
</head>
<body><button class="btn-primary" style="background:#0f62fe">Go</button></body>
</html>
HTML;
$extractedLight = WebsiteColorExtractor::analyzeDocument($sampleHtml, [], [], 'https://acme.test');
assertTrue($extractedLight['ok'], 'Sample HTML extraction must succeed');
assertSame('Acme Cloud', $extractedLight['brand_name'] ?? '', 'og:site_name must be extracted');
assertSame('light', $extractedLight['base_mode'] ?? '', 'White body background must detect light mode');
assertSame('#0f62fe', $extractedLight['primary'] ?? '', 'Meta theme-color & --brand-primary must win as primary');
assertSame('#14b8a6', $extractedLight['secondary'] ?? '', 'Distinct --brand-accent must win as secondary');
assertSame('#0b192c', $extractedLight['sidebar_bg'] ?? '', 'Dark navbar background must be picked for sidebar_bg');
assertSame('#f8fafc', $extractedLight['sidebar_fg'] ?? '', 'Dark sidebar must receive light foreground');
assertTrue(count($extractedLight['swatches'] ?? []) >= 3, 'Detected swatches list must be populated');

// Single-color dark site derives harmonious secondary & sidebar
$singleColorHtml = '<html><head><title>Crimson Studio — Home</title><style>:root{--primary:#e11d48;}body{background:#0f172a;}</style></head><body></body></html>';
$extractedDark = WebsiteColorExtractor::analyzeDocument($singleColorHtml, [], [], 'https://crimson.test');
assertTrue($extractedDark['ok'], 'Single-color dark site must succeed');
assertSame('dark', $extractedDark['base_mode'] ?? '', 'Dark body background must detect dark mode');
assertSame('#e11d48', $extractedDark['primary'] ?? '', 'Primary must be #e11d48');
assertTrue(
    ThemeResolver::isValidHex((string) ($extractedDark['secondary'] ?? '')) && $extractedDark['secondary'] !== '#e11d48',
    'Monochromatic site must derive a distinct valid secondary hex'
);
assertTrue(
    ThemeResolver::isValidHex((string) ($extractedDark['sidebar_bg'] ?? '')),
    'Missing navbar color must derive a valid harmonious sidebar_bg'
);

// Empty HTML returns clean failure
$extractedEmpty = WebsiteColorExtractor::analyzeDocument('<html><body>Hello</body></html>');
assertTrue(!$extractedEmpty['ok'], 'Page with zero colors must return ok=false');

// 11. Aesthetic list sorting configuration validation
$sortValidPost = $validPost + [
    'list_sort_submitted' => '1',
    'default_list_sort'   => 'most_used',
    'list_sort_menus'     => '1',
    'list_sort_cards'     => '1',
    'list_sort_tables'    => '',
];
$sortOk = ConfigForm::validate($sortValidPost, [1, 4]);
assertSame([], $sortOk['errors'], 'Valid list sorting config must pass');
assertSame('most_used', $sortOk['values']['default_list_sort'], 'Valid default_list_sort must be stored');
assertSame('1', $sortOk['values']['list_sort_menus'], 'Checked menus scope must store 1');
assertSame('0', $sortOk['values']['list_sort_tables'], 'Unchecked tables scope must store 0');
assertSame('0', $sortOk['values']['list_sort_enabled'], 'Unchecked list_sort_enabled must default to 0 (disabled)');

$sortEnabledOk = ConfigForm::validate($sortValidPost + ['list_sort_enabled' => '1'], [1, 4]);
assertSame([], $sortEnabledOk['errors'], 'Valid global config with list_sort_enabled=1 must pass');
assertSame('1', $sortEnabledOk['values']['list_sort_enabled'], 'Checked list_sort_enabled must store 1');

$sortBadPost = $validPost + ['default_list_sort' => 'sql_injection'];
$sortBad = ConfigForm::validate($sortBadPost, [1, 4]);
assertTrue(count($sortBad['errors']) >= 1, 'Unknown default_list_sort must be rejected');

// 11b. Per-user list sorting preferences (disabled by default in both general & user config, menus-only)
assertSame('0', Settings::DEFAULTS['list_sort_enabled'], 'General config must disable list sorting by default');
assertSame('0', Settings::DEFAULTS['list_sort_cards'], 'General config must disable card sorting');
assertSame('0', Settings::DEFAULTS['list_sort_tables'], 'General config must disable table sorting');
assertSame(false, Settings::USER_LIST_SORT_DEFAULTS['enabled'], 'User config must disable list sorting by default');
assertSame(false, Settings::USER_LIST_SORT_DEFAULTS['cards'], 'User config must disable card sorting');
assertSame(false, Settings::USER_LIST_SORT_DEFAULTS['tables'], 'User config must disable table sorting');

$defaultResolved = Settings::resolveListSort(Settings::structured(), Settings::USER_LIST_SORT_DEFAULTS);
assertSame(false, $defaultResolved['enabled'], 'Sorting must be disabled by default when both general and user config are untouched');
assertSame('default', $defaultResolved['mode'], 'Effective mode must be default when disabled');
assertSame(false, $defaultResolved['scopes']['menus'], 'Menus scope must be inactive when sorting is disabled');
assertSame(false, $defaultResolved['scopes']['cards'], 'Cards scope must be inactive when sorting is disabled');
assertSame(false, $defaultResolved['scopes']['tables'], 'Tables scope must be inactive when sorting is disabled');

$globalOnConfig = array_merge(Settings::structured(), [
    'list_sort_enabled' => true,
    'default_list_sort' => 'most_used',
    'list_sort_menus'   => true,
    'list_sort_cards'   => true,
    'list_sort_tables'  => true,
]);
$onlyGlobalOn = Settings::resolveListSort($globalOnConfig, Settings::USER_LIST_SORT_DEFAULTS);
assertSame(false, $onlyGlobalOn['enabled'], 'Enabling general config alone must keep sorting disabled for users who have not opted in');
assertSame('default', $onlyGlobalOn['mode'], 'User with disabled preference must stay in GLPI default mode');

$onlyUserOn = Settings::resolveListSort(Settings::structured(), [
    'enabled' => true,
    'mode'    => 'alpha_asc',
    'menus'   => true,
    'cards'   => true,
    'tables'  => true,
]);
assertSame(false, $onlyUserOn['enabled'], 'User opt-in must stay inactive when general config is disabled');

$bothOnInherit = Settings::resolveListSort($globalOnConfig, [
    'enabled' => true,
    'mode'    => '',
    'menus'   => true,
    'cards'   => true,
    'tables'  => true,
]);
assertSame(true, $bothOnInherit['enabled'], 'Sorting activates when both general and user config are enabled');
assertSame('most_used', $bothOnInherit['mode'], 'Empty user mode inherits global default_list_sort');
assertSame(true, $bothOnInherit['scopes']['menus'], 'Allowed menus scope is active');
assertSame(false, $bothOnInherit['scopes']['cards'], 'Cards scope must always remain disabled even if legacy config has true');
assertSame(false, $bothOnInherit['scopes']['tables'], 'Tables scope must always remain disabled even if legacy config has true');

$bothOnCustom = Settings::resolveListSort($globalOnConfig, [
    'enabled' => true,
    'mode'    => 'alpha_asc',
    'menus'   => true,
    'cards'   => true,
    'tables'  => true,
]);
assertSame('alpha_asc', $bothOnCustom['mode'], 'Explicit user mode overrides global default');
assertSame(false, $bothOnCustom['scopes']['cards'], 'Cards scope stays disabled');
assertSame(false, $bothOnCustom['scopes']['tables'], 'Tables scope stays disabled');

$decodedUser = Settings::decodeUserListSort('{"enabled":true,"mode":"recently_used","menus":true,"cards":true,"tables":true}');
assertSame(true, $decodedUser['enabled'], 'decodeUserListSort preserves enabled=true');
assertSame('recently_used', $decodedUser['mode'], 'decodeUserListSort preserves valid mode');
assertSame(false, $decodedUser['cards'], 'decodeUserListSort forces legacy cards=true to false');
assertSame(false, $decodedUser['tables'], 'decodeUserListSort forces legacy tables=true to false');

$decodedBad = Settings::decodeUserListSort('{"enabled":true,"mode":"../evil"}');
assertSame('', $decodedBad['mode'], 'decodeUserListSort strips invalid mode');
assertSame(false, Settings::decodeUserListSort('not-json')['enabled'], 'Malformed user JSON fails closed to disabled');

$userFormDefault = ConfigForm::validateUserListSort(['scopes_submitted' => '1', 'menus' => '1', 'cards' => '1', 'tables' => '1']);
assertSame([], $userFormDefault['errors'], 'Valid disabled user form passes');
assertSame(false, $userFormDefault['pref']['enabled'], 'Unchecked user enabled switch saves false');
assertSame(true, $userFormDefault['pref']['menus'], 'Menus scope stays true');
assertSame(false, $userFormDefault['pref']['cards'], 'validateUserListSort always forces cards=false');
assertSame(false, $userFormDefault['pref']['tables'], 'validateUserListSort always forces tables=false');

$globalFormValidated = ConfigForm::validate($validPost + ['list_sort_submitted' => '1', 'list_sort_cards' => '1', 'list_sort_tables' => '1'], [1, 4]);
assertSame('0', $globalFormValidated['values']['list_sort_cards'], 'ConfigForm::validate forces list_sort_cards=0');
assertSame('0', $globalFormValidated['values']['list_sort_tables'], 'ConfigForm::validate forces list_sort_tables=0');
assertSame('1', $globalFormValidated['values']['list_sort_menus'], 'ConfigForm::validate keeps list_sort_menus=1');

$userFormInvalid = ConfigForm::validateUserListSort(['enabled' => '1', 'mode' => 'drop_table']);
assertTrue(count($userFormInvalid['errors']) >= 1, 'Invalid user list sort mode is rejected');

// 12. WCAG 2.1 contrast audit across all palettes (prevents grey-on-grey regressions in GLPI 11/12)
$wcagLuminance = static function (string $hex): float {
    $channels = [
        hexdec(substr($hex, 1, 2)) / 255.0,
        hexdec(substr($hex, 3, 2)) / 255.0,
        hexdec(substr($hex, 5, 2)) / 255.0,
    ];
    $lin = array_map(static fn(float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);
    return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
};
$wcagRatio = static function (string $hexA, string $hexB) use ($wcagLuminance): float {
    $l1 = $wcagLuminance($hexA);
    $l2 = $wcagLuminance($hexB);
    return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
};
$parseHexVars = static function (string $css): array {
    $vars = [];
    if (preg_match_all('/(--[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{6})\b/', $css, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $vars[$row[1]] = strtolower($row[2]);
        }
    }
    return $vars;
};

foreach ($staticPalettes as $id => $meta) {
    $scss = (string) file_get_contents($palettesDir . '/' . $meta['file']);
    $v = $parseHexVars($scss);

    assertTrue(isset($v['--tblr-dark'], $v['--tblr-light']), "{$id} must define --tblr-dark and --tblr-light for GLPI 11/12 gray scale");
    assertTrue(isset($v['--glpi-tabs-bg'], $v['--glpi-timeline-fup-bg']), "{$id} must define GLPI tabs and timeline tokens");

    $surface = $v['--tblr-bg-surface'] ?? '#000000';
    $bodyFg = $v['--tblr-body-color'] ?? '#000000';
    $secondaryFg = $v['--tblr-secondary'] ?? '#000000';
    $mutedFg = $v['--tblr-muted'] ?? '#000000';
    $linkFg = $v['--tblr-link-color'] ?? '#000000';
    $menuBg = $v['--glpi-mainmenu-bg'] ?? '#000000';
    $menuFg = $v['--glpi-mainmenu-fg'] ?? '#000000';

    assertTrue($wcagRatio($bodyFg, $surface) >= 7.0, "{$id}: body-color ({$bodyFg}) vs bg-surface ({$surface}) must be >= 7.0:1 (got " . round($wcagRatio($bodyFg, $surface), 2) . ')');
    assertTrue($wcagRatio($secondaryFg, $surface) >= 5.0, "{$id}: --tblr-secondary ({$secondaryFg}) vs bg-surface ({$surface}) must be >= 5.0:1 for GLPI icons/headers (got " . round($wcagRatio($secondaryFg, $surface), 2) . ')');
    assertTrue($wcagRatio($mutedFg, $surface) >= 4.5, "{$id}: --tblr-muted ({$mutedFg}) vs bg-surface ({$surface}) must be >= 4.5:1 WCAG AA (got " . round($wcagRatio($mutedFg, $surface), 2) . ')');
    assertTrue($wcagRatio($linkFg, $surface) >= 4.5, "{$id}: --tblr-link-color ({$linkFg}) vs bg-surface ({$surface}) must be >= 4.5:1 WCAG AA (got " . round($wcagRatio($linkFg, $surface), 2) . ')');
    assertTrue($wcagRatio($menuFg, $menuBg) >= 6.0, "{$id}: mainmenu-fg ({$menuFg}) vs mainmenu-bg ({$menuBg}) must be >= 6.0:1 (got " . round($wcagRatio($menuFg, $menuBg), 2) . ')');

    $thBg = $v['--aurora-th-bg'] ?? '#000000';
    $thFg = $v['--aurora-th-fg'] ?? '#000000';
    $iconFg = $v['--aurora-icon-fg'] ?? '#000000';
    assertTrue($wcagRatio($thFg, $thBg) >= 7.0, "{$id}: table header ({$thFg}) vs ({$thBg}) must be >= 7.0:1 (got " . round($wcagRatio($thFg, $thBg), 2) . ')');
    assertTrue($wcagRatio($iconFg, $surface) >= 6.0, "{$id}: toolbar icons ({$iconFg}) vs surface ({$surface}) must be >= 6.0:1 (got " . round($wcagRatio($iconFg, $surface), 2) . ')');
}

// Verify generated Company Brand SCSS (dark & light) also meet WCAG AA+ contrast
foreach (['company-dark' => $darkScss, 'company-light' => $lightScss] as $label => $genScss) {
    $v = $parseHexVars($genScss);
    $surface = $v['--tblr-bg-surface'] ?? '#000000';
    assertTrue($wcagRatio($v['--tblr-secondary'] ?? '#000000', $surface) >= 5.0, "{$label}: --tblr-secondary must be >= 5.0:1");
    assertTrue($wcagRatio($v['--tblr-muted'] ?? '#000000', $surface) >= 4.5, "{$label}: --tblr-muted must be >= 4.5:1");
    assertTrue($wcagRatio($v['--aurora-th-fg'] ?? '#000000', $v['--aurora-th-bg'] ?? '#000000') >= 7.0, "{$label}: table header contrast must be >= 7.0:1");
}

// 13. Regression guards for joined corners (.btn-group, .input-group, .tab-content, .timeline-content)
$designCss = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-design.css');
assertTrue(
    !preg_match('/\.btn-primary\s*\{[^}]*\bborder-radius\s*:/s', $designCss),
    'aurora-design.css must not hardcode border-radius on .btn-primary (breaks .btn-group split buttons)'
);
assertTrue(
    !preg_match('/\.select2-selection--single[^{]*\{[^}]*\bborder-radius\s*:/s', $designCss),
    'aurora-design.css must not hardcode border-radius on .select2-selection--single (breaks .input-group)'
);
assertTrue(
    !preg_match('/\]\s*\.card\s*\{[^}]*\bborder-radius\s*:/s', $designCss),
    'aurora-design.css must use --tblr-card-border-radius instead of hardcoding border-radius on .card (breaks .tab-content)'
);
assertTrue(
    str_contains($designCss, '.timeline-content:not(.t-right)') && str_contains($designCss, '.timeline-content.t-right'),
    'aurora-design.css must preserve squared speech-bubble arrow corners on .timeline-content'
);
assertTrue(
    !preg_match('/\.global-search\s+\.input-group\s*[,{]/', $designCss),
    'aurora-design.css must not wrap .global-search .input-group with a duplicate outer border'
);
assertTrue(
    str_contains($designCss, '.select2-selection__choice__remove') && str_contains($designCss, '.accordion-button::after') && str_contains($designCss, '.fileupload .dropzone'),
    'aurora-design.css must fix Select2 remove button, dark accordion chevron, and fileupload dropzone'
);
assertTrue(
    str_contains($designCss, '.bg-body-tertiary') && str_contains($designCss, '.aurora-extractor-box') && str_contains($designCss, '.aurora-precedence-list'),
    'aurora-design.css must theme .bg-body-tertiary, .aurora-extractor-box, and .aurora-precedence-list for dark palettes'
);
$configPhpSrc = (string) file_get_contents(dirname(__DIR__) . '/front/config.php');
$entityTabSrc = (string) file_get_contents(dirname(__DIR__) . '/src/EntityTab.php');
assertTrue(
    !str_contains($configPhpSrc, 'bg-body-tertiary') && !str_contains($entityTabSrc, 'bg-body-tertiary'),
    'Config and EntityTab extractors must use .aurora-extractor-box instead of light-only .bg-body-tertiary'
);
assertTrue(
    str_contains($configPhpSrc, 'aurora-precedence-list'),
    'Config page precedence alert must render structured .aurora-precedence-list'
);

// 14. Quick-switcher placement inside GLPI's user dropdown menu (never clipped in topbar btn-group)
$switcherJs = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-switcher.js');
$switcherCss = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-switcher.css');
assertTrue(
    str_contains($switcherJs, 'user-menu-dropdown') && str_contains($switcherJs, 'aurora-switcher--user-menu'),
    'aurora-switcher.js must mount natively inside GLPI user-menu-dropdown'
);
assertTrue(
    str_contains($switcherCss, '.aurora-switcher--user-menu') && str_contains($switcherCss, '.aurora-switcher__trigger--menu'),
    'aurora-switcher.css must style the user-menu dropdown item and left-opening flyout panel'
);

// 15. Native GLPI palette tracking and clean restoration on uninstall
assertTrue(PaletteRegistry::isAuroraPalette('aurora-mocha'), 'aurora-mocha must be recognized as an Aurora palette');
assertTrue(PaletteRegistry::isAuroraPalette('aurora-company'), 'aurora-company must be recognized as an Aurora palette');
assertTrue(PaletteRegistry::isAuroraPalette('aurora-catppuccin-mocha'), 'legacy aurora-catppuccin-mocha must be recognized as an Aurora palette');
assertTrue(!PaletteRegistry::isAuroraPalette('auror'), 'Built-in GLPI auror must NOT be treated as an Aurora palette');
assertTrue(!PaletteRegistry::isAuroraPalette('auror_dark'), 'Built-in GLPI auror_dark must NOT be treated as an Aurora palette');
assertTrue(!PaletteRegistry::isAuroraPalette('midnight'), 'Built-in GLPI midnight must NOT be treated as an Aurora palette');
assertTrue(!PaletteRegistry::isAuroraPalette(''), 'Empty palette must NOT be treated as an Aurora palette');

assertSame('auror_dark', Settings::normalizeNativePalette('auror_dark'), 'Valid native palette must pass normalization');
assertSame('', Settings::normalizeNativePalette('aurora-dracula'), 'Aurora palette must never be saved as native backup');
assertSame('', Settings::normalizeNativePalette('../evil'), 'Invalid characters must be rejected by normalizeNativePalette');
assertSame('', Settings::normalizeNativePalette(str_repeat('a', 21)), 'Palette >20 chars must be rejected by normalizeNativePalette');

// Transition chain: auror_dark -> aurora-mocha -> aurora-dracula -> midnight -> aurora-nord -> uninstall
$saved = '';
$saved = Settings::computeNextNativePalette($saved, 'auror_dark', 'aurora-mocha');
assertSame('auror_dark', $saved, 'Switching from native auror_dark to aurora-mocha must remember auror_dark');
$saved = Settings::computeNextNativePalette($saved, 'aurora-mocha', 'aurora-dracula');
assertSame('auror_dark', $saved, 'Switching between Aurora palettes must preserve auror_dark');
$saved = Settings::computeNextNativePalette($saved, 'aurora-dracula', '');
assertSame('auror_dark', $saved, 'Resetting from Aurora to profile/GLPI default keeps earlier native backup');
$saved = Settings::computeNextNativePalette($saved, 'aurora-dracula', 'midnight');
assertSame('midnight', $saved, 'Switching to native midnight updates remembered native palette to midnight');
$saved = Settings::computeNextNativePalette($saved, 'midnight', 'aurora-nord');
assertSame('midnight', $saved, 'Switching from midnight to aurora-nord remembers midnight');

// Restore decisions on uninstall
assertSame(['palette' => 'midnight'], Settings::computeRestoredPalette('aurora-nord', $saved), 'User on Aurora palette must restore their last native GLPI theme');
assertSame(['palette' => null], Settings::computeRestoredPalette('aurora-mocha', ''), 'User with no prior native override must restore to NULL (GLPI default)');
assertSame(['palette' => null], Settings::computeRestoredPalette('aurora-mocha', 'aurora-dracula'), 'Corrupt Aurora backup value must fail safe to NULL');
assertSame(null, Settings::computeRestoredPalette('classic', 'midnight'), 'User already on native GLPI theme must not be touched on uninstall');
assertSame(null, Settings::computeRestoredPalette('', 'midnight'), 'User with NULL/empty palette must not be touched on uninstall');

// Clearing from a native theme to GLPI default clears the backup
assertSame('', Settings::computeNextNativePalette('auror_dark', 'auror_dark', ''), 'Clearing native auror_dark to default clears backup');

// 15b. Suspend (deactivate/uninstall) & Resume (reactivate/reinstall) Aurora palette lifecycle
assertSame('aurora-mocha', Settings::computeNextAuroraPalette('aurora-mocha'), 'Picking aurora-mocha remembers it for reactivation');
assertSame('aurora-mocha', Settings::computeNextAuroraPalette('aurora-catppuccin-mocha'), 'Legacy Aurora ID normalizes when saved for reactivation');
assertSame('', Settings::computeNextAuroraPalette('classic'), 'Explicitly switching to native GLPI theme clears saved Aurora choice');
assertSame('', Settings::computeNextAuroraPalette(''), 'Clearing palette to default clears saved Aurora choice');

assertSame(
    null,
    Settings::computeResumedPalette('classic', '', 'classic'),
    'User with no saved Aurora palette stays untouched on reactivation'
);
assertSame(
    ['palette' => 'aurora-dracula', 'native_backup' => 'auror_dark'],
    Settings::computeResumedPalette('auror_dark', 'aurora-dracula', 'auror_dark'),
    'Reactivating restores saved Aurora palette and preserves native backup'
);
assertSame(
    ['palette' => 'aurora-dracula', 'native_backup' => 'midnight'],
    Settings::computeResumedPalette('midnight', 'aurora-dracula', 'auror_dark'),
    'Reactivating captures a new native GLPI theme chosen while Aurora was disabled'
);
assertSame(
    ['palette' => 'aurora-mocha', 'native_backup' => ''],
    Settings::computeResumedPalette('', 'aurora-catppuccin-mocha', 'auror_dark'),
    'Reactivating normalizes legacy Aurora ID and records empty native backup when user chose GLPI default while disabled'
);
assertSame(
    ['palette' => 'aurora-nord', 'native_backup' => 'midnight'],
    Settings::computeResumedPalette('aurora-nord', 'aurora-nord', 'midnight'),
    'Idempotent reactivation keeps saved native backup when DB already holds Aurora palette'
);

$hookPhp = (string) file_get_contents(dirname(__DIR__) . '/hook.php');
assertTrue(
    str_contains($hookPhp, 'function plugin_aurorathemes_activate(')
    && str_contains($hookPhp, 'function plugin_aurorathemes_deactivate(')
    && str_contains($hookPhp, 'Settings::suspendAuroraPalettes()')
    && str_contains($hookPhp, 'Settings::resumeAuroraPalettes()'),
    'hook.php must wire activate/deactivate/uninstall lifecycle to suspendAuroraPalettes and resumeAuroraPalettes'
);
assertTrue(
    !str_contains($hookPhp, 'deleteConfigurationValues'),
    'hook.php uninstall must preserve plugin preferences in glpi_configs so reinstallation restores user choices'
);

// ThemeInstaller::uninstall() must remove stray aurora-*.scss/.css while preserving built-in auror.scss & unrelated themes
$sweepDir = sys_get_temp_dir() . '/aurora-uninstall-sweep-' . bin2hex(random_bytes(4));
mkdir($sweepDir, 0755, true);
file_put_contents($sweepDir . '/aurora-mocha.scss', '/* aurora */');
file_put_contents($sweepDir . '/aurora-old-theme.css', '/* stray aurora */');
file_put_contents($sweepDir . '/auror.scss', '/* glpi core */');
file_put_contents($sweepDir . '/custom-corp.scss', '/* admin custom */');
$sweepInstaller = new ThemeInstaller(dirname(__DIR__) . '/palettes', $sweepDir);
$sweepRes = $sweepInstaller->uninstall();
assertTrue(!is_file($sweepDir . '/aurora-mocha.scss'), 'Uninstall must delete aurora-mocha.scss');
assertTrue(!is_file($sweepDir . '/aurora-old-theme.css'), 'Uninstall must delete stray aurora-*.css');
assertTrue(is_file($sweepDir . '/auror.scss'), 'Uninstall must NEVER delete built-in GLPI auror.scss');
assertTrue(is_file($sweepDir . '/custom-corp.scss'), 'Uninstall must NEVER delete unrelated custom themes');
@unlink($sweepDir . '/auror.scss');
@unlink($sweepDir . '/custom-corp.scss');
@rmdir($sweepDir);

// 16. UI audit regressions (GLPI 12 walk-through of every page with each palette)
$animCss = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-animations.css');
$switcherCss = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-switcher.css');
$designCss = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-design.css');
$switcherJs = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-switcher.js');
$designCssNoComments = (string) preg_replace('#/\*.*?\*/#s', '', $designCss);
$animCssNoComments = (string) preg_replace('#/\*.*?\*/#s', '', $animCss);

// Popper positions GLPI dropdowns with an inline `transform`: a keyframe animating
// `transform` (or a filled one) moved the search-criteria menu to the top-left corner.
preg_match_all('/@keyframes\s+[\w-]+\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/s', $animCssNoComments, $keyframeBlocks);
assertTrue(count($keyframeBlocks[0]) >= 3, 'aurora-animations.css must define its entrance keyframes');
foreach ($keyframeBlocks[0] as $block) {
    assertTrue(
        !preg_match('/(^|[\s;{])transform\s*:/', $block),
        'Aurora keyframes must animate translate/scale, never transform (overrides Popper dropdown positioning): ' . strtok($block, '{')
    );
}
assertTrue(
    !preg_match('/animation\s*:[^;]*\bboth\b/', $animCssNoComments . $switcherCss),
    'Aurora entrance animations must not use fill-mode both (filled transforms break Popper menus and fixed descendants)'
);

// Links: zero-specificity root so components (.btn-secondary links, Leaflet, FullCalendar) keep their colors.
assertTrue(
    !preg_match('/:root\[data-glpi-theme\^="aurora-"\]\s+a\s*[{:,]/', $designCssNoComments),
    'aurora-design.css must not style bare links with :root[...] specificity (beats a.btn colors)'
);
assertTrue(str_contains($designCss, ':where(:root[data-glpi-theme^="aurora-"]) a {'), 'aurora-design.css must style links through :where()');

// Neutral-button foreground must never apply to colored buttons (topbar "+ Add", search "Search").
assertTrue(
    !preg_match('/header\.navbar \.btn\s*,/', $designCssNoComments) && !preg_match('/\.topbar \.btn\s*,/', $designCssNoComments),
    'Topbar icon color must not target every .btn (made the .btn-primary "+ Add" label unreadable)'
);
assertTrue(
    !preg_match('/\]\s*\.btn-icon\s*[,{]/', $designCssNoComments) && !preg_match('/\.search-controls \.btn\s*[,{]/', $designCssNoComments),
    'Icon color must not target every .btn-icon / search control button (overrides colored and checked buttons)'
);

// Table striping: Tabler stripes even rows; painting odd rows too tinted every row.
assertTrue(
    !preg_match('/tr:nth-of-type\(odd\)\s*>\s*\*\s*\{[^}]*background/s', $designCssNoComments),
    'aurora-design.css must not paint odd rows on top of Tabler striping'
);

// Checkboxes must not turn into circles (indistinguishable from radio buttons); switches keep their pill.
assertTrue(
    (bool) preg_match('/\.form-check-input\[type="checkbox"\]:not\(\.form-switch \*\)\s*\{[^}]*border-radius\s*:\s*0\.3em/s', $designCss),
    'aurora-design.css must give checkboxes (not switches) a small corner radius'
);

// Expanded sidebar: one accent bar, no rounded brackets, palette active colors.
assertTrue(
    !str_contains($designCssNoComments, 'inset 3px 0 0'),
    'Sidebar active item must not add an inset bar next to GLPI border-left (double bar)'
);
assertTrue(
    str_contains($designCss, 'body:not(.navbar-collapsed) .sidebar #navbar-menu .nav-item .nav-link:is(.active, .show) + .dropdown-menu .dropdown-item.active'),
    'aurora-design.css must restyle the expanded sidebar sub-items with GLPI #navbar-menu specificity'
);

// Dark palettes: readable text on pastel accents and on GLPI hardcoded colors.
foreach (['--tblr-success-fg', '--tblr-info-fg', '--tblr-warning-fg', '--tblr-danger-fg', '--tblr-red', '--tblr-blue', '--tblr-icon-color'] as $token) {
    assertTrue(str_contains($designCss, $token . ':'), "aurora-design.css must define {$token} for dark Aurora palettes");
}
assertTrue(
    (bool) preg_match('/\[data-glpi-theme-dark="1"\] \.alert-important[^{]*\{[^}]*color\s*:\s*var\(--aurora-on-accent\)/s', $designCss),
    'Dark Aurora palettes must use dark text on .alert-important pastel backgrounds'
);
assertTrue(
    str_contains($designCss, '.closed, .solved, .observe, .canceled') && str_contains($designCss, '.table-light') && str_contains($designCss, '.bg-dark-lt'),
    'Dark Aurora palettes must re-tint GLPI black/navy status icons, .table-light rows and .bg-dark-lt badges'
);
assertTrue(
    !preg_match('/\.fileupload_info\s*\{[^}]*dashed/s', $designCssNoComments),
    'The upload info block inside the dropzone must not get a second dashed border'
);
assertTrue(
    str_contains($designCss, '.form-control:is(.content-editable-h1, .content-editable-h2)'),
    'Form editor inline titles must stay transparent'
);
assertTrue(
    str_contains($designCss, '--glpi-logo: var(--glpi-logo-dark);') && str_contains($designCss, '[data-aurora-sidebar-tone="light"]'),
    'Light sidebars (Latte, light Company Brand) must use the dark GLPI logo'
);
assertTrue(str_contains($designCss, '--fc-today-bg-color') && str_contains($designCss, '.fc-event a'), 'FullCalendar must follow the palette');

// Switcher: GLPI 12 renders a mobile (d-lg-none) and a desktop user menu; mount in both.
assertTrue(
    str_contains($switcherJs, 'function findUserMenuDropdowns()')
    && str_contains($switcherJs, 'querySelectorAll(selector)')
    && !str_contains($switcherJs, 'findUserMenuDropdown()'),
    'aurora-switcher.js must mount a switcher in every GLPI user menu (the first one is hidden on desktop)'
);
assertTrue(str_contains($switcherJs, 'data-aurora-sidebar-tone'), 'aurora-switcher.js must flag the sidebar tone for the logo');
assertTrue(
    str_contains($switcherJs, 'function isModalOrEmbeddedContext()')
    && !str_contains($switcherJs, 'aurora-switcher--floating'),
    'aurora-switcher.js must suppress mounting in modals/popups and avoid the floating fallback'
);
assertTrue(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/public/aurora-switcher.css'), 'body.in_modal .aurora-switcher'),
    'aurora-switcher.css must defensively hide any switcher inside body.in_modal'
);
foreach (['aurora-switcher.js', 'aurora-list-sort.js', 'aurora-config.js'] as $jsFile) {
    $jsCode = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents(dirname(__DIR__) . "/public/{$jsFile}"));
    assertTrue(!str_contains($jsCode, 'innerHTML') && !str_contains($jsCode, 'eval('), "{$jsFile} must stay CSP-safe");
}

// Section 9 & dark-mode safety checks
assertTrue(
    !str_contains($designCssNoComments, '--tblr-bg-surface-tertiary: var(--tblr-bg-surface-secondary);'),
    'aurora-design.css must not clobber --tblr-bg-surface-tertiary on dark palettes'
);
assertTrue(
    str_contains($designCss, '.text-dark:not(.bg-primary, .bg-success, .bg-info, .bg-warning')
    && str_contains($designCss, '.bg-white:not(.badge)'),
    'aurora-design.css must protect solid accent badges with .text-dark and theme .bg-white in dark mode'
);
foreach ([
    '.home-tickets-tabs',
    '.home-search::placeholder',
    '.loading-card .fa-spin',
    '.card-error',
    '.markdown_content',
    '.marketplace .right-panel .plugins .plugin',
    '#impact_tools',
    '#network_container.fullscreen',
    '.log-viewer .log-entries .log_entry:hover',
    '.user-mention',
    '.sortable-rules .sortable-placeholder',
    '.faqadd_entries',
    '.boxnote',
] as $surfaceSelector) {
    assertTrue(str_contains($designCss, $surfaceSelector), "aurora-design.css must theme {$surfaceSelector}");
}

// Plugin tabs carry an icon like every native GLPI tab.
foreach (['EntityTab', 'ProfileTab', 'PreferenceTab'] as $tabClass) {
    $tabSrc = (string) file_get_contents(dirname(__DIR__) . "/src/{$tabClass}.php");
    assertTrue(
        str_contains($tabSrc, "public const TAB_ICON = 'ti ti-palette';")
        && str_contains($tabSrc, 'self::createTabEntry(self::getTypeName(), 0, null, self::TAB_ICON)'),
        "{$tabClass} must render its tab label with createTabEntry() and an icon"
    );
}

// Semantic colors used as button/badge/alert backgrounds AND as text on surfaces.
foreach ($staticPalettes as $id => $meta) {
    $v = $parseHexVars((string) file_get_contents($palettesDir . '/' . $meta['file']));
    $isDark = str_contains((string) file_get_contents($palettesDir . '/' . $meta['file']), '$is-dark: true;');
    foreach (['--tblr-success', '--tblr-info', '--tblr-warning', '--tblr-danger'] as $token) {
        $color = $v[$token] ?? '#000000';
        if ($isDark) {
            // Dark palettes: pastel accents carry --aurora-on-accent (= --tblr-dark) text
            // and must also remain legible (>= 4.5:1) directly on --tblr-bg-surface.
            $ratio = $wcagRatio($color, $v['--tblr-dark'] ?? '#ffffff');
            assertTrue($ratio >= 4.5, "{$id}: {$token} ({$color}) vs on-accent --tblr-dark must be >= 4.5:1 (got " . round($ratio, 2) . ')');
            $surfaceRatio = $wcagRatio($color, $v['--tblr-bg-surface'] ?? '#000000');
            assertTrue($surfaceRatio >= 4.5, "{$id}: {$token} ({$color}) vs --tblr-bg-surface must be >= 4.5:1 (got " . round($surfaceRatio, 2) . ')');
        } else {
            // Light palettes: white text on the accent and accent text on white surfaces.
            $ratio = $wcagRatio($color, '#ffffff');
            assertTrue($ratio >= 4.5, "{$id}: {$token} ({$color}) vs white must be >= 4.5:1 (got " . round($ratio, 2) . ')');
        }
    }
    $activeRatio = $wcagRatio($v['--glpi-mainmenu-active-fg'] ?? '#000000', $v['--glpi-mainmenu-bg'] ?? '#000000');
    assertTrue($activeRatio >= 4.5, "{$id}: mainmenu-active-fg vs mainmenu-bg must be >= 4.5:1 (got " . round($activeRatio, 2) . ')');
}
$lightCompany = $parseHexVars($lightScss);
foreach (['--tblr-success', '--tblr-info', '--tblr-warning', '--tblr-danger'] as $token) {
    $ratio = $wcagRatio($lightCompany[$token] ?? '#ffffff', '#ffffff');
    assertTrue($ratio >= 4.5, "company-light: {$token} vs white must be >= 4.5:1 (got " . round($ratio, 2) . ')');
}
$darkCompany = $parseHexVars($darkScss);
foreach (['--tblr-success', '--tblr-info', '--tblr-warning', '--tblr-danger'] as $token) {
    $ratio = $wcagRatio($darkCompany[$token] ?? '#000000', $darkCompany['--tblr-dark'] ?? '#ffffff');
    assertTrue($ratio >= 4.5, "company-dark: {$token} vs --tblr-dark must be >= 4.5:1 (got " . round($ratio, 2) . ')');
}

// 17. Out-of-tree marketplace POST URLs, GLPI 11 XHR headers, and GLPI HTTP proxy in WebsiteColorExtractor
$prevCfgGlpi = $GLOBALS['CFG_GLPI'] ?? null;
$GLOBALS['CFG_GLPI'] = ['root_doc' => ''];
assertSame('/plugins/aurorathemes', Settings::pluginWebDir(), 'pluginWebDir with empty root_doc must return /plugins/aurorathemes');
$GLOBALS['CFG_GLPI'] = ['root_doc' => '/'];
assertSame('/plugins/aurorathemes', Settings::pluginWebDir(), 'pluginWebDir with slash root_doc must return /plugins/aurorathemes');
$GLOBALS['CFG_GLPI'] = ['root_doc' => '/glpi'];
assertSame('/glpi/plugins/aurorathemes', Settings::pluginWebDir(), 'pluginWebDir with /glpi root_doc must return /glpi/plugins/aurorathemes');
$GLOBALS['CFG_GLPI'] = ['root_doc' => '/glpi/'];
assertSame('/glpi/plugins/aurorathemes', Settings::pluginWebDir(), 'pluginWebDir with trailing slash root_doc must normalize cleanly');
assertTrue(
    !str_contains(Settings::pluginWebDir(), '/marketplace/'),
    'pluginWebDir must always use canonical /plugins/aurorathemes URL, never /marketplace/ or filesystem paths'
);
$GLOBALS['CFG_GLPI'] = $prevCfgGlpi;

foreach (['aurora-config.js', 'aurora-switcher.js', 'aurora-list-sort.js'] as $ajaxJsFile) {
    $ajaxJsSrc = (string) file_get_contents(dirname(__DIR__) . '/public/' . $ajaxJsFile);
    assertTrue(
        str_contains($ajaxJsSrc, "'X-Requested-With': 'XMLHttpRequest'")
        && str_contains($ajaxJsSrc, "headers['X-Glpi-Csrf-Token']"),
        "{$ajaxJsFile} must send X-Requested-With: XMLHttpRequest and X-Glpi-Csrf-Token on AJAX POST requests"
    );
}

$proxyDecryptor = static fn(string $val): string => str_starts_with($val, 'ENC:') ? substr($val, 4) : $val;

assertSame(
    null,
    WebsiteColorExtractor::resolveProxyConfig([]),
    'resolveProxyConfig returns null when proxy_name is absent'
);
assertSame(
    null,
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => '   ']),
    'resolveProxyConfig returns null when proxy_name is empty'
);
assertSame(
    [
        'scheme' => 'http',
        'host'   => 'proxy.corp.local',
        'port'   => 8080,
        'user'   => '',
        'pass'   => '',
    ],
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => 'proxy.corp.local']),
    'resolveProxyConfig defaults port to 8080 when proxy_port is unset'
);
assertSame(
    [
        'scheme' => 'http',
        'host'   => 'proxy.corp.local',
        'port'   => 3128,
        'user'   => 'svc_glpi',
        'pass'   => 'secret',
    ],
    WebsiteColorExtractor::resolveProxyConfig([
        'proxy_name'   => 'proxy.corp.local',
        'proxy_port'   => '3128',
        'proxy_user'   => 'svc_glpi',
        'proxy_passwd' => 'ENC:secret',
    ], $proxyDecryptor),
    'resolveProxyConfig extracts explicit port, user, and decrypted password'
);
assertSame(
    [
        'scheme' => 'http',
        'host'   => 'proxy.corp',
        'port'   => 3129,
        'user'   => '',
        'pass'   => '',
    ],
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => 'http://proxy.corp:3129', 'proxy_port' => '']),
    'resolveProxyConfig parses http:// scheme and embedded port when proxy_port is empty'
);
assertSame(
    [
        'scheme' => 'https',
        'host'   => 'proxy.corp',
        'port'   => 8443,
        'user'   => '',
        'pass'   => '',
    ],
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => 'https://proxy.corp:8443']),
    'resolveProxyConfig supports https:// proxy URLs'
);
assertSame(
    [
        'scheme' => 'http',
        'host'   => '2001:db8::1',
        'port'   => 3128,
        'user'   => '',
        'pass'   => '',
    ],
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => '[2001:db8::1]', 'proxy_port' => 3128]),
    'resolveProxyConfig normalizes bracketed IPv6 proxy host'
);
assertSame(
    null,
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => 'file:///etc/passwd']),
    'resolveProxyConfig rejects unsupported proxy schemes'
);
assertSame(
    null,
    WebsiteColorExtractor::resolveProxyConfig(['proxy_name' => "proxy.corp\r\nX-Injected: 1"]),
    'resolveProxyConfig rejects control characters / CRLF in proxy_name'
);
assertSame(
    null,
    WebsiteColorExtractor::resolveProxyConfig([
        'proxy_name'       => 'proxy.corp',
        'proxy_exclusions' => [WebsiteColorExtractor::class],
    ]),
    'resolveProxyConfig respects GLPI proxy_exclusions'
);

$emptyDns = static fn(string $host): array => [];
$privateDns = static fn(string $host): array => ['10.0.0.5'];
assertTrue(
    !WebsiteColorExtractor::validateTargetUrl('https://example.com', $emptyDns, false)['ok'],
    'Direct mode without DNS resolution must fail cleanly'
);
$proxiedCheck = WebsiteColorExtractor::validateTargetUrl('https://example.com', $emptyDns, true);
assertTrue(
    $proxiedCheck['ok'] && ($proxiedCheck['ip'] ?? null) === '',
    'Proxy mode allows corporate proxy to resolve public hostnames when local DNS is unavailable'
);
assertTrue(
    !WebsiteColorExtractor::validateTargetUrl('https://internal.corp', $privateDns, true)['ok'],
    'Proxy mode still blocks hostnames that locally resolve to private IPs'
);
foreach ([
    'http://127.0.0.1/',
    'http://169.254.169.254/latest/meta-data/',
    'http://10.0.0.5/',
    'http://[::1]/',
    'http://localhost/',
    'https://intranet.local/',
    'https://example.com:8443/',
    'https://user:pass@example.com/',
] as $blockedInProxyMode) {
    assertTrue(
        !WebsiteColorExtractor::validateTargetUrl($blockedInProxyMode, $emptyDns, true)['ok'],
        "Proxy mode SSRF check must still block {$blockedInProxyMode}"
    );
}

// 18. Navigation-menu-only sorting guard & zero-FOUC Company Brand runtime CSS
$listSortJs = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-list-sort.js');
foreach (['table.search-results', 'table.table', 'sortSafeTable', 'isSafeListTable', '.service-catalog', '.dashboard'] as $forbiddenToken) {
    assertTrue(
        !str_contains($listSortJs, $forbiddenToken),
        "aurora-list-sort.js must not target {$forbiddenToken} (sorting is strictly limited to navigation menus)"
    );
}
assertTrue(
    str_contains($listSortJs, 'ul.navbar-nav[id^="menu_"]') && str_contains($listSortJs, '.dropdown-menu-columns'),
    'aurora-list-sort.js must keep sorting GLPI navigation menus and dropdown columns'
);

$darkCompanyResolved = ThemeResolver::resolve('aurora-company', 0, [
    'company_base_mode'  => 'dark',
    'company_primary'    => '#e11d48',
    'company_secondary'  => '#f59e0b',
    'company_sidebar_bg' => '#0f172a',
    'company_sidebar_fg' => '#f8fafc',
]);
$darkRuntimeCss = ThemeResolver::renderRuntimeCss($darkCompanyResolved, $palettesDir);
assertTrue(
    str_contains($darkRuntimeCss, 'html:root[data-glpi-theme="aurora-company"]')
    && str_contains($darkRuntimeCss, 'color-scheme: dark;')
    && str_contains($darkRuntimeCss, '--tblr-primary: #e11d48;')
    && str_contains($darkRuntimeCss, '--tblr-link-color: #f59e0b;')
    && str_contains($darkRuntimeCss, '--glpi-mainmenu-bg: #0f172a;'),
    'renderRuntimeCss must emit dark aurora-company tokens cleanly'
);
assertTrue(
    !str_contains($darkRuntimeCss, 'html:root:not([data-aurora-hydrated])'),
    'renderRuntimeCss must NOT emit pre-hydration rule when source === user'
);

$lightGlobalCompanyResolved = ThemeResolver::resolve('', 0, [
    'global_default_palette' => 'aurora-company',
    'company_base_mode'      => 'light',
    'company_primary'        => '#0284c7',
    'company_secondary'      => '#0f766e',
    'company_sidebar_bg'     => '#ffffff',
    'company_sidebar_fg'     => '#0f172a',
]);
$lightRuntimeCss = ThemeResolver::renderRuntimeCss($lightGlobalCompanyResolved, $palettesDir);
assertTrue(
    str_contains($lightRuntimeCss, 'color-scheme: light;')
    && str_contains($lightRuntimeCss, '--tblr-body-bg: #f4f6fa;')
    && str_contains($lightRuntimeCss, '--tblr-primary: #0284c7;')
    && str_contains($lightRuntimeCss, 'html:root:not([data-aurora-hydrated])'),
    'renderRuntimeCss must emit light surface tokens and pre-hydration rule for global aurora-company default'
);

$staticGlobalResolved = ThemeResolver::resolve('', 4, [
    'global_default_palette' => '',
    'profile_rules' => [
        4 => [
            'palette'            => 'aurora-dracula',
            'use_company_colors' => false,
            'primary'            => '',
            'secondary'          => '',
            'sidebar_bg'         => '',
            'sidebar_fg'         => '',
        ],
    ],
]);
$staticRuntimeCss = ThemeResolver::renderRuntimeCss($staticGlobalResolved, $palettesDir);
assertTrue(
    str_contains($staticRuntimeCss, 'html:root:not([data-aurora-hydrated])')
    && str_contains($staticRuntimeCss, '--glpi-palette-color-1: #191a24;')
    && !str_contains($staticRuntimeCss, '$is-dark'),
    'renderRuntimeCss must emit pre-hydration static palette variables without raw SCSS directives'
);

$injectedCssResolved = $darkCompanyResolved;
$injectedCssResolved['css_vars']['--tblr-danger'] = 'red; background:url(https://evil.test)';
$sanitizedRuntimeCss = ThemeResolver::renderRuntimeCss($injectedCssResolved, $palettesDir);
assertTrue(
    !str_contains($sanitizedRuntimeCss, 'evil.test') && !str_contains($sanitizedRuntimeCss, 'background:url'),
    'renderRuntimeCss must strip unsafe CSS property values'
);

$hashA = ThemeResolver::runtimeCssHash($darkCompanyResolved);
$hashB = ThemeResolver::runtimeCssHash($lightGlobalCompanyResolved);
assertTrue(
    preg_match('/^[a-f0-9]{12}$/', $hashA) === 1 && $hashA !== $hashB,
    'runtimeCssHash must emit a deterministic 12-hex hash that changes when brand colors or mode change'
);

$setupSrc = (string) file_get_contents(dirname(__DIR__) . '/setup.php');
assertTrue(
    str_contains($setupSrc, "ajax/theme_css.php?v=' . \$themeCssHash"),
    'setup.php must register ajax/theme_css.php?v= in Hooks::ADD_HEADER_TAG'
);
assertTrue(
    str_contains($configPhpSrc, 'clearCompiledCssCache()'),
    'front/config.php must invalidate GLPI compiled SCSS cache when saving Company Brand colors'
);
$palettesCssSrc = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-palettes.css');
assertTrue(
    str_contains($palettesCssSrc, ':root[data-glpi-theme="aurora-company"][data-glpi-theme-dark="0"]'),
    'aurora-palettes.css must match GLPI data-glpi-theme-dark="0" for light Company Brand'
);
assertTrue(
    str_contains($switcherJs, 'hydrateTheme()') && str_contains($switcherJs, 'data-aurora-hydrated'),
    'aurora-switcher.js must hydrate synchronously and mark data-aurora-hydrated'
);

// 19. Per-user custom theme builder in User Preferences (Issue #15)
assertSame('aurora-custom', PaletteRegistry::CUSTOM_PALETTE_ID, 'PaletteRegistry::CUSTOM_PALETTE_ID must equal aurora-custom');

$baseDefaults = PaletteRegistry::baseColorDefaults();
foreach (['aurora-mocha', 'aurora-latte', 'aurora-tokyo-night', 'aurora-nord', 'aurora-dracula', 'aurora-company'] as $baseId) {
    assertTrue(isset($baseDefaults[$baseId]), "baseColorDefaults must provide {$baseId}");
    foreach (['primary', 'secondary', 'sidebar_bg', 'sidebar_fg'] as $cKey) {
        assertTrue(
            ThemeResolver::isValidHex($baseDefaults[$baseId][$cKey] ?? ''),
            "baseColorDefaults[{$baseId}][{$cKey}] must be a valid hex color"
        );
    }
}
assertSame('#cba6f7', $baseDefaults['aurora-mocha']['primary'], 'Catppuccin Mocha base primary must be #cba6f7');
assertSame('#89b4fa', $baseDefaults['aurora-mocha']['secondary'], 'Catppuccin Mocha base secondary must be #89b4fa');

$decodedCustomOk = Settings::decodeUserCustomTheme(json_encode([
    'enabled'      => true,
    'active'       => true,
    'name'         => 'Mocha Rose',
    'base_palette' => 'aurora-mocha',
    'primary'      => '#e879f9',
    'secondary'    => '#f472b6',
    'sidebar_bg'   => '#141420',
    'sidebar_fg'   => '#f8fafc',
]));
assertSame(true, $decodedCustomOk['enabled'], 'decodeUserCustomTheme preserves enabled=true');
assertSame(true, $decodedCustomOk['active'], 'decodeUserCustomTheme preserves active=true');
assertSame('Mocha Rose', $decodedCustomOk['name'], 'decodeUserCustomTheme preserves valid name');
assertSame('aurora-mocha', $decodedCustomOk['base_palette'], 'decodeUserCustomTheme preserves valid base_palette');
assertSame('#f472b6', $decodedCustomOk['secondary'], 'decodeUserCustomTheme preserves valid secondary hex');

$decodedCustomBad = Settings::decodeUserCustomTheme(json_encode([
    'enabled'      => false,
    'active'       => true,
    'name'         => str_repeat('X', 80),
    'base_palette' => 'not-a-palette',
    'primary'      => 'red;url(evil)',
    'secondary'    => '#f472b6',
]));
assertSame(false, $decodedCustomBad['active'], 'decodeUserCustomTheme forces active=false when enabled=false');
assertSame(60, mb_strlen($decodedCustomBad['name']), 'decodeUserCustomTheme truncates names to 60 chars');
assertSame('aurora-mocha', $decodedCustomBad['base_palette'], 'decodeUserCustomTheme falls back invalid base_palette to aurora-mocha');
assertSame('#cba6f7', $decodedCustomBad['primary'], 'decodeUserCustomTheme falls back invalid primary hex to base default');
assertSame(Settings::USER_CUSTOM_THEME_DEFAULTS, Settings::decodeUserCustomTheme('invalid-json'), 'Malformed custom theme JSON fails closed to defaults');

$validatedCustomOk = ConfigForm::validateUserCustomTheme([
    'custom_theme_enabled' => '1',
    'custom_theme_apply'   => '1',
    'custom_theme_name'    => 'Mocha Pink',
    'custom_theme_base'    => 'aurora-mocha',
    'custom_primary'       => '#d946ef',
    'custom_secondary'     => '#f472b6',
    'custom_sidebar_bg'    => '#141420',
    'custom_sidebar_fg'    => '#e4e8fb',
]);
assertSame([], $validatedCustomOk['errors'], 'Valid Catppuccin Mocha + vivid pink/violet custom theme passes validation');
assertSame(true, $validatedCustomOk['theme']['active'], 'Validated enabled+apply marks custom theme active');
assertSame('#f472b6', $validatedCustomOk['theme']['secondary'], 'Validated secondary hex stored normalized');

$validatedCustomBad = ConfigForm::validateUserCustomTheme([
    'custom_theme_enabled' => '1',
    'custom_theme_apply'   => '1',
    'custom_theme_name'    => str_repeat('A', 65),
    'custom_theme_base'    => '../evil',
    'custom_primary'       => 'javascript:alert(1)',
    'custom_secondary'     => '#f472b6',
    'custom_sidebar_bg'    => '#141420',
    'custom_sidebar_fg'    => '#e4e8fb',
]);
assertTrue(count($validatedCustomBad['errors']) >= 3, 'Invalid custom theme name, base_palette, and hex color report validation errors');

$validatedCustomOff = ConfigForm::validateUserCustomTheme([
    'custom_theme_enabled' => '',
    'custom_primary'       => 'invalid-ignored',
]);
assertSame([], $validatedCustomOff['errors'], 'Disabled custom theme does not fail validation on unused color fields');
assertSame(false, $validatedCustomOff['theme']['active'], 'Disabled custom theme forces active=false');

$resolvedCustomActive = ThemeResolver::resolve(
    'aurora-dracula',
    4,
    [
        'global_default_palette' => 'aurora-nord',
        'profile_rules' => [
            4 => ['palette' => 'aurora-nord', 'use_company_colors' => false, 'primary' => '', 'secondary' => '', 'sidebar_bg' => '', 'sidebar_fg' => ''],
        ],
    ],
    [],
    $validatedCustomOk['theme']
);
assertSame('user_custom', $resolvedCustomActive['source'], 'Active user custom theme takes precedence over profile/global/previous palette');
assertSame('aurora-mocha', $resolvedCustomActive['palette'], 'Active user custom theme uses base_palette as DOM data-glpi-theme');
assertSame('aurora-custom', $resolvedCustomActive['selected_id'], 'Active user custom theme reports selected_id = aurora-custom');
assertSame('#f472b6', $resolvedCustomActive['css_vars']['--tblr-link-color'] ?? '', 'Custom secondary overrides --tblr-link-color');
assertSame('#f472b6', $resolvedCustomActive['css_vars']['--glpi-badge-fg'] ?? '', 'Custom secondary overrides --glpi-badge-fg');
assertSame('#f472b6', $resolvedCustomActive['css_vars']['--glpi-illustrations-gradient-2'] ?? '', 'Custom secondary overrides --glpi-illustrations-gradient-2');
assertSame('#d946ef', $resolvedCustomActive['css_vars']['--tblr-primary'] ?? '', 'Custom primary overrides --tblr-primary');
assertSame('#d946ef', $resolvedCustomActive['css_vars']['--glpi-form-header-fg'] ?? '', 'Custom primary overrides --glpi-form-header-fg');

$inactiveCustom = $validatedCustomOk['theme'];
$inactiveCustom['active'] = false;
$resolvedCustomInactive = ThemeResolver::resolve('aurora-nord', 0, [], [], $inactiveCustom);
assertSame('user', $resolvedCustomInactive['source'], 'Inactive user custom theme preserves normal user palette selection');
assertSame('aurora-nord', $resolvedCustomInactive['palette'], 'Inactive user custom theme leaves active palette untouched');
assertSame('aurora-custom', $resolvedCustomInactive['user_custom']['id'] ?? '', 'Inactive enabled user custom theme still exposes switcher entry metadata');

$customRuntimeCss = ThemeResolver::renderRuntimeCss($resolvedCustomActive, $palettesDir);
assertTrue(
    str_contains($customRuntimeCss, 'html:root[data-glpi-theme="aurora-mocha"]:not([data-aurora-hydrated])')
    && str_contains($customRuntimeCss, 'html:root:not([data-aurora-hydrated])')
    && str_contains($customRuntimeCss, '--tblr-link-color: #f472b6;')
    && str_contains($customRuntimeCss, '--tblr-primary: #d946ef;')
    && !str_contains($customRuntimeCss, "\nhtml:root[data-glpi-theme=\"aurora-mocha\"] {\n"),
    'renderRuntimeCss for user_custom must scope overrides to :not([data-aurora-hydrated]) so live switching away preserves plain base palette'
);

$prefTabSrc = (string) file_get_contents(dirname(__DIR__) . '/src/PreferenceTab.php');
$prefFormSrc = (string) file_get_contents(dirname(__DIR__) . '/front/preference.form.php');
$prefAjaxSrc = (string) file_get_contents(dirname(__DIR__) . '/ajax/preference.php');
$configJsSrc = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-config.js');
assertTrue(
    str_contains($prefTabSrc, 'custom_theme_submitted') && str_contains($prefTabSrc, 'aurora-user-load-base'),
    'PreferenceTab must render personal custom theme builder and Load base colors action'
);
assertTrue(
    str_contains($prefFormSrc, 'ConfigForm::validateUserCustomTheme') && str_contains($prefFormSrc, 'Settings::saveUserCustomTheme'),
    'preference.form.php must validate and persist personal custom themes'
);
assertTrue(
    str_contains($prefAjaxSrc, 'PaletteRegistry::CUSTOM_PALETTE_ID') && str_contains($prefAjaxSrc, 'Settings::setUserCustomThemeActive'),
    'ajax/preference.php must handle activating and deactivating aurora-custom from quick-switcher'
);
assertTrue(
    str_contains($switcherJs, "CUSTOM_PALETTE_ID = 'aurora-custom'") && str_contains($switcherJs, "resolved.source === 'user_custom'"),
    'aurora-switcher.js must support aurora-custom selection and hydration'
);
assertTrue(
    str_contains($configJsSrc, 'aurora-user-load-base') && str_contains($configJsSrc, 'updateUserCustomPreview'),
    'aurora-config.js must support loading base colors and live preview updates in PreferenceTab'
);

// 20. Collapsed sidebar icon centering & theme-aware subtle surface tokens (Issue #14)
assertTrue(
    str_contains($designCss, 'body.navbar-collapsed .sidebar > .container-fluid')
    && str_contains($designCss, 'align-items: center;')
    && str_contains($designCss, 'body.navbar-collapsed .sidebar #navbar-menu')
    && str_contains($designCss, 'justify-content: center;'),
    'aurora-design.css must center collapsed vertical sidebar icons while keeping #navbar-menu full-width'
);
foreach ([
    '--tblr-warning-bg-subtle: color-mix(',
    '--bs-warning-bg-subtle: var(--tblr-warning-bg-subtle);',
    '--tblr-primary-bg-subtle: color-mix(',
    '--tblr-success-bg-subtle: color-mix(',
    '--tblr-info-bg-subtle: color-mix(',
    '--tblr-danger-bg-subtle: color-mix(',
    ':is(.bg-primary-subtle, .bg-secondary-subtle, .bg-success-subtle, .bg-info-subtle, .bg-warning-subtle, .bg-danger-subtle)',
] as $subtleToken) {
    assertTrue(
        str_contains($designCss, $subtleToken),
        "aurora-design.css must override subtle token/class {$subtleToken}"
    );
}
assertTrue(
    !str_contains($designCssNoComments, '#fdeccc'),
    'aurora-design.css must compute subtle warning backgrounds from the active palette, never hardcode #fdeccc'
);

// 21. Horizontal topbar layout custom theme tokens & CSS rules
$colorVarsWithSidebar = ThemeResolver::buildColorVars([
    'sidebar_bg' => '#1e293b',
    'sidebar_fg' => '#e2e8f0',
]);
assertSame('#1e293b', $colorVarsWithSidebar['--glpi-mainmenu-bg'] ?? null, 'buildColorVars sets --glpi-mainmenu-bg');
assertSame('#e2e8f0', $colorVarsWithSidebar['--glpi-mainmenu-fg'] ?? null, 'buildColorVars sets --glpi-mainmenu-fg');
assertSame(
    'rgba(226, 232, 240, 0.78)',
    $colorVarsWithSidebar['--glpi-mainmenu-fg-muted'] ?? null,
    'buildColorVars sets --glpi-mainmenu-fg-muted for horizontal topbar entity subtitle'
);

$colorVarsFallbackFg = ThemeResolver::buildColorVars([
    'sidebar_bg' => '#ffffff',
]);
assertSame('#111827', $colorVarsFallbackFg['--glpi-mainmenu-fg'] ?? null, 'buildColorVars derives dark contrast fg on light sidebar_bg');
assertSame(
    'rgba(17, 24, 39, 0.78)',
    $colorVarsFallbackFg['--glpi-mainmenu-fg-muted'] ?? null,
    'buildColorVars derives --glpi-mainmenu-fg-muted from contrast foreground'
);

$companyScssHorizontal = ThemeResolver::renderCompanyScss([
    'company_name'       => 'ACME',
    'company_base_mode'  => 'light',
    'company_primary'    => '#2563eb',
    'company_secondary'  => '#0ea5e9',
    'company_sidebar_bg' => '#0f172a',
    'company_sidebar_fg' => '#f8fafc',
]);
assertTrue(
    str_contains($companyScssHorizontal, '--glpi-mainmenu-fg-muted: rgba(248, 250, 252, 0.78);'),
    'renderCompanyScss emits --glpi-mainmenu-fg-muted for horizontal topbar entity subtitle'
);

$runtimeCssHorizontal = ThemeResolver::renderRuntimeCss([
    'source'       => 'user_custom',
    'palette'      => 'aurora-nord',
    'company_mode' => 'dark',
    'company_vars' => [
        '--glpi-mainmenu-bg' => '#0f172a',
        '--glpi-mainmenu-fg' => '#f8fafc',
    ],
    'css_vars'     => $colorVarsWithSidebar,
]);
assertTrue(
    str_contains($runtimeCssHorizontal, '--glpi-mainmenu-fg-muted: rgba(248, 250, 252, 0.78);'),
    'renderRuntimeCss emits --glpi-mainmenu-fg-muted in company brand block'
);
assertTrue(
    str_contains($runtimeCssHorizontal, '--glpi-mainmenu-fg-muted: rgba(226, 232, 240, 0.78);'),
    'renderRuntimeCss emits --glpi-mainmenu-fg-muted in user custom override block'
);

foreach ([
    'header.navbar:not(.topbar),',
    '.secondary-bar {',
    'header.navbar.topbar,',
    'background-color: var(--glpi-mainmenu-bg);',
    '.topbar .nav-link.active',
    '.topbar .trigger-fuzzy',
    '.topbar .user-menu-dropdown-toggle',
    '.topbar.navbar-dark .navbar-toggler-icon',
    '.topbar .dropdown-menu',
    '.topbar .dropdown-item:hover',
    '.topbar .dropdown-header',
] as $horizontalSelector) {
    assertTrue(
        str_contains($designCssNoComments, $horizontalSelector),
        "aurora-design.css must style horizontal layout selector {$horizontalSelector}"
    );
}
assertTrue(
    !preg_match('/header\.navbar,\s*\n?:root\[data-glpi-theme\^="aurora-"\] \.topbar\s*\{[^}]*--tblr-bg-surface/s', $designCssNoComments),
    'aurora-design.css must not overwrite .topbar with --tblr-bg-surface'
);

// 22. Security, SSRF, ReDoS, auth, and endpoint hardening regression checks
$breakoutScss = ThemeResolver::renderCompanyScss([
    'company_name'       => '**//; @import "evil"; /*',
    'company_base_mode'  => 'dark',
    'company_primary'    => '#2563eb',
    'company_secondary'  => '#0ea5e9',
    'company_sidebar_bg' => '#0f172a',
    'company_sidebar_fg' => '#f8fafc',
]);
$firstLine = strtok($breakoutScss, "\n") ?: '';
assertTrue(
    preg_match('#^/\* theme-name: [^*\/]+\*/$#', $firstLine) === 1
    && !str_contains(substr($breakoutScss, strlen($firstLine)), '@import'),
    'renderCompanyScss must strip all *, /, and control characters from theme-name header'
);

$hardenedBlockedUrls = [
    'https://example.com./',
    'https://.example.com/',
    'http://169.254.169.254\\latest/meta-data/',
    'http://localhost\\admin',
    'http://2852039166/',
    'http://0xa9fea9fe/',
    'http://0177.0.0.1/',
    'http://127.1/',
    'http://metadata/',
    'http://redis/',
];
foreach ($hardenedBlockedUrls as $badUrl) {
    assertTrue(
        !WebsiteColorExtractor::validateTargetUrl($badUrl, $publicDns, false)['ok'],
        "SSRF check (direct) must block {$badUrl}"
    );
    assertTrue(
        !WebsiteColorExtractor::validateTargetUrl($badUrl, $emptyDns, true)['ok'],
        "SSRF check (proxy) must block {$badUrl}"
    );
}

$blockedIpv6s = [
    '64:ff9b::169.254.169.254',
    '64:ff9b::a9fe:a9fe',
    '64:ff9b:1::10.0.0.1',
    '2002:7f00:1::',
    '2001::1',
    'ff02::1',
    'fec0::1',
    '100::1',
    '::ffff:0:127.0.0.1',
];
foreach ($blockedIpv6s as $badIp) {
    assertTrue(!WebsiteColorExtractor::isPublicIp($badIp), "isPublicIp must block non-global IPv6 {$badIp}");
}
assertTrue(
    WebsiteColorExtractor::isPublicIp('2606:2800:220:1:248:1893:25c8:1946'),
    'isPublicIp must allow globally routable IPv6'
);

$redosStart = microtime(true);
WebsiteColorExtractor::analyzeDocument(
    '<html><head><meta name="theme-color" content="#2563eb"></head><body></body></html>',
    [str_repeat(',a', 10000) . ' {}'],
    [],
    'https://example.com'
);
$redosElapsed = microtime(true) - $redosStart;
assertTrue(
    $redosElapsed < 0.25,
    "analyzeDocument must run in linear time on crafted selector payload (took {$redosElapsed}s)"
);

$prefFormSrc = (string) file_get_contents(dirname(__DIR__) . '/front/preference.form.php');
assertTrue(
    str_contains($prefFormSrc, "(\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'")
    && str_contains($prefFormSrc, '$user->can($targetUserId, UPDATE)'),
    'preference.form.php must enforce POST and item-level $user->can($targetUserId, UPDATE)'
);
$entityFormSrc = (string) file_get_contents(dirname(__DIR__) . '/front/entity.form.php');
assertTrue(str_contains($entityFormSrc, "(\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'"), 'entity.form.php must enforce POST');
$profileFormSrc = (string) file_get_contents(dirname(__DIR__) . '/front/profile.form.php');
assertTrue(
    str_contains($profileFormSrc, "(\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'")
    && str_contains($profileFormSrc, '$profile->can($profileId, UPDATE)'),
    'profile.form.php must enforce POST and $profile->can($profileId, UPDATE)'
);
$themeCssSrc = (string) file_get_contents(dirname(__DIR__) . '/ajax/theme_css.php');
assertTrue(
    str_contains($themeCssSrc, 'hash_equals($expectedHash')
    && str_contains($themeCssSrc, "header('Vary: Cookie');"),
    'ajax/theme_css.php must verify ?v= hash and emit Vary: Cookie'
);
foreach (['preference.php', 'extract_colors.php'] as $ajaxFile) {
    $ajaxSrc = (string) file_get_contents(dirname(__DIR__) . "/ajax/{$ajaxFile}");
    assertTrue(
        str_contains($ajaxSrc, "header('X-Content-Type-Options: nosniff');"),
        "ajax/{$ajaxFile} must emit X-Content-Type-Options: nosniff"
    );
}
assertTrue(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/ajax/preference.php'), "file_get_contents('php://input', false, null, 0, 4096)"),
    'ajax/preference.php must cap php://input read size'
);
assertTrue(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/src/PreferenceTab.php'), "!Session::haveRight('user', READ)")
    && str_contains((string) file_get_contents(dirname(__DIR__) . '/src/EntityTab.php'), "Session::haveAccessToEntity(\$entityId)")
    && str_contains((string) file_get_contents(dirname(__DIR__) . '/src/ProfileTab.php'), "!Session::haveRight('profile', READ)"),
    'Tab classes must enforce READ rights and entity access in displayTabContentForItem()'
);

// 23. Lifecycle, theme precedence, WCAG contrast crossover, and CSS token parity checks
assertSame('#111827', ThemeResolver::contrastForeground('#bd93f9'), 'Dracula purple requires dark foreground per WCAG 2.1');
assertSame('#111827', ThemeResolver::contrastForeground('#7aa2f7'), 'Tokyo Night blue requires dark foreground per WCAG 2.1');
assertSame('#111827', ThemeResolver::contrastForeground('#3b82f6'), 'Default blue #3b82f6 has higher contrast with dark #111827 text');

$entityTintResolved = ThemeResolver::resolve('', 4, [
    'company_primary'    => '#0f62fe',
    'company_secondary'  => '#0043ce',
    'company_sidebar_bg' => '#161616',
    'company_sidebar_fg' => '#f4f4f4',
    'profile_rules'      => [
        4 => ['palette' => '', 'use_company_colors' => false, 'primary' => '', 'secondary' => '', 'sidebar_bg' => '', 'sidebar_fg' => ''],
    ],
    'entity_rules'       => [
        5 => ['palette' => 'aurora-nord', 'brand_name' => '', 'base_mode' => '', 'use_company_colors' => true, 'primary' => '', 'secondary' => '', 'sidebar_bg' => '', 'sidebar_fg' => ''],
    ],
], [5, 0]);
assertSame('aurora-nord', $entityTintResolved['palette'], 'Profile inheriting empty palette adopts entity palette');
assertSame('#0f62fe', $entityTintResolved['css_vars']['--tblr-primary'] ?? '', 'Profile inheriting entity palette preserves entity use_company_colors tint');

$legacyUserResolved = ThemeResolver::resolve('aurora-catppuccin-mocha', 0, []);
assertSame('aurora-mocha', $legacyUserResolved['palette'], 'ThemeResolver::resolve normalizes legacy aurora-catppuccin-mocha ID');
assertTrue($legacyUserResolved['dark'], 'Normalized legacy dark palette reports dark = true');

$profileStaticTint = ThemeResolver::resolve('', 4, [
    'company_primary' => '#e11d48',
    'profile_rules'   => [
        4 => ['palette' => 'aurora-latte', 'use_company_colors' => true, 'primary' => '', 'secondary' => '', 'sidebar_bg' => '', 'sidebar_fg' => ''],
    ],
]);
$profileStaticCss = ThemeResolver::renderRuntimeCss($profileStaticTint, $palettesDir);
assertTrue(
    str_contains($profileStaticCss, 'html:root[data-glpi-theme="aurora-latte"]:not([data-aurora-hydrated])')
    && !str_contains($profileStaticCss, "\nhtml:root[data-glpi-theme=\"aurora-latte\"] {\n")
    && str_contains($profileStaticCss, '--tblr-table-bg: transparent;'),
    'renderRuntimeCss must scope profile static-palette overrides to :not([data-aurora-hydrated]) and preserve --tblr-table-bg: transparent;'
);

$profileCompanyOverride = ThemeResolver::resolve('', 4, [
    'company_primary' => '#2563eb',
    'profile_rules'   => [
        4 => ['palette' => 'aurora-company', 'use_company_colors' => false, 'primary' => '#ec4899', 'secondary' => '', 'sidebar_bg' => '', 'sidebar_fg' => ''],
    ],
]);
$profileCompanyCss = ThemeResolver::renderRuntimeCss($profileCompanyOverride, $palettesDir);
if (preg_match('/html:root\[data-glpi-theme="aurora-company"\]\s*\{([^}]*)\}/', $profileCompanyCss, $m) === 1) {
    assertTrue(
        !str_contains($m[1], '#ec4899'),
        'Unscoped aurora-company rule must never leak profile override colors'
    );
    preg_match_all('/^\s*(--[a-z0-9-]+)\s*:/m', $m[1], $propMatches);
    $dups = array_diff_assoc($propMatches[1], array_unique($propMatches[1]));
    assertSame([], array_values($dups), 'Unscoped aurora-company rule must emit zero duplicate CSS properties');
} else {
    assertTrue(false, 'renderRuntimeCss must emit html:root[data-glpi-theme="aurora-company"] block');
}

$lightCompanyScssCheck = ThemeResolver::renderCompanyScss([
    'company_name'       => 'Light Corp',
    'company_base_mode'  => 'light',
    'company_primary'    => '#2563eb',
    'company_secondary'  => '#0ea5e9',
    'company_sidebar_bg' => '#0f172a',
    'company_sidebar_fg' => '#f8fafc',
]);
foreach (['--glpi-helpdesk-tiles-section-bg:', '--glpi-timeline-document-bg:', '--tblr-code-color:', '--bs-primary:'] as $token) {
    assertTrue(str_contains($lightCompanyScssCheck, $token), "renderCompanyScss light mode must emit {$token}");
}

$orphanDir = sys_get_temp_dir() . '/aurora-orphan-test-' . bin2hex(random_bytes(4));
mkdir($orphanDir, 0700, true);
file_put_contents($orphanDir . '/.aurora-mocha.scss.tmp.1234', 'partial');
file_put_contents($orphanDir . '/custom.scss', 'keep');
$orphanInstaller = new ThemeInstaller($palettesDir, $orphanDir);
$orphanInstaller->uninstall();
assertTrue(!is_file($orphanDir . '/.aurora-mocha.scss.tmp.1234'), 'ThemeInstaller::uninstall must remove orphaned .aurora-*.scss.tmp.* files');
assertTrue(is_file($orphanDir . '/custom.scss'), 'ThemeInstaller::uninstall must preserve non-Aurora custom.scss');
@unlink($orphanDir . '/custom.scss');
@rmdir($orphanDir);

$settingsSrcCheck = (string) file_get_contents(dirname(__DIR__) . '/src/Settings.php');
$hookSrcCheck = (string) file_get_contents(dirname(__DIR__) . '/hook.php');
$setupSrcCheck = (string) file_get_contents(dirname(__DIR__) . '/setup.php');
assertTrue(
    str_contains($settingsSrcCheck, 'private static bool $suspending = false;')
    && str_contains($settingsSrcCheck, 'self::$suspending = true;')
    && str_contains($settingsSrcCheck, 'if (self::$suspending'),
    'Settings.php must guard palette transition tracking during suspendAuroraPalettes()'
);
assertTrue(
    str_contains($setupSrcCheck, "Settings::get('plugin_activated') !== '1'")
    && str_contains($hookSrcCheck, 'Settings::setPluginActivated(true);')
    && str_contains($hookSrcCheck, '$oldState === \\Plugin::ACTIVATED && $newState !== \\Plugin::ACTIVATED'),
    'setup.php and hook.php must track plugin_activated flag and handle all deactivation state transitions'
);

// 24. Frontend CSS scoping & light Company Brand token parity checks
$animationsCssSrc = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-animations.css');
assertTrue(
    str_contains($animationsCssSrc, ':root[data-glpi-theme^="aurora-"]:not([data-aurora-animations="off"]) .card')
    && !str_contains($animationsCssSrc, ':root[data-aurora-animations="off"] *'),
    'aurora-animations.css must scope rules to Aurora themes and never disable animations globally via *'
);
$palettesCssLightCheck = (string) file_get_contents(dirname(__DIR__) . '/public/aurora-palettes.css');
if (preg_match('/\[data-aurora-company-mode="light"\][^{]*\{([^}]*)\}/s', $palettesCssLightCheck, $lightBlock) === 1) {
    foreach ([
        '--glpi-helpdesk-tiles-section-bg:',
        '--glpi-helpdesk-tabs-section-bg:',
        '--glpi-timeline-document-bg:',
        '--tblr-code-color:',
        '--tblr-link-color:',
        '--tblr-link-hover-color:',
        '--aurora-scrollbar-track:',
    ] as $requiredLightToken) {
        assertTrue(
            str_contains($lightBlock[1], $requiredLightToken),
            "aurora-palettes.css light aurora-company block must define {$requiredLightToken}"
        );
    }
} else {
    assertTrue(false, 'aurora-palettes.css must define light aurora-company block');
}

echo "Aurora Themes PHP tests: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
