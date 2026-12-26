/*
 * Aurora Themes for GLPI 11 & 12 — Quick Theme & Animation Switcher
 *
 * CSP-safe vanilla JavaScript: zero external dependencies, no eval, no innerHTML.
 * Enforces precedence: User preference > Active Profile rule > Global default > GLPI default.
 * Persists palette overrides to GLPI's user preference endpoint and allows resetting back
 * to the active profile / company default in one click.
 */
(function () {
  'use strict';

  const STORAGE_THEME_KEY = 'aurora_themes_palette';
  const STORAGE_ANIM_KEY = 'aurora_themes_animations';
  const COMPANY_PALETTE_ID = 'aurora-company';
  const CUSTOM_PALETTE_ID = 'aurora-custom';
  const SAFE_PROP_RE = /^--(tblr|bs|glpi|aurora)-[a-z0-9-]+$/;
  const SAFE_VALUE_RE = /^(#[0-9a-fA-F]{6}|\d{1,3},\s*\d{1,3},\s*\d{1,3}|rgba\(\d{1,3},\s*\d{1,3},\s*\d{1,3},\s*0?\.\d+\))$/;

  const FALLBACK_PALETTES = [
    { id: 'aurora-company', name: 'Company Brand', dark: true, swatches: ['#0b1120', '#1c2434', '#3b82f6', '#6366f1'] },
    { id: 'aurora-mocha', name: 'Catppuccin Mocha', dark: true, swatches: ['#141420', '#222335', '#cba6f7', '#89b4fa'] },
    { id: 'aurora-latte', name: 'Catppuccin Latte', dark: false, swatches: ['#e6e9f2', '#ffffff', '#7c3aed', '#1d4ed8'] },
    { id: 'aurora-tokyo-night', name: 'Tokyo Night', dark: true, swatches: ['#12131d', '#1e2132', '#7aa2f7', '#bb9af7'] },
    { id: 'aurora-nord', name: 'Nord', dark: true, swatches: ['#1e222b', '#2e3440', '#88c0d0', '#8fbcbb'] },
    { id: 'aurora-dracula', name: 'Dracula', dark: true, swatches: ['#191a24', '#282a36', '#bd93f9', '#ff79c6'] }
  ];

  let appliedCustomProps = [];
  let transitionTimer = null;

  function readMeta(name) {
    const el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') || '' : '';
  }

  function readCsrfToken() {
    const el = document.querySelector('meta[property="glpi:csrf_token"]');
    return el ? el.getAttribute('content') || '' : '';
  }

  function loadPalettes() {
    const raw = readMeta('aurora-themes-list');
    if (!raw) {
      return FALLBACK_PALETTES;
    }
    try {
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) && parsed.length > 0 ? parsed : FALLBACK_PALETTES;
    } catch (_err) {
      return FALLBACK_PALETTES;
    }
  }

  function loadResolved() {
    const raw = readMeta('aurora-themes-resolved');
    if (!raw) {
      return null;
    }
    try {
      const parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : null;
    } catch (_err) {
      return null;
    }
  }

  function clearCustomVars() {
    const root = document.documentElement;
    appliedCustomProps.forEach(function (prop) {
      root.style.removeProperty(prop);
    });
    appliedCustomProps = [];
  }

  function applyCustomVars(vars) {
    clearCustomVars();
    if (!vars || typeof vars !== 'object') {
      return;
    }
    const root = document.documentElement;
    Object.keys(vars).forEach(function (prop) {
      const val = String(vars[prop] || '').trim();
      if (SAFE_PROP_RE.test(prop) && SAFE_VALUE_RE.test(val)) {
        root.style.setProperty(prop, val);
        appliedCustomProps.push(prop);
      }
    });
  }

  /**
   * Flags whether the active Aurora sidebar background is light or dark so the CSS can
   * swap GLPI's (always white) logo for the dark one on light sidebars, e.g. a Company
   * Brand or entity sidebar color picked by an administrator. Fail-open: any parsing
   * problem simply leaves GLPI's default logo.
   */
  function syncSidebarTone() {
    const root = document.documentElement;
    try {
      const theme = root.getAttribute('data-glpi-theme') || '';
      const raw = theme.indexOf('aurora-') === 0
        ? window.getComputedStyle(root).getPropertyValue('--glpi-mainmenu-bg').trim()
        : '';
      const match = /^#([0-9a-fA-F]{6})$/.exec(raw);
      if (!match) {
        root.removeAttribute('data-aurora-sidebar-tone');
        return;
      }
      const channels = [0, 2, 4].map(function (offset) {
        const c = parseInt(match[1].substr(offset, 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
      });
      const luminance = 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
      root.setAttribute('data-aurora-sidebar-tone', luminance > 0.4 ? 'light' : 'dark');
    } catch (_err) {
      root.removeAttribute('data-aurora-sidebar-tone');
    }
  }

  function applyTheme(paletteId, palettes, options) {
    const opts = options || {};
    const root = document.documentElement;
    const match = palettes.find(function (p) { return p.id === paletteId; });

    if (opts.animate) {
      root.classList.add('aurora-theme-transitioning');
      if (transitionTimer !== null) {
        window.clearTimeout(transitionTimer);
      }
      transitionTimer = window.setTimeout(function () {
        transitionTimer = null;
        root.classList.remove('aurora-theme-transitioning');
      }, 300);
    }

    if (match) {
      const effectiveMatch = (match.id === CUSTOM_PALETTE_ID && match.base_palette)
        ? (palettes.find(function (p) { return p.id === match.base_palette; }) || match)
        : match;
      root.setAttribute('data-glpi-theme', effectiveMatch.id);
      const isDark = (effectiveMatch.id === COMPANY_PALETTE_ID && opts.companyMode)
        ? opts.companyMode !== 'light'
        : Boolean(effectiveMatch.dark);
      if (isDark) {
        root.setAttribute('data-glpi-theme-dark', '1');
      } else {
        root.removeAttribute('data-glpi-theme-dark');
      }
      if (effectiveMatch.id === COMPANY_PALETTE_ID && opts.companyMode === 'light') {
        root.setAttribute('data-aurora-company-mode', 'light');
      } else {
        root.removeAttribute('data-aurora-company-mode');
      }
      applyCustomVars(opts.cssVars || match.css_vars || null);
    } else {
      root.removeAttribute('data-glpi-theme');
      root.removeAttribute('data-glpi-theme-dark');
      root.removeAttribute('data-aurora-company-mode');
      clearCustomVars();
    }
    root.setAttribute('data-aurora-hydrated', '1');
    syncSidebarTone();
  }

  function applyAnimations(enabled) {
    const root = document.documentElement;
    if (enabled) {
      root.removeAttribute('data-aurora-animations');
    } else {
      root.setAttribute('data-aurora-animations', 'off');
    }
  }

  function persistPalette(paletteId, ajaxUrl) {
    try {
      if (paletteId) {
        window.localStorage.setItem(STORAGE_THEME_KEY, paletteId);
      } else {
        window.localStorage.removeItem(STORAGE_THEME_KEY);
      }
    } catch (_err) {
      // Ignore storage restrictions.
    }

    if (!ajaxUrl) {
      return;
    }

    const headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const csrf = readCsrfToken();
    if (csrf) {
      headers['X-Glpi-Csrf-Token'] = csrf;
    }

    window.fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: JSON.stringify({ palette: paletteId })
    }).catch(function () {
      // Fail open: keep local visual state if offline or session expired.
    });
  }

  function buildPaletteIcon() {
    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('width', '16');
    svg.setAttribute('height', '16');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');

    const path = document.createElementNS(svgNS, 'path');
    path.setAttribute('d', 'M12 21a9 9 0 0 1 0-18c4.97 0 9 3.58 9 8 0 2.21-1.79 4-4 4h-1.5a1.5 1.5 0 0 0-1.5 1.5c0 .39.15.74.4 1.01.25.27.4.62.4 1.01A2.48 2.48 0 0 1 12 21z');
    svg.appendChild(path);

    [['7.5', '10.5'], ['10.5', '7.5'], ['14.5', '7.5'], ['17', '11']].forEach(function (coords) {
      const c = document.createElementNS(svgNS, 'circle');
      c.setAttribute('cx', coords[0]);
      c.setAttribute('cy', coords[1]);
      c.setAttribute('r', '1');
      c.setAttribute('fill', 'currentColor');
      svg.appendChild(c);
    });

    return svg;
  }

  function buildChevronLeftIcon() {
    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('width', '14');
    svg.setAttribute('height', '14');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', 'aurora-switcher__chevron');

    const path = document.createElementNS(svgNS, 'path');
    path.setAttribute('d', 'M15 6l-6 6l6 6');
    svg.appendChild(path);

    return svg;
  }

  function findUserMenuDropdowns() {
    const found = [];
    [
      '[data-testid="user-menu-dropdown"]',
      '.user-menu > .nav-item.dropdown > .dropdown-menu',
      '.user-menu > .dropdown > .dropdown-menu'
    ].forEach(function (selector) {
      document.querySelectorAll(selector).forEach(function (menu) {
        if (found.indexOf(menu) === -1) {
          found.push(menu);
        }
      });
    });
    return found;
  }

  function hydrateTheme() {
    const palettes = loadPalettes();
    const ajaxUrl = readMeta('aurora-themes-ajax');
    const resolved = loadResolved();
    const companyMode = (resolved && resolved.company_mode === 'light') ? 'light' : 'dark';
    const companyVars = (resolved && resolved.company_vars) ? resolved.company_vars : null;
    const profileDefault = (resolved && resolved.profile_default)
      ? resolved.profile_default
      : { source: 'none', palette: '', dark: false, label: 'GLPI Default', css_vars: {} };

    // Selected user override: '' means "use profile / global / GLPI default".
    let selectedUserOverride = '';

    if (resolved) {
      if (resolved.source === 'user_custom') {
        selectedUserOverride = CUSTOM_PALETTE_ID;
        applyTheme(resolved.palette, palettes, {
          animate: false,
          companyMode: companyMode,
          cssVars: resolved.css_vars || null
        });
      } else if (resolved.source === 'user') {
        selectedUserOverride = resolved.palette || '';
        // Only apply via Aurora if the user selected an Aurora palette; preserve built-in GLPI themes untouched.
        if (palettes.some(function (p) { return p.id === resolved.palette; })) {
          applyTheme(resolved.palette, palettes, {
            animate: false,
            companyMode: companyMode,
            cssVars: resolved.css_vars || null
          });
        } else {
          document.documentElement.setAttribute('data-aurora-hydrated', '1');
        }
      } else if (resolved.palette && palettes.some(function (p) { return p.id === resolved.palette; })) {
        // Profile, entity, or global rule applies automatically when the user has no personal override.
        applyTheme(resolved.palette, palettes, {
          animate: false,
          companyMode: companyMode,
          cssVars: resolved.css_vars || null
        });
      } else {
        document.documentElement.setAttribute('data-aurora-hydrated', '1');
      }
    } else {
      // Standalone mode (e.g. preview.html without GLPI metadata).
      let initial = document.documentElement.getAttribute('data-glpi-theme') || '';
      if (!initial) {
        try {
          const stored = window.localStorage.getItem(STORAGE_THEME_KEY);
          if (stored && palettes.some(function (p) { return p.id === stored; })) {
            initial = stored;
          }
        } catch (_err) {
          // Ignore storage errors.
        }
      }
      if (initial && palettes.some(function (p) { return p.id === initial; })) {
        selectedUserOverride = initial;
        applyTheme(initial, palettes, { animate: false, companyMode: companyMode });
      } else {
        document.documentElement.setAttribute('data-aurora-hydrated', '1');
      }
    }

    let animationsEnabled = true;
    try {
      animationsEnabled = window.localStorage.getItem(STORAGE_ANIM_KEY) !== 'off';
    } catch (_err) {
      animationsEnabled = true;
    }
    applyAnimations(animationsEnabled);
    syncSidebarTone();

    return {
      palettes: palettes,
      ajaxUrl: ajaxUrl,
      companyMode: companyMode,
      companyVars: companyVars,
      profileDefault: profileDefault,
      selectedUserOverride: selectedUserOverride,
      animationsEnabled: animationsEnabled
    };
  }

  const initialState = hydrateTheme();

  function isModalOrEmbeddedContext() {
    try {
      if (window.self !== window.top || Boolean(window.frameElement)) {
        return true;
      }
    } catch (_err) {
      return true;
    }
    if (document.body && document.body.classList && document.body.classList.contains('in_modal')) {
      return true;
    }
    const loc = window.location || {};
    const search = typeof loc.search === 'string' ? loc.search : '';
    if (search) {
      if (typeof URLSearchParams === 'function') {
        try {
          const params = new URLSearchParams(search);
          if (
            (params.has('_in_modal') && params.get('_in_modal') !== '0') ||
            (params.has('popup') && params.get('popup') !== '0')
          ) {
            return true;
          }
        } catch (_err) {
          // Ignore malformed query strings.
        }
      } else if (/[?&](?:_in_modal|popup)(?:=(?!0(?:&|$))[^&]*|(?=&|$))/i.test(search)) {
        return true;
      }
    }
    const pathname = typeof loc.pathname === 'string' ? loc.pathname : '';
    if (/(^|\/)popup\.php$/i.test(pathname)) {
      return true;
    }
    return false;
  }

  function mountSwitcher() {
    if (document.querySelector('.aurora-switcher')) {
      return;
    }

    const palettes = initialState.palettes;
    const ajaxUrl = initialState.ajaxUrl;
    const companyMode = initialState.companyMode;
    const companyVars = initialState.companyVars;
    const profileDefault = initialState.profileDefault;
    let selectedUserOverride = initialState.selectedUserOverride;
    let animationsEnabled = initialState.animationsEnabled;

    // Expose a small API for preview.html / profile simulation without polluting globals.
    window.AuroraThemes = {
      applyResolved: function (nextResolved) {
        if (!nextResolved || typeof nextResolved !== 'object') {
          return;
        }
        const nextMode = nextResolved.company_mode === 'light' ? 'light' : 'dark';
        if (nextResolved.palette) {
          applyTheme(nextResolved.palette, palettes, {
            animate: animationsEnabled,
            companyMode: nextMode,
            cssVars: nextResolved.css_vars || null
          });
        } else {
          applyTheme('', palettes, { animate: animationsEnabled });
        }
      }
    };

    if (isModalOrEmbeddedContext()) {
      return;
    }

    // GLPI 12 renders two user menus (a d-lg-none one for small screens and the desktop
    // one): mount one switcher per menu so it is reachable at every viewport width.
    const userMenuDropdowns = findUserMenuDropdowns();
    const optionButtons = [];
    const animationToggles = [];
    const sortSyncs = [];
    const instances = [];

    function updateCheckedState() {
      optionButtons.forEach(function (entry) {
        entry.button.setAttribute('aria-checked', entry.id === selectedUserOverride ? 'true' : 'false');
      });
    }

    function selectPalette(id) {
      selectedUserOverride = id;
      if (id === '') {
        // Reset to active profile / global / GLPI default.
        applyTheme(profileDefault.palette || '', palettes, {
          animate: animationsEnabled,
          companyMode: companyMode,
          cssVars: profileDefault.css_vars || null
        });
      } else if (id === CUSTOM_PALETTE_ID) {
        const customEntry = palettes.find(function (p) { return p.id === CUSTOM_PALETTE_ID; });
        applyTheme(CUSTOM_PALETTE_ID, palettes, {
          animate: animationsEnabled,
          companyMode: companyMode,
          cssVars: (customEntry && customEntry.css_vars) ? customEntry.css_vars : null
        });
      } else {
        // Personal user choice always overrides profile rules cleanly.
        applyTheme(id, palettes, {
          animate: animationsEnabled,
          companyMode: companyMode,
          cssVars: id === COMPANY_PALETTE_ID ? companyVars : null
        });
      }
      persistPalette(id, ajaxUrl);
      updateCheckedState();
    }

    const resetLabel = profileDefault.source === 'profile'
      ? 'Profile default (' + profileDefault.label + ')'
      : (profileDefault.source === 'entity'
          ? 'Entity default (' + profileDefault.label + ')'
          : (profileDefault.source === 'global'
              ? 'Default (' + profileDefault.label + ')'
              : 'GLPI Default'));

    function buildInstance(userMenuDropdown, index) {
      const container = document.createElement('div');
      container.className = userMenuDropdown
        ? 'aurora-switcher aurora-switcher--user-menu'
        : 'aurora-switcher';

      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = userMenuDropdown
        ? 'dropdown-item aurora-switcher__trigger aurora-switcher__trigger--menu'
        : 'aurora-switcher__trigger';
      trigger.setAttribute('aria-haspopup', 'true');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.setAttribute('title', 'Aurora Themes');
      trigger.appendChild(buildPaletteIcon());

      const triggerLabel = document.createElement('span');
      triggerLabel.textContent = userMenuDropdown ? 'Aurora Themes' : 'Themes';
      trigger.appendChild(triggerLabel);
      if (userMenuDropdown) {
        trigger.appendChild(buildChevronLeftIcon());
      }

      const panel = document.createElement('div');
      panel.className = 'aurora-switcher__panel';
      panel.setAttribute('data-open', 'false');
      panel.addEventListener('click', function (ev) {
        ev.stopPropagation();
      });

      const header = document.createElement('div');
      header.className = 'aurora-switcher__header';
      const title = document.createElement('span');
      title.textContent = 'Aurora Themes';
      header.appendChild(title);
      panel.appendChild(header);

      const list = document.createElement('ul');
      list.className = 'aurora-switcher__list';
      list.setAttribute('role', 'menu');
      list.addEventListener('keydown', function (ev) {
        const items = list.querySelectorAll('.aurora-switcher__option');
        if (!items || items.length === 0) {
          return;
        }
        const currentIndex = Array.prototype.indexOf.call(items, document.activeElement);
        let nextIndex = -1;
        if (ev.key === 'ArrowDown') {
          nextIndex = currentIndex === -1 ? 0 : (currentIndex + 1) % items.length;
        } else if (ev.key === 'ArrowUp') {
          nextIndex = currentIndex <= 0 ? items.length - 1 : currentIndex - 1;
        } else if (ev.key === 'Home') {
          nextIndex = 0;
        } else if (ev.key === 'End') {
          nextIndex = items.length - 1;
        }
        if (nextIndex !== -1) {
          ev.preventDefault();
          items[nextIndex].focus();
        }
      });

      function addOption(id, label, swatches) {
        const li = document.createElement('li');
        li.setAttribute('role', 'none');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'aurora-switcher__option';
        btn.setAttribute('role', 'menuitemradio');
        btn.setAttribute('aria-checked', id === selectedUserOverride ? 'true' : 'false');

        const nameSpan = document.createElement('span');
        nameSpan.textContent = label;
        btn.appendChild(nameSpan);

        if (Array.isArray(swatches) && swatches.length > 0) {
          const swatchGroup = document.createElement('span');
          swatchGroup.className = 'aurora-switcher__swatches';
          swatches.forEach(function (hex) {
            const dot = document.createElement('span');
            dot.className = 'aurora-switcher__dot';
            dot.style.backgroundColor = hex;
            swatchGroup.appendChild(dot);
          });
          btn.appendChild(swatchGroup);
        }

        btn.addEventListener('click', function () {
          selectPalette(id);
        });

        optionButtons.push({ id: id, button: btn });
        li.appendChild(btn);
        list.appendChild(li);
      }

      palettes.forEach(function (p) {
        addOption(p.id, p.name, p.swatches);
      });
      addOption('', resetLabel, []);

      panel.appendChild(list);

      const footer = document.createElement('div');
      footer.className = 'aurora-switcher__footer';

      const toggleLabel = document.createElement('label');
      toggleLabel.className = 'aurora-switcher__toggle';

      const toggleCheckbox = document.createElement('input');
      toggleCheckbox.type = 'checkbox';
      toggleCheckbox.className = 'form-check-input m-0';
      toggleCheckbox.checked = animationsEnabled;
      toggleCheckbox.addEventListener('change', function () {
        animationsEnabled = toggleCheckbox.checked;
        applyAnimations(animationsEnabled);
        animationToggles.forEach(function (other) {
          other.checked = animationsEnabled;
        });
        try {
          window.localStorage.setItem(STORAGE_ANIM_KEY, animationsEnabled ? 'on' : 'off');
        } catch (_err) {
          // Ignore storage errors.
        }
      });
      animationToggles.push(toggleCheckbox);

      const toggleText = document.createElement('span');
      toggleText.textContent = 'Smooth animations';

      toggleLabel.appendChild(toggleCheckbox);
      toggleLabel.appendChild(toggleText);
      footer.appendChild(toggleLabel);

      // Aesthetic client-side list sorting selector (only shown when enabled in general & user settings).
      if (
        window.AuroraListSort
        && Array.isArray(window.AuroraListSort.VALID_MODES)
        && (typeof window.AuroraListSort.isEnabled !== 'function' || window.AuroraListSort.isEnabled())
      ) {
        const sortApi = window.AuroraListSort;
        const sortRow = document.createElement('div');
        sortRow.className = 'aurora-switcher__sort-row';

        const sortHeader = document.createElement('div');
        sortHeader.className = 'aurora-switcher__sort-header';

        const selectId = 'aurora-switcher-sort-select' + (index > 0 ? '-' + index : '');
        const sortTitle = document.createElement('label');
        sortTitle.setAttribute('for', selectId);
        sortTitle.textContent = 'Menu order (visual)';
        sortHeader.appendChild(sortTitle);

        const resetUsageBtn = document.createElement('button');
        resetUsageBtn.type = 'button';
        resetUsageBtn.className = 'aurora-switcher__reset-usage';
        resetUsageBtn.textContent = 'Reset history';
        resetUsageBtn.addEventListener('click', function () {
          sortApi.clearUsage();
        });
        sortHeader.appendChild(resetUsageBtn);

        const sortSelect = document.createElement('select');
        sortSelect.id = selectId;
        sortSelect.className = 'aurora-switcher__sort-select';

        sortApi.VALID_MODES.forEach(function (modeKey) {
          const opt = document.createElement('option');
          opt.value = modeKey;
          opt.textContent = (sortApi.MODE_LABELS && sortApi.MODE_LABELS[modeKey]) || modeKey;
          sortSelect.appendChild(opt);
        });

        function syncSortUi() {
          const activeMode = sortApi.getMode();
          sortSelect.value = activeMode;
          const showReset = activeMode === 'most_used' || activeMode === 'recently_used';
          resetUsageBtn.style.display = showReset ? 'inline' : 'none';
        }
        sortSyncs.push(syncSortUi);

        sortSelect.addEventListener('change', function () {
          sortApi.setMode(sortSelect.value);
          sortSyncs.forEach(function (sync) {
            sync();
          });
        });

        syncSortUi();
        sortRow.appendChild(sortHeader);
        sortRow.appendChild(sortSelect);
        footer.appendChild(sortRow);
      }

      panel.appendChild(footer);

      function setOpen(open) {
        panel.setAttribute('data-open', open ? 'true' : 'false');
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      }

      trigger.addEventListener('click', function (ev) {
        ev.stopPropagation();
        const currentlyOpen = panel.getAttribute('data-open') === 'true';
        setOpen(!currentlyOpen);
      });

      container.appendChild(trigger);
      container.appendChild(panel);

      instances.push({ container: container, panel: panel, trigger: trigger, setOpen: setOpen });
      return container;
    }

    function bindGlobalDismissListeners() {
      document.addEventListener('click', function (ev) {
        instances.forEach(function (instance) {
          if (!instance.container.contains(ev.target)) {
            instance.setOpen(false);
          }
        });
      });

      document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
          let closedAny = false;
          instances.forEach(function (instance) {
            if (instance.panel.getAttribute('data-open') === 'true') {
              closedAny = true;
              instance.setOpen(false);
              if (typeof instance.trigger.focus === 'function') {
                instance.trigger.focus();
              }
            }
          });
          if (closedAny) {
            ev.stopPropagation();
          }
        }
      });
    }

    if (userMenuDropdowns.length > 0) {
      userMenuDropdowns.forEach(function (userMenuDropdown, index) {
        const container = buildInstance(userMenuDropdown, index);
        const instance = instances[instances.length - 1];

        // Place natively inside GLPI's user dropdown menu right after the language switcher
        // (or right before "My settings" if the language row is absent).
        const langIcon = userMenuDropdown.querySelector('.ti-language');
        const langItem = langIcon ? langIcon.closest('.dropdown-item') : null;
        const prefLink = userMenuDropdown.querySelector('a[href*="preference.php"]');

        if (langItem && langItem.parentNode === userMenuDropdown) {
          userMenuDropdown.insertBefore(container, langItem.nextSibling);
        } else if (prefLink && prefLink.parentNode === userMenuDropdown) {
          userMenuDropdown.insertBefore(container, prefLink);
        } else {
          userMenuDropdown.appendChild(container);
        }

        const outerDropdown = userMenuDropdown.closest('.dropdown');
        if (outerDropdown) {
          outerDropdown.addEventListener('hide.bs.dropdown', function () {
            instance.setOpen(false);
          });
        }
      });
      bindGlobalDismissListeners();
      return;
    }

    const topbarSlot =
      document.querySelector('header.navbar .navbar-nav.flex-row:not(.user-menu)') ||
      document.querySelector('header.navbar .ms-auto') ||
      document.querySelector('.topbar .navbar-nav');

    if (!topbarSlot) {
      return;
    }

    const container = buildInstance(null, 0);
    topbarSlot.insertBefore(container, topbarSlot.firstChild);
    bindGlobalDismissListeners();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountSwitcher);
  } else {
    mountSwitcher();
  }
})();
