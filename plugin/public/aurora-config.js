/*
 * Aurora Themes — Admin configuration, EntityTab, ProfileTab, and Website Color Extractor UI.
 *
 * Uses event delegation on document so dynamically loaded GLPI 11/12 AJAX tabs
 * (Administration > Entities / Profiles > Aurora Themes) work automatically.
 * CSP-safe: no inline handlers, no eval, no innerHTML.
 */
(function () {
  'use strict';

  const HEX_RE = /^#[0-9a-fA-F]{6}$/;

  function readCsrfToken(scopeEl) {
    const meta = document.querySelector('meta[property="glpi:csrf_token"]');
    if (meta && meta.getAttribute('content')) {
      return meta.getAttribute('content');
    }
    const form = scopeEl ? scopeEl.closest('form') : null;
    const input = form ? form.querySelector('input[name="_glpi_csrf_token"]') : null;
    return input ? input.value : '';
  }

  function contrastForeground(hex) {
    if (!HEX_RE.test(hex)) {
      return '#ffffff';
    }
    const channels = [1, 3, 5].map(function (offset) {
      const c = parseInt(hex.slice(offset, offset + 2), 16) / 255;
      return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    });
    const luminance = 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
    const contrastDark = (luminance + 0.05) / 0.06033;
    const contrastWhite = 1.05 / (luminance + 0.05);
    return contrastDark >= contrastWhite ? '#111827' : '#ffffff';
  }

  function applyPreviewBanner(ids, defaultTitle, titleSuffix) {
    const preview = document.getElementById(ids.preview);
    if (!preview) {
      return;
    }
    const primary = document.getElementById(ids.primary);
    const secondary = document.getElementById(ids.secondary);
    const sidebarBg = document.getElementById(ids.sidebarBg);
    const sidebarFg = document.getElementById(ids.sidebarFg);
    const nameInput = document.getElementById(ids.name);
    const previewTitle = document.getElementById(ids.title);
    const previewPrimary = document.getElementById(ids.swatchPrimary);
    const previewSecondary = document.getElementById(ids.swatchSecondary);

    if (sidebarBg) {
      preview.style.backgroundColor = sidebarBg.value;
    }
    if (sidebarFg) {
      preview.style.color = sidebarFg.value;
    }
    if (primary) {
      preview.style.setProperty('border-color', primary.value, 'important');
      if (previewPrimary) {
        previewPrimary.style.backgroundColor = primary.value;
        if (previewPrimary.textContent && previewPrimary.textContent.trim() !== '') {
          previewPrimary.style.color = contrastForeground(primary.value);
        }
      }
    }
    if (secondary && previewSecondary) {
      previewSecondary.style.color = secondary.value;
    }
    if (nameInput && previewTitle) {
      const label = nameInput.value.trim();
      previewTitle.textContent = label ? (label + titleSuffix) : defaultTitle;
    }
  }

  function updateCompanyPreview() {
    applyPreviewBanner(
      {
        preview: 'aurora-company-preview',
        primary: 'aurora-company-primary',
        secondary: 'aurora-company-secondary',
        sidebarBg: 'aurora-company-sidebar-bg',
        sidebarFg: 'aurora-company-sidebar-fg',
        name: 'aurora-company-name',
        title: 'aurora-preview-title',
        swatchPrimary: 'aurora-preview-primary',
        swatchSecondary: 'aurora-preview-secondary'
      },
      'Company Brand',
      ' Brand'
    );
  }

  function updateUserCustomPreview() {
    applyPreviewBanner(
      {
        preview: 'aurora-user-custom-preview',
        primary: 'aurora-user-primary',
        secondary: 'aurora-user-secondary',
        sidebarBg: 'aurora-user-sidebar-bg',
        sidebarFg: 'aurora-user-sidebar-fg',
        name: 'aurora-user-theme-name',
        title: 'aurora-user-preview-title',
        swatchPrimary: 'aurora-user-preview-primary',
        swatchSecondary: 'aurora-user-preview-secondary'
      },
      'My Custom Theme',
      ''
    );
  }

  function setColorField(inputEl, hex) {
    if (!(inputEl instanceof HTMLInputElement) || !HEX_RE.test(hex)) {
      return;
    }
    const normalized = hex.toLowerCase();
    inputEl.value = normalized;
    if (inputEl.id) {
      const mirror = document.querySelector('.aurora-hex-mirror[data-aurora-target="' + inputEl.id + '"]');
      if (mirror instanceof HTMLInputElement) {
        mirror.value = normalized;
      }
    }
  }

  function applyExtractedPalette(box, mode, data) {
    if (mode === 'company') {
      const nameInput = document.getElementById('aurora-company-name');
      const modeSelect = document.getElementById('aurora-company-mode');
      const globalSelect = document.getElementById('aurora-global-default');

      if (nameInput instanceof HTMLInputElement && data.brand_name && !nameInput.value.trim()) {
        nameInput.value = String(data.brand_name).slice(0, 60);
      }
      if (modeSelect instanceof HTMLSelectElement && (data.base_mode === 'dark' || data.base_mode === 'light')) {
        modeSelect.value = data.base_mode;
      }
      if (globalSelect instanceof HTMLSelectElement && globalSelect.value === '') {
        globalSelect.value = 'aurora-company';
      }

      setColorField(document.getElementById('aurora-company-primary'), data.primary || '');
      setColorField(document.getElementById('aurora-company-secondary'), data.secondary || '');
      setColorField(document.getElementById('aurora-company-sidebar-bg'), data.sidebar_bg || '');
      setColorField(document.getElementById('aurora-company-sidebar-fg'), data.sidebar_fg || '');
      updateCompanyPreview();
      return;
    }

    if (mode === 'entity') {
      const tab = box.closest('#aurora-entity-tab');
      if (!tab) {
        return;
      }
      const brandInput = tab.querySelector('#aurora-entity-brand');
      const baseModeSelect = tab.querySelector('#aurora-entity-base-mode');
      const paletteSelect = tab.querySelector('#aurora-entity-palette');
      const customToggle = tab.querySelector('.aurora-tab-custom-toggle');
      const colorBox = tab.querySelector('#aurora-entity-color-box');

      if (brandInput instanceof HTMLInputElement && data.brand_name && !brandInput.value.trim()) {
        brandInput.value = String(data.brand_name).slice(0, 60);
      }
      if (baseModeSelect instanceof HTMLSelectElement && (data.base_mode === 'dark' || data.base_mode === 'light')) {
        baseModeSelect.value = data.base_mode;
      }
      if (paletteSelect instanceof HTMLSelectElement && paletteSelect.value === '') {
        paletteSelect.value = 'aurora-company';
      }
      if (customToggle instanceof HTMLInputElement) {
        customToggle.checked = true;
      }
      if (colorBox) {
        colorBox.classList.remove('d-none');
      }

      setColorField(tab.querySelector('input[name="primary"]'), data.primary || '');
      setColorField(tab.querySelector('input[name="secondary"]'), data.secondary || '');
      setColorField(tab.querySelector('input[name="sidebar_bg"]'), data.sidebar_bg || '');
      setColorField(tab.querySelector('input[name="sidebar_fg"]'), data.sidebar_fg || '');
    }
  }

  function renderDetectedSwatches(box, mode, swatches) {
    const row = box.querySelector('.aurora-extract-swatches');
    if (!row) {
      return;
    }
    while (row.firstChild) {
      row.removeChild(row.firstChild);
    }

    if (!Array.isArray(swatches) || swatches.length === 0) {
      row.classList.add('d-none');
      return;
    }

    const label = document.createElement('span');
    label.className = 'small text-secondary';
    label.textContent = 'Detected palette (click = Primary, Shift+click = Secondary):';
    row.appendChild(label);

    swatches.forEach(function (hex) {
      if (typeof hex !== 'string' || !HEX_RE.test(hex)) {
        return;
      }
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm d-inline-flex align-items-center gap-1 py-0 px-2 border';
      btn.setAttribute('title', 'Click to set Primary, Shift+click to set Secondary (' + hex + ')');

      const dot = document.createElement('span');
      dot.style.width = '12px';
      dot.style.height = '12px';
      dot.style.borderRadius = '999px';
      dot.style.display = 'inline-block';
      dot.style.backgroundColor = hex;
      dot.style.border = '1px solid rgba(128,128,128,0.4)';

      const code = document.createElement('span');
      code.className = 'font-monospace small';
      code.textContent = hex;

      btn.appendChild(dot);
      btn.appendChild(code);

      btn.addEventListener('click', function (ev) {
        const useSecondary = Boolean(ev.shiftKey);
        if (mode === 'company') {
          setColorField(
            document.getElementById(useSecondary ? 'aurora-company-secondary' : 'aurora-company-primary'),
            hex
          );
          updateCompanyPreview();
        } else if (mode === 'entity') {
          const tab = box.closest('#aurora-entity-tab');
          if (tab) {
            setColorField(
              tab.querySelector(useSecondary ? 'input[name="secondary"]' : 'input[name="primary"]'),
              hex
            );
          }
        }
      });

      row.appendChild(btn);
    });

    row.classList.remove('d-none');
  }

  function runExtraction(box) {
    const endpoint = box.getAttribute('data-aurora-endpoint') || '';
    const mode = box.getAttribute('data-aurora-extractor') || 'company';
    const urlInput = box.querySelector('.aurora-extract-url');
    const btn = box.querySelector('.aurora-extract-btn');
    const status = box.querySelector('.aurora-extract-status');

    if (!(urlInput instanceof HTMLInputElement) || !(btn instanceof HTMLButtonElement) || !endpoint) {
      return;
    }

    const url = urlInput.value.trim();
    if (!url) {
      if (status) {
        status.textContent = 'Please enter a website URL first (e.g. https://example.com).';
        status.className = 'small mt-2 text-danger aurora-extract-status';
      }
      urlInput.focus();
      return;
    }

    const originalText = btn.textContent || 'Detect & Apply Colors';
    btn.disabled = true;
    btn.textContent = 'Analyzing...';
    if (status) {
      status.textContent = 'Fetching website colors...';
      status.className = 'small mt-2 text-secondary aurora-extract-status';
    }

    const headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const csrf = readCsrfToken(box);
    if (csrf) {
      headers['X-Glpi-Csrf-Token'] = csrf;
    }

    window.fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: JSON.stringify({ url: url })
    })
      .then(function (resp) {
        return resp.json().catch(function () {
          return { ok: false, error: 'Invalid response from server (HTTP ' + resp.status + ').' };
        });
      })
      .then(function (data) {
        if (!data || !data.ok) {
          if (status) {
            status.textContent = (data && data.error) ? String(data.error) : 'Could not extract colors from this website.';
            status.className = 'small mt-2 text-danger aurora-extract-status';
          }
          renderDetectedSwatches(box, mode, []);
          return;
        }

        applyExtractedPalette(box, mode, data);
        renderDetectedSwatches(box, mode, data.swatches || []);

        if (status) {
          const summary = 'Applied ' + (data.base_mode || 'dark') + ' palette ('
            + data.primary + ' / ' + data.secondary + ') from ' + (data.url || url)
            + '. Review the preview and click Save to persist.';
          status.textContent = summary;
          status.className = 'small mt-2 text-success aurora-extract-status';
        }
      })
      .catch(function () {
        if (status) {
          status.textContent = 'Network error while contacting Aurora Themes extractor.';
          status.className = 'small mt-2 text-danger aurora-extract-status';
        }
      })
      .finally(function () {
        btn.disabled = false;
        btn.textContent = originalText;
      });
  }

  document.addEventListener('click', function (ev) {
    const target = ev.target;
    if (!(target instanceof Element)) {
      return;
    }
    const btn = target.closest('.aurora-extract-btn');
    if (btn) {
      const box = btn.closest('[data-aurora-extractor]');
      if (box) {
        ev.preventDefault();
        runExtraction(box);
      }
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter') {
      return;
    }
    const target = ev.target;
    if (target instanceof HTMLInputElement && target.classList.contains('aurora-extract-url')) {
      const box = target.closest('[data-aurora-extractor]');
      if (box) {
        ev.preventDefault();
        runExtraction(box);
      }
    }
  });

  document.addEventListener('input', function (ev) {
    const target = ev.target;
    if (!(target instanceof HTMLInputElement)) {
      return;
    }

    if (target.id === 'aurora-company-name') {
      updateCompanyPreview();
      return;
    }

    if (target.id === 'aurora-user-theme-name') {
      updateUserCustomPreview();
      return;
    }

    if (target.classList.contains('aurora-color-input')) {
      const mirror = document.querySelector('.aurora-hex-mirror[data-aurora-target="' + target.id + '"]');
      if (mirror instanceof HTMLInputElement) {
        mirror.value = target.value.toLowerCase();
      }
      updateCompanyPreview();
      updateUserCustomPreview();
      return;
    }

    if (target.classList.contains('aurora-hex-mirror')) {
      const val = target.value.trim();
      const targetId = target.getAttribute('data-aurora-target');
      const colorInput = targetId ? document.getElementById(targetId) : null;
      if (colorInput instanceof HTMLInputElement && HEX_RE.test(val)) {
        colorInput.value = val.toLowerCase();
        updateCompanyPreview();
        updateUserCustomPreview();
      }
    }
  });

  document.addEventListener('change', function (ev) {
    const target = ev.target;

    // Global config page: per-profile custom color pickers
    if (target instanceof HTMLInputElement && target.classList.contains('aurora-profile-custom-toggle')) {
      const pid = target.getAttribute('data-aurora-profile-id');
      const pickers = pid ? document.querySelector('[data-aurora-pickers="' + pid + '"]') : null;
      if (pickers) {
        pickers.classList.toggle('d-none', !target.checked);
      }
      return;
    }

    // EntityTab & ProfileTab: custom color box toggle
    if (target instanceof HTMLInputElement && target.classList.contains('aurora-tab-custom-toggle')) {
      const selector = target.getAttribute('data-aurora-target-box');
      const box = selector ? document.querySelector(selector) : null;
      if (box) {
        box.classList.toggle('d-none', !target.checked);
      }
      return;
    }

    // EntityTab: inherit vs customize toggle
    if (target instanceof HTMLSelectElement && target.classList.contains('aurora-entity-mode-select')) {
      const container = target.closest('#aurora-entity-tab');
      const customBox = container ? container.querySelector('.aurora-entity-custom-fields') : null;
      if (customBox) {
        customBox.classList.toggle('d-none', target.value !== 'custom');
      }
    }
  });

  // PreferenceTab: CSP-safe local click history reset button
  document.addEventListener('click', function (ev) {
    const target = ev.target;
    if (!(target instanceof Element)) {
      return;
    }
    const resetBtn = target.closest('#aurora-pref-reset-usage');
    if (!resetBtn) {
      return;
    }
    if (window.AuroraListSort && typeof window.AuroraListSort.clearUsage === 'function') {
      window.AuroraListSort.clearUsage();
    } else {
      try {
        window.localStorage.removeItem('aurora_themes_usage_v1');
      } catch (_err) {
        // Ignore storage errors.
      }
    }
    const status = document.getElementById('aurora-pref-reset-status');
    if (status) {
      status.textContent = 'Local click history cleared.';
      status.classList.remove('d-none');
    }
  });

  // PreferenceTab: populate the 4 color pickers from the selected base palette defaults
  document.addEventListener('click', function (ev) {
    const target = ev.target;
    if (!(target instanceof Element)) {
      return;
    }
    const loadBtn = target.closest('#aurora-user-load-base');
    if (!loadBtn) {
      return;
    }
    const box = document.getElementById('aurora-user-custom-box');
    const baseSelect = document.getElementById('aurora-user-theme-base');
    if (!box || !(baseSelect instanceof HTMLSelectElement)) {
      return;
    }
    try {
      const defaultsMap = JSON.parse(box.getAttribute('data-aurora-base-palettes') || '{}');
      const paletteDefaults = defaultsMap && typeof defaultsMap === 'object'
        ? defaultsMap[baseSelect.value]
        : null;
      if (!paletteDefaults || typeof paletteDefaults !== 'object') {
        return;
      }
      setColorField(document.getElementById('aurora-user-primary'), paletteDefaults.primary || '');
      setColorField(document.getElementById('aurora-user-secondary'), paletteDefaults.secondary || '');
      setColorField(document.getElementById('aurora-user-sidebar-bg'), paletteDefaults.sidebar_bg || '');
      setColorField(document.getElementById('aurora-user-sidebar-fg'), paletteDefaults.sidebar_fg || '');
      updateUserCustomPreview();
    } catch (_err) {
      // Ignore malformed palette defaults metadata.
    }
  });
})();
