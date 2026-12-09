<?php

/**
 * Aurora Themes — Admin configuration page (Setup > Plugins > Aurora Themes).
 *
 * Lets administrators define:
 *  1. The Company Brand palette (name, light/dark base, primary/accent/sidebar colors).
 *  2. An optional global default palette.
 *  3. Per-GLPI-profile default palettes and optional company/profile color overrides.
 *
 * Precedence is always: User preference > Active Profile rule > Global default > GLPI default.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use GlpiPlugin\Aurorathemes\ConfigForm;
use GlpiPlugin\Aurorathemes\PaletteRegistry;
use GlpiPlugin\Aurorathemes\Settings;
use GlpiPlugin\Aurorathemes\ThemeInstaller;

global $CFG_GLPI, $DB;

\Session::checkRight('config', UPDATE);

$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// Load all GLPI profiles (ordered alphabetically).
$profiles = [];
if (isset($DB) && method_exists($DB, 'request')) {
    $iterator = $DB->request([
        'SELECT' => ['id', 'name', 'interface'],
        'FROM'   => 'glpi_profiles',
        'ORDER'  => ['name ASC'],
    ]);
    foreach ($iterator as $row) {
        $pid = (int) ($row['id'] ?? 0);
        if ($pid > 0) {
            $profiles[$pid] = [
                'id'        => $pid,
                'name'      => (string) ($row['name'] ?? "Profile #{$pid}"),
                'interface' => (string) ($row['interface'] ?? 'central'),
            ];
        }
    }
}

$webDir = Settings::pluginWebDir();
$self = $webDir . '/front/config.php';

if (isset($_POST['save_aurora_config'])) {
    $result = ConfigForm::validate($_POST, array_keys($profiles));
    if ($result['errors'] === []) {
        \Config::setConfigurationValues(Settings::CONTEXT, $result['values']);
        Settings::reset();

        $sync = (new ThemeInstaller())->syncCompanyPalette(Settings::structured());
        if ($sync['written']) {
            \Session::addMessageAfterRedirect(
                $esc('Aurora Themes configuration saved and Company Brand SCSS palette synced.')
            );
        } else {
            \Session::addMessageAfterRedirect(
                $esc('Aurora Themes configuration saved (runtime CSS active; GLPI_THEMES_DIR sync note: ' . ($sync['error'] ?? 'unwritable') . ').'),
                false,
                WARNING
            );
        }
    } else {
        foreach ($result['errors'] as $err) {
            \Session::addMessageAfterRedirect($esc($err), false, ERROR);
        }
    }
    \Html::redirect($self);
}

$config = Settings::structured();
$palettes = PaletteRegistry::all($config);
$companyLabel = Settings::companyPaletteLabel($config['company_name']);

\Html::header('Aurora Themes', '', 'config', 'plugin');

echo '<div class="container-xl my-3" id="aurora-config-root">';
echo '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">';
echo '<div>';
echo '<h1 class="h2 mb-1">Aurora Themes &mdash; Company Brand &amp; Profile Rules</h1>';
echo '<p class="text-secondary mb-0">Configure your company color scheme and assign default themes per GLPI profile.</p>';
echo '</div>';
echo '<span class="badge bg-primary-lt">v' . $esc(PLUGIN_AURORATHEMES_VERSION) . '</span>';
echo '</div>';

echo '<div class="alert alert-info mb-3" role="note">';
echo '<div class="w-100">';
echo '<div class="fw-semibold mb-2">Theme priority order (first match wins):</div>';
echo '<ol class="aurora-precedence-list mb-2">';
echo '<li><strong>1. User choice</strong> <span class="text-secondary">(User menu &rarr; Aurora Themes or My Settings)</span></li>';
echo '<li><strong>2. Active Profile</strong> <span class="text-secondary">(Administration &rarr; Profiles)</span></li>';
echo '<li><strong>3. Active Entity</strong> <span class="text-secondary">(Administration &rarr; Entities, inherits parent)</span></li>';
echo '<li><strong>4. Global default</strong> <span class="text-secondary">(configured below)</span></li>';
echo '<li><strong>5. GLPI built-in default</strong></li>';
echo '</ol>';
echo '<div class="small text-secondary">A user\'s personal theme always takes priority over profile, entity, and global defaults.</div>';
echo '</div>';
echo '</div>';

echo '<form method="post" action="' . $esc($self) . '">';

// --- Card 1: Company Brand Palette & Global Default ---
echo '<div class="card mb-4">';
echo '<div class="card-header"><h2 class="card-title h3 mb-0">Company Brand Palette</h2></div>';
echo '<div class="card-body">';

// Auto-detect from company website URL
$extractEndpoint = $webDir . '/ajax/extract_colors.php';
echo '<div class="rounded border aurora-extractor-box p-3 mb-4" data-aurora-extractor="company" data-aurora-endpoint="' . $esc($extractEndpoint) . '">';
echo '<label class="form-label fw-semibold" for="aurora-company-url">Auto-detect colors from your company website</label>';
echo '<div class="input-group">';
echo '<input type="url" class="form-control aurora-extract-url" id="aurora-company-url" '
    . 'placeholder="https://www.your-company.com" autocomplete="url">';
echo '<button type="button" class="btn btn-outline-primary aurora-extract-btn">Detect &amp; Apply Colors</button>';
echo '</div>';
echo '<div class="form-hint">Fetches public HTML/CSS metadata (theme-color, brand CSS variables, navigation colors) and fills the fields below automatically. Click <strong>Save configuration</strong> to persist.</div>';
echo '<div class="small mt-2 d-none aurora-extract-status" role="status" aria-live="polite"></div>';
echo '<div class="d-flex flex-wrap align-items-center gap-2 mt-2 d-none aurora-extract-swatches"></div>';
echo '</div>';

// Live preview banner
echo '<div class="rounded border p-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3" id="aurora-company-preview" '
    . 'style="background:' . $esc($config['company_sidebar_bg']) . ';color:' . $esc($config['company_sidebar_fg']) . ';border-color:' . $esc($config['company_primary']) . ' !important;">';
echo '<div>';
echo '<div class="fw-bold fs-4" id="aurora-preview-title">' . $esc($companyLabel) . '</div>';
echo '<div class="small opacity-75">Live preview of sidebar background, text, primary button, and link accent.</div>';
echo '</div>';
echo '<div class="d-flex align-items-center gap-2">';
echo '<span class="badge px-3 py-2" id="aurora-preview-primary" style="background:' . $esc($config['company_primary']) . ';color:#fff;">Primary Action</span>';
echo '<span class="fw-semibold text-decoration-underline" id="aurora-preview-secondary" style="color:' . $esc($config['company_secondary']) . ';">Link Accent</span>';
echo '</div>';
echo '</div>';

echo '<div class="row g-3 mb-3">';
echo '<div class="col-md-4">';
echo '<label class="form-label" for="aurora-company-name">Company brand label</label>';
echo '<input type="text" class="form-control" id="aurora-company-name" name="company_name" maxlength="60" '
    . 'placeholder="e.g. Acme" value="' . $esc($config['company_name']) . '">';
echo '<div class="form-hint">Displayed as "&lt;Name&gt; Brand" in the theme switcher (defaults to "Company Brand").</div>';
echo '</div>';

echo '<div class="col-md-4">';
echo '<label class="form-label" for="aurora-company-mode">Company base surface mode</label>';
echo '<select class="form-select" id="aurora-company-mode" name="company_base_mode">';
echo '<option value="dark"' . ($config['company_base_mode'] === 'dark' ? ' selected' : '') . '>Dark surface</option>';
echo '<option value="light"' . ($config['company_base_mode'] === 'light' ? ' selected' : '') . '>Light surface</option>';
echo '</select>';
echo '</div>';

echo '<div class="col-md-4">';
echo '<label class="form-label" for="aurora-global-default">Global default palette</label>';
echo '<select class="form-select" id="aurora-global-default" name="global_default_palette">';
echo '<option value=""' . ($config['global_default_palette'] === '' ? ' selected' : '') . '>GLPI built-in default (none)</option>';
foreach ($palettes as $pid => $meta) {
    $selected = $config['global_default_palette'] === $pid ? ' selected' : '';
    echo '<option value="' . $esc($pid) . '"' . $selected . '>' . $esc($meta['name']) . '</option>';
}
echo '</select>';
echo '<div class="form-hint">Used for profiles set to "Inherit global default".</div>';
echo '</div>';
echo '</div>';

// 4 company color pickers
$companyColors = [
    ['name' => 'company_primary',    'id' => 'aurora-company-primary',    'label' => 'Primary brand color',      'hint' => 'Buttons, focus rings, active nav'],
    ['name' => 'company_secondary',  'id' => 'aurora-company-secondary',  'label' => 'Secondary / link color',   'hint' => 'Links, secondary highlights'],
    ['name' => 'company_sidebar_bg', 'id' => 'aurora-company-sidebar-bg', 'label' => 'Sidebar background',       'hint' => 'Left menu & helpdesk header'],
    ['name' => 'company_sidebar_fg', 'id' => 'aurora-company-sidebar-fg', 'label' => 'Sidebar text & icons',     'hint' => 'Navigation labels & icons'],
];

echo '<div class="row g-3">';
foreach ($companyColors as $col) {
    $val = (string) $config[$col['name']];
    echo '<div class="col-sm-6 col-lg-3">';
    echo '<label class="form-label" for="' . $esc($col['id']) . '">' . $esc($col['label']) . '</label>';
    echo '<div class="input-group">';
    echo '<input type="color" class="form-control form-control-color aurora-color-input" '
        . 'id="' . $esc($col['id']) . '" name="' . $esc($col['name']) . '" '
        . 'value="' . $esc($val) . '" data-aurora-preview="' . $esc($col['name']) . '">';
    echo '<input type="text" class="form-control font-monospace aurora-hex-mirror" '
        . 'value="' . $esc($val) . '" maxlength="7" aria-label="' . $esc($col['label']) . ' hex" '
        . 'data-aurora-target="' . $esc($col['id']) . '">';
    echo '</div>';
    echo '<div class="form-hint">' . $esc($col['hint']) . '</div>';
    echo '</div>';
}
echo '</div>';

echo '</div></div>';

// --- Card 2: Aesthetic Client-Side List Sorting ---
echo '<div class="card mb-4">';
echo '<div class="card-header"><h2 class="card-title h3 mb-0">Aesthetic List Sorting (Client-Side)</h2></div>';
echo '<div class="card-body">';
echo '<p class="text-secondary mb-3">Purely visual client-side ordering for GLPI menus, card grids, and non-form list tables. ';
echo 'Never alters GLPI forms, pagination, or server data. Disabled by default in both global and user settings; once enabled here, each user can opt in under <em>My Settings &rarr; Aurora Themes</em>.</p>';
echo '<input type="hidden" name="list_sort_submitted" value="1">';

echo '<div class="mb-3">';
echo '<label class="form-check form-switch">';
echo '<input class="form-check-input" type="checkbox" id="aurora-list-sort-enabled" name="list_sort_enabled" value="1"'
    . ($config['list_sort_enabled'] ? ' checked' : '') . '>';
echo '<span class="form-check-label fw-semibold">Enable aesthetic list sorting globally</span>';
echo '</label>';
echo '<div class="form-hint">Off by default. Users still keep sorting disabled individually until they turn it on in their own preferences.</div>';
echo '</div>';

echo '<div class="row g-3 align-items-end">';
echo '<div class="col-md-5">';
echo '<label class="form-label" for="aurora-default-list-sort">Default list sorting mode</label>';
echo '<select class="form-select" id="aurora-default-list-sort" name="default_list_sort">';
foreach (Settings::LIST_SORT_MODES as $modeKey => $modeLabel) {
    $sel = $config['default_list_sort'] === $modeKey ? ' selected' : '';
    echo '<option value="' . $esc($modeKey) . '"' . $sel . '>' . $esc($modeLabel) . '</option>';
}
echo '</select>';
echo '</div>';

echo '<div class="col-md-7">';
echo '<div class="form-label">Apply aesthetic sorting to</div>';
echo '<div class="d-flex flex-wrap gap-3">';
echo '<label class="form-check form-switch mb-0">';
echo '<input class="form-check-input" type="checkbox" name="list_sort_menus" value="1"' . ($config['list_sort_menus'] ? ' checked' : '') . '>';
echo '<span class="form-check-label">Navigation menus &amp; submenus (CSS order)</span>';
echo '</label>';
echo '<label class="form-check form-switch mb-0">';
echo '<input class="form-check-input" type="checkbox" name="list_sort_cards" value="1"' . ($config['list_sort_cards'] ? ' checked' : '') . '>';
echo '<span class="form-check-label">Helpdesk &amp; dashboard card grids (CSS order)</span>';
echo '</label>';
echo '<label class="form-check form-switch mb-0">';
echo '<input class="form-check-input" type="checkbox" name="list_sort_tables" value="1"' . ($config['list_sort_tables'] ? ' checked' : '') . '>';
echo '<span class="form-check-label">List tables (non-form rows)</span>';
echo '</label>';
echo '</div>';
echo '</div>';
echo '</div>';

echo '</div></div>';

// --- Card 3: Per-Profile Theme & Company Color Rules ---
echo '<div class="card mb-4">';
echo '<div class="card-header"><h2 class="card-title h3 mb-0">Per-Profile Theme &amp; Color Adaptation</h2></div>';
echo '<div class="table-responsive">';
echo '<table class="table table-vcenter card-table mb-0">';
echo '<thead><tr>';
echo '<th>GLPI Profile</th>';
echo '<th style="min-width:13rem;">Default Palette</th>';
echo '<th class="text-nowrap">Company Colors</th>';
echo '<th style="min-width:19rem;">Custom Profile Colors (optional)</th>';
echo '</tr></thead><tbody>';

if ($profiles === []) {
    echo '<tr><td colspan="4" class="text-secondary text-center py-4">No GLPI profiles found.</td></tr>';
} else {
    foreach ($profiles as $pid => $prof) {
        $rule = $config['profile_rules'][$pid] ?? [
            'palette'            => '',
            'use_company_colors' => false,
            'primary'            => '',
            'secondary'          => '',
            'sidebar_bg'         => '',
            'sidebar_fg'         => '',
        ];
        $hasCustom = $rule['primary'] !== ''
            || $rule['secondary'] !== ''
            || $rule['sidebar_bg'] !== ''
            || $rule['sidebar_fg'] !== '';

        $pPrimary = $rule['primary'] !== '' ? $rule['primary'] : $config['company_primary'];
        $pSecondary = $rule['secondary'] !== '' ? $rule['secondary'] : $config['company_secondary'];
        $pSidebarBg = $rule['sidebar_bg'] !== '' ? $rule['sidebar_bg'] : $config['company_sidebar_bg'];
        $pSidebarFg = $rule['sidebar_fg'] !== '' ? $rule['sidebar_fg'] : $config['company_sidebar_fg'];

        $ifaceBadge = $prof['interface'] === 'helpdesk'
            ? '<span class="badge bg-azure-lt ms-2">helpdesk</span>'
            : '<span class="badge bg-secondary-lt ms-2">central</span>';

        echo '<tr data-aurora-profile-row="' . $pid . '">';
        echo '<td class="fw-semibold">' . $esc($prof['name']) . $ifaceBadge . '</td>';

        echo '<td>';
        echo '<select class="form-select form-select-sm" name="profiles[' . $pid . '][palette]" aria-label="Default palette for ' . $esc($prof['name']) . '">';
        echo '<option value=""' . ($rule['palette'] === '' ? ' selected' : '') . '>Inherit global default</option>';
        foreach ($palettes as $palId => $meta) {
            $sel = $rule['palette'] === $palId ? ' selected' : '';
            echo '<option value="' . $esc($palId) . '"' . $sel . '>' . $esc($meta['name']) . '</option>';
        }
        echo '</select>';
        echo '</td>';

        echo '<td>';
        echo '<label class="form-check form-switch mb-0">';
        echo '<input class="form-check-input" type="checkbox" name="profiles[' . $pid . '][use_company_colors]" value="1"'
            . ($rule['use_company_colors'] ? ' checked' : '') . '>';
        echo '<span class="form-check-label small">Tint with company colors</span>';
        echo '</label>';
        echo '</td>';

        echo '<td>';
        echo '<div class="d-flex flex-wrap align-items-center gap-2">';
        echo '<label class="form-check form-switch mb-0 me-2">';
        echo '<input class="form-check-input aurora-profile-custom-toggle" type="checkbox" '
            . 'name="profiles[' . $pid . '][custom_colors_enabled]" value="1" '
            . 'data-aurora-profile-id="' . $pid . '"' . ($hasCustom ? ' checked' : '') . '>';
        echo '<span class="form-check-label small">Override</span>';
        echo '</label>';

        $hiddenCls = $hasCustom ? '' : ' d-none';
        echo '<div class="d-inline-flex align-items-center gap-1 aurora-profile-pickers' . $hiddenCls . '" data-aurora-pickers="' . $pid . '">';
        echo '<input type="color" class="form-control form-control-color" style="width:2.1rem;height:1.9rem;padding:2px;" '
            . 'title="Primary color" name="profiles[' . $pid . '][primary]" value="' . $esc($pPrimary) . '">';
        echo '<input type="color" class="form-control form-control-color" style="width:2.1rem;height:1.9rem;padding:2px;" '
            . 'title="Secondary / link color" name="profiles[' . $pid . '][secondary]" value="' . $esc($pSecondary) . '">';
        echo '<input type="color" class="form-control form-control-color" style="width:2.1rem;height:1.9rem;padding:2px;" '
            . 'title="Sidebar background" name="profiles[' . $pid . '][sidebar_bg]" value="' . $esc($pSidebarBg) . '">';
        echo '<input type="color" class="form-control form-control-color" style="width:2.1rem;height:1.9rem;padding:2px;" '
            . 'title="Sidebar text" name="profiles[' . $pid . '][sidebar_fg]" value="' . $esc($pSidebarFg) . '">';
        echo '</div>';
        echo '</div>';
        echo '</td>';

        echo '</tr>';
    }
}

echo '</tbody></table></div></div>';

echo '<div class="d-flex justify-content-end gap-2">';
echo '<button type="submit" name="save_aurora_config" value="1" class="btn btn-primary">Save configuration</button>';
echo '</div>';

\Html::closeForm();
echo '</div>';

\Html::footer();
