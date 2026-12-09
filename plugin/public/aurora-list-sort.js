/*
 * Aurora Themes for GLPI 11 & 12 — Purely Aesthetic Client-Side List Sorting
 *
 * Non-destructive visual ordering for GLPI navigation menus, card grids, and non-form
 * list tables. Uses CSS `order` for flex/grid containers (zero DOM mutations) and
 * reversible `appendChild` with saved original indices for flat, non-form tables.
 *
 * Usage frequency & recency are stored strictly locally in the browser's localStorage
 * (capped at 250 keys) and never sent to any server.
 *
 * CSP-safe vanilla JavaScript: zero dependencies, no eval, no innerHTML.
 */
(function (rootScope) {
  'use strict';

  const STORAGE_SORT_KEY = 'aurora_themes_list_sort';
  const STORAGE_USAGE_KEY = 'aurora_themes_usage_v1';
  const MAX_USAGE_ENTRIES = 250;
  const MAX_TABLE_ROWS = 500;

  const VALID_MODES = ['default', 'alpha_asc', 'alpha_desc', 'most_used', 'recently_used'];

  const MODE_LABELS = {
    default: 'GLPI Default',
    alpha_asc: 'Alphabetical (A -> Z)',
    alpha_desc: 'Reverse (Z -> A)',
    most_used: 'Most used first',
    recently_used: 'Recently used first'
  };

  const collator = typeof Intl !== 'undefined' && typeof Intl.Collator === 'function'
    ? new Intl.Collator(undefined, { sensitivity: 'base', numeric: true })
    : { compare: function (a, b) { return String(a).localeCompare(String(b)); } };

  /**
   * Normalize a link href or label into a stable, compact usage tracking key.
   */
  function normalizeUsageKey(href, fallbackLabel) {
    if (typeof href === 'string' && href.trim() !== '') {
      const trimmed = href.trim();
      if (trimmed.charAt(0) === '#') {
        return 'hash:' + trimmed.toLowerCase();
      }
      try {
        const u = new URL(trimmed, 'https://glpi.local');
        // Strip volatile pagination/sort/CSRF params so usage aggregates per item/section.
        const keep = [];
        u.searchParams.forEach(function (val, key) {
          const lk = key.toLowerCase();
          if (lk === 'id' || lk === 'itemtype' || lk === 'forcetab' || lk === 'menu') {
            keep.push(lk + '=' + val);
          }
        });
        keep.sort();
        const path = u.pathname.replace(/\/+$/, '') || '/';
        return 'url:' + path + (keep.length > 0 ? '?' + keep.join('&') : '');
      } catch (_err) {
        // Fall through to label key.
      }
    }
    const clean = String(fallbackLabel || '').replace(/\s+/g, ' ').trim().toLowerCase();
    return clean ? 'label:' + clean.slice(0, 80) : '';
  }

  /**
   * Pure deterministic ordering function (tested directly under Node).
   *
   * @param {Array<{key: string, label: string, origIndex: number}>} items
   * @param {string} mode
   * @param {Record<string, {count: number, lastUsed: number}>} usageMap
   * @returns {Array<{key: string, label: string, origIndex: number}>}
   */
  function computeOrder(items, mode, usageMap) {
    const list = items.slice();
    const safeMode = VALID_MODES.indexOf(mode) !== -1 ? mode : 'default';
    const usage = usageMap && typeof usageMap === 'object' ? usageMap : {};

    if (safeMode === 'default') {
      list.sort(function (a, b) {
        return a.origIndex - b.origIndex;
      });
      return list;
    }

    if (safeMode === 'alpha_asc') {
      list.sort(function (a, b) {
        const cmp = collator.compare(a.label, b.label);
        return cmp !== 0 ? cmp : (a.origIndex - b.origIndex);
      });
      return list;
    }

    if (safeMode === 'alpha_desc') {
      list.sort(function (a, b) {
        const cmp = collator.compare(b.label, a.label);
        return cmp !== 0 ? cmp : (a.origIndex - b.origIndex);
      });
      return list;
    }

    if (safeMode === 'most_used') {
      list.sort(function (a, b) {
        const ua = usage[a.key] || { count: 0, lastUsed: 0 };
        const ub = usage[b.key] || { count: 0, lastUsed: 0 };
        if (ub.count !== ua.count) {
          return ub.count - ua.count;
        }
        if (ub.lastUsed !== ua.lastUsed) {
          return ub.lastUsed - ua.lastUsed;
        }
        const cmp = collator.compare(a.label, b.label);
        return cmp !== 0 ? cmp : (a.origIndex - b.origIndex);
      });
      return list;
    }

    // recently_used
    list.sort(function (a, b) {
      const ua = usage[a.key] || { count: 0, lastUsed: 0 };
      const ub = usage[b.key] || { count: 0, lastUsed: 0 };
      if (ub.lastUsed !== ua.lastUsed) {
        return ub.lastUsed - ua.lastUsed;
      }
      if (ub.count !== ua.count) {
        return ub.count - ua.count;
      }
      const cmp = collator.compare(a.label, b.label);
      return cmp !== 0 ? cmp : (a.origIndex - b.origIndex);
    });
    return list;
  }

  /**
   * Prune usage map to MAX_USAGE_ENTRIES keeping highest-count / most-recent keys.
   */
  function pruneUsageMap(usageMap) {
    const keys = Object.keys(usageMap);
    if (keys.length <= MAX_USAGE_ENTRIES) {
      return usageMap;
    }
    keys.sort(function (a, b) {
      const ua = usageMap[a] || { count: 0, lastUsed: 0 };
      const ub = usageMap[b] || { count: 0, lastUsed: 0 };
      if (ub.count !== ua.count) {
        return ub.count - ua.count;
      }
      return ub.lastUsed - ua.lastUsed;
    });
    const pruned = {};
    keys.slice(0, MAX_USAGE_ENTRIES).forEach(function (k) {
      pruned[k] = usageMap[k];
    });
    return pruned;
  }

  /**
   * Record one interaction for a key inside an in-memory usage map (pure helper).
   */
  function recordUsageEntry(usageMap, key, nowMs) {
    if (!key) {
      return usageMap;
    }
    const next = Object.assign({}, usageMap);
    const prev = next[key] || { count: 0, lastUsed: 0 };
    next[key] = {
      count: (Number(prev.count) || 0) + 1,
      lastUsed: Number(nowMs) || Date.now()
    };
    return pruneUsageMap(next);
  }

  /**
   * Distribute sorted items across multi-column GLPI dropdown menus while preserving
   * each column's original capacity (e.g. [6, 6, 1] for GLPI's 6-items-per-column layout).
   * Restores exact original column placement when mode === 'default'.
   *
   * @param {Array<{key: string, label: string, origIndex: number, origCol?: number}>} items
   * @param {number[]} capacities
   * @param {string} mode
   * @param {Record<string, {count: number, lastUsed: number}>} usageMap
   * @returns {Array<Array<object>>}
   */
  function distributeIntoColumns(items, capacities, mode, usageMap) {
    const safeMode = VALID_MODES.indexOf(mode) !== -1 ? mode : 'default';
    const colCount = Array.isArray(capacities) && capacities.length > 0 ? capacities.length : 1;
    const columns = [];
    for (let i = 0; i < colCount; i++) {
      columns.push([]);
    }

    if (safeMode === 'default') {
      const sorted = computeOrder(items, 'default', usageMap);
      const hasOrigCol = sorted.every(function (item) {
        return typeof item.origCol === 'number' && item.origCol >= 0 && item.origCol < colCount;
      });
      if (hasOrigCol) {
        sorted.forEach(function (item) {
          columns[item.origCol].push(item);
        });
        return columns;
      }
      let offset = 0;
      for (let c = 0; c < colCount; c++) {
        const cap = c === colCount - 1
          ? (sorted.length - offset)
          : Math.max(0, Number(capacities[c]) || 0);
        columns[c] = sorted.slice(offset, offset + cap);
        offset += cap;
      }
      return columns;
    }

    const ordered = computeOrder(items, safeMode, usageMap);
    let offset = 0;
    for (let c = 0; c < colCount; c++) {
      const cap = c === colCount - 1
        ? (ordered.length - offset)
        : Math.max(0, Number(capacities[c]) || 0);
      columns[c] = ordered.slice(offset, offset + cap);
      offset += cap;
    }
    return columns;
  }

  // Export pure helpers for Node unit tests without requiring a DOM.
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
      VALID_MODES: VALID_MODES,
      MODE_LABELS: MODE_LABELS,
      normalizeUsageKey: normalizeUsageKey,
      computeOrder: computeOrder,
      distributeIntoColumns: distributeIntoColumns,
      pruneUsageMap: pruneUsageMap,
      recordUsageEntry: recordUsageEntry
    };
  }

  // Browser runtime below.
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return;
  }

  let currentMode = 'default';
  let serverConfig = {
    hasServerMeta: false,
    enabled: true,
    mode: 'default',
    defaultMode: 'default',
    ajaxUrl: '',
    scopes: { menus: true, cards: true, tables: true }
  };
  let isApplying = false;
  let scheduledTimer = null;

  function readCsrfToken() {
    const el = document.querySelector('meta[property="glpi:csrf_token"]');
    return el ? (el.getAttribute('content') || '') : '';
  }

  function loadServerConfig() {
    const meta = document.querySelector('meta[name="aurora-themes-list-sort"]');
    if (!meta) {
      // Standalone mode (e.g. preview.html without GLPI metadata): allow interactive demo.
      return;
    }
    serverConfig.hasServerMeta = true;
    serverConfig.enabled = false;
    serverConfig.mode = 'default';
    serverConfig.scopes = { menus: false, cards: false, tables: false };
    try {
      const parsed = JSON.parse(meta.getAttribute('content') || '');
      if (parsed && typeof parsed === 'object') {
        serverConfig.enabled = parsed.enabled === true;
        if (VALID_MODES.indexOf(parsed.defaultMode) !== -1) {
          serverConfig.defaultMode = parsed.defaultMode;
        }
        if (VALID_MODES.indexOf(parsed.mode) !== -1) {
          serverConfig.mode = parsed.mode;
        }
        if (typeof parsed.ajaxUrl === 'string' && parsed.ajaxUrl.trim() !== '') {
          serverConfig.ajaxUrl = parsed.ajaxUrl.trim();
        }
        if (parsed.scopes && typeof parsed.scopes === 'object') {
          serverConfig.scopes = {
            menus: serverConfig.enabled && parsed.scopes.menus === true,
            cards: serverConfig.enabled && parsed.scopes.cards === true,
            tables: serverConfig.enabled && parsed.scopes.tables === true
          };
        }
      }
    } catch (_err) {
      // Fail closed (disabled) on malformed GLPI metadata.
      serverConfig.enabled = false;
    }
  }

  function persistModeToServer(mode) {
    if (!serverConfig.hasServerMeta || !serverConfig.enabled || !serverConfig.ajaxUrl) {
      return;
    }
    const headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const csrf = readCsrfToken();
    if (csrf) {
      headers['X-Glpi-Csrf-Token'] = csrf;
    }
    window.fetch(serverConfig.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: JSON.stringify({ list_sort_mode: mode })
    }).catch(function () {
      // Fail open if offline or session expired.
    });
  }

  function loadUsageMap() {
    try {
      const raw = window.localStorage.getItem(STORAGE_USAGE_KEY);
      if (!raw) {
        return {};
      }
      const parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (_err) {
      return {};
    }
  }

  function saveUsageMap(map) {
    try {
      window.localStorage.setItem(STORAGE_USAGE_KEY, JSON.stringify(pruneUsageMap(map)));
    } catch (_err) {
      // Ignore storage quota/privacy errors.
    }
  }

  function loadSavedMode() {
    if (serverConfig.hasServerMeta) {
      return serverConfig.enabled ? serverConfig.mode : 'default';
    }
    try {
      const stored = window.localStorage.getItem(STORAGE_SORT_KEY);
      if (stored && VALID_MODES.indexOf(stored) !== -1) {
        return stored;
      }
    } catch (_err) {
      // Ignore storage errors.
    }
    return serverConfig.defaultMode;
  }

  function extractItemLabel(el) {
    // Prefer explicit GLPI menu label elements first so top-level nav items read
    // their own `.menu-label` instead of the first nested dropdown link.
    const titleEl = el.querySelector(
      ':scope > .nav-link .menu-label, :scope > .menu-label, .menu-label, .text-wrap, .nav-link-title, .card-title, a, h3, h4, h5'
    );
    const text = (titleEl ? titleEl.textContent : el.textContent) || '';
    return text.replace(/\s+/g, ' ').trim();
  }

  function extractItemHref(el) {
    if (el.tagName === 'A') {
      return el.getAttribute('href') || '';
    }
    if (el.classList && el.classList.contains('nav-item')) {
      const directLink = el.querySelector(':scope > a[href]');
      return directLink ? (directLink.getAttribute('href') || '') : '';
    }
    const link = el.querySelector('a[href]');
    return link ? (link.getAttribute('href') || '') : '';
  }

  /**
   * Pure CSS `order` sorting for flex/grid containers (zero DOM node movement).
   */
  function sortFlexContainer(container, childElements, mode, usageMap) {
    if (!childElements || childElements.length < 2) {
      return;
    }

    const items = [];
    childElements.forEach(function (el, idx) {
      if (el.hasAttribute('data-aurora-sort-ignore')) {
        return;
      }
      if (!el.hasAttribute('data-aurora-orig-idx')) {
        el.setAttribute('data-aurora-orig-idx', String(idx));
      }
      const origIndex = parseInt(el.getAttribute('data-aurora-orig-idx') || String(idx), 10);
      const label = extractItemLabel(el);
      const href = extractItemHref(el);
      items.push({
        el: el,
        key: normalizeUsageKey(href, label),
        label: label,
        origIndex: origIndex
      });
    });

    if (items.length < 2) {
      return;
    }

    if (mode === 'default') {
      items.forEach(function (item) {
        item.el.style.removeProperty('order');
      });
      if (container.getAttribute('data-aurora-flex-applied') === '1') {
        container.style.removeProperty('display');
        container.style.removeProperty('flex-direction');
        container.removeAttribute('data-aurora-flex-applied');
      }
      return;
    }

    // Never reveal hidden containers (e.g. closed Bootstrap dropdowns) by overriding display:none.
    const computed = window.getComputedStyle(container).display;
    if (computed === 'none') {
      return;
    }

    // Ensure container is flex or grid so CSS `order` takes effect cleanly.
    if (computed !== 'flex' && computed !== 'inline-flex' && computed !== 'grid' && computed !== 'inline-grid') {
      container.style.display = 'flex';
      container.style.flexDirection = 'column';
      container.setAttribute('data-aurora-flex-applied', '1');
    }

    const ordered = computeOrder(items, mode, usageMap);
    ordered.forEach(function (item, rank) {
      // Start at 1 so brand headers / pinned elements with default order:0 stay at the top.
      item.el.style.order = String(rank + 1);
    });
  }

  /**
   * Reversible sorting across one or more `.dropdown-menu-column` containers (GLPI 11/12
   * renders submenu links in 6-item columns inside `.dropdown-menu-columns`).
   * Preserves original column capacities and restores exact placement on `default`.
   */
  function sortDropdownColumns(columnsContainer, mode, usageMap) {
    const colEls = Array.prototype.slice.call(columnsContainer.children).filter(function (c) {
      return c.matches('.dropdown-menu-column');
    });
    if (colEls.length === 0) {
      return;
    }

    if (!columnsContainer.hasAttribute('data-aurora-col-caps')) {
      const initialCaps = colEls.map(function (col) {
        return Array.prototype.slice.call(col.children).filter(function (el) {
          return el.matches('a.dropdown-item') && !el.hasAttribute('data-aurora-sort-ignore');
        }).length;
      });
      columnsContainer.setAttribute('data-aurora-col-caps', initialCaps.join(','));
    }

    const capacities = (columnsContainer.getAttribute('data-aurora-col-caps') || '')
      .split(',')
      .map(function (n) { return parseInt(n, 10) || 0; });

    const items = [];
    let seq = 0;
    colEls.forEach(function (col, colIdx) {
      Array.prototype.slice.call(col.children).forEach(function (el) {
        if (!el.matches('a.dropdown-item') || el.hasAttribute('data-aurora-sort-ignore')) {
          return;
        }
        if (!el.hasAttribute('data-aurora-orig-idx')) {
          el.setAttribute('data-aurora-orig-idx', String(seq));
        }
        if (!el.hasAttribute('data-aurora-orig-col')) {
          el.setAttribute('data-aurora-orig-col', String(colIdx));
        }
        seq += 1;
        const label = extractItemLabel(el);
        const href = extractItemHref(el);
        items.push({
          el: el,
          key: normalizeUsageKey(href, label),
          label: label,
          origIndex: parseInt(el.getAttribute('data-aurora-orig-idx') || '0', 10),
          origCol: parseInt(el.getAttribute('data-aurora-orig-col') || String(colIdx), 10)
        });
      });
    });

    if (items.length < 2) {
      return;
    }

    const targetCols = distributeIntoColumns(items, capacities, mode, usageMap);
    let changed = false;
    for (let c = 0; c < colEls.length; c++) {
      const currentLinks = Array.prototype.slice.call(colEls[c].children).filter(function (el) {
        return el.matches('a.dropdown-item') && !el.hasAttribute('data-aurora-sort-ignore');
      });
      const desired = targetCols[c] || [];
      if (currentLinks.length !== desired.length) {
        changed = true;
        break;
      }
      for (let i = 0; i < desired.length; i++) {
        if (currentLinks[i] !== desired[i].el) {
          changed = true;
          break;
        }
      }
      if (changed) {
        break;
      }
    }
    if (!changed) {
      return;
    }

    for (let c = 0; c < colEls.length; c++) {
      const desired = targetCols[c] || [];
      desired.forEach(function (item) {
        colEls[c].appendChild(item.el);
      });
    }
  }

  /**
   * Reversible sorting for flat `.dropdown-menu` containers that hold direct `a.dropdown-item`
   * links without `.dropdown-menu-columns` (safe even while the dropdown is closed / display:none).
   */
  function sortFlatDropdownMenu(menu, mode, usageMap) {
    const links = Array.prototype.slice.call(menu.children).filter(function (el) {
      return el.matches('a.dropdown-item') && !el.hasAttribute('data-aurora-sort-ignore');
    });
    if (links.length < 2) {
      return;
    }

    const items = links.map(function (el, idx) {
      if (!el.hasAttribute('data-aurora-orig-idx')) {
        el.setAttribute('data-aurora-orig-idx', String(idx));
      }
      const label = extractItemLabel(el);
      const href = extractItemHref(el);
      return {
        el: el,
        key: normalizeUsageKey(href, label),
        label: label,
        origIndex: parseInt(el.getAttribute('data-aurora-orig-idx') || String(idx), 10)
      };
    });

    const ordered = computeOrder(items, mode, usageMap);
    let changed = false;
    for (let i = 0; i < ordered.length; i++) {
      if (links[i] !== ordered[i].el) {
        changed = true;
        break;
      }
    }
    if (!changed) {
      return;
    }
    ordered.forEach(function (item) {
      menu.appendChild(item.el);
    });
  }

  /**
   * Strict guard ensuring we NEVER sort GLPI form layout tables, merged tables,
   * modal tables, or Aurora's own admin config tables.
   */
  function isSafeListTable(table) {
    if (!(table instanceof HTMLTableElement)) {
      return false;
    }
    if (
      table.hasAttribute('data-aurora-sort-ignore')
      || table.closest('#aurora-config-root, #aurora-entity-tab, #aurora-profile-tab, #aurora-preference-tab, .modal, .aurora-switcher')
    ) {
      return false;
    }

    const tbody = table.tBodies && table.tBodies.length === 1 ? table.tBodies[0] : null;
    if (!tbody || tbody.rows.length < 2 || tbody.rows.length > MAX_TABLE_ROWS) {
      return false;
    }

    // Skip tables with editable form inputs (other than GLPI mass-action checkboxes).
    const formInputs = tbody.querySelectorAll('input:not([type="checkbox"]):not([type="hidden"]), select, textarea');
    if (formInputs.length > 0) {
      return false;
    }

    // Skip grouped/merged rows that rely on rowspan or colspan layout.
    for (let i = 0; i < tbody.rows.length; i++) {
      const cells = tbody.rows[i].cells;
      for (let j = 0; j < cells.length; j++) {
        if (cells[j].rowSpan > 1 || cells[j].colSpan > 1) {
          return false;
        }
      }
    }

    return true;
  }

  function extractRowLabel(row) {
    // Prefer the primary linked text (e.g. ticket title / item name) when present, skipping bare #IDs.
    const links = row.querySelectorAll('a');
    for (let i = 0; i < links.length; i++) {
      const txt = (links[i].textContent || '').replace(/\s+/g, ' ').trim();
      if (txt && !/^#?\d+$/.test(txt)) {
        return txt;
      }
    }
    // Otherwise pick the first non-checkbox cell with meaningful text (preferring title column over numeric ID).
    let fallback = '';
    for (let i = 0; i < row.cells.length; i++) {
      const txt = (row.cells[i].textContent || '').replace(/\s+/g, ' ').trim();
      if (!txt) {
        continue;
      }
      if (!fallback) {
        fallback = txt;
      }
      if (!/^#?\d+$/.test(txt)) {
        return txt;
      }
    }
    return fallback;
  }

  function sortSafeTable(table, mode, usageMap) {
    if (!isSafeListTable(table)) {
      return;
    }
    const tbody = table.tBodies[0];
    const rows = Array.prototype.slice.call(tbody.rows);
    const items = rows.map(function (row, idx) {
      if (!row.hasAttribute('data-aurora-orig-idx')) {
        row.setAttribute('data-aurora-orig-idx', String(idx));
      }
      const origIndex = parseInt(row.getAttribute('data-aurora-orig-idx') || String(idx), 10);
      const label = extractRowLabel(row);
      const href = extractItemHref(row);
      return {
        el: row,
        key: normalizeUsageKey(href, label),
        label: label,
        origIndex: origIndex
      };
    });

    const ordered = computeOrder(items, mode, usageMap);
    // Avoid touching DOM if already in target order.
    let changed = false;
    for (let i = 0; i < ordered.length; i++) {
      if (tbody.rows[i] !== ordered[i].el) {
        changed = true;
        break;
      }
    }
    if (!changed) {
      return;
    }
    ordered.forEach(function (item) {
      tbody.appendChild(item.el);
    });
  }

  function applyAll() {
    if (isApplying || !serverConfig.enabled) {
      return;
    }
    isApplying = true;
    try {
      const usageMap = loadUsageMap();

      // 1. Navigation menus & submenus (horizontal topbar + vertical sidebar)
      if (serverConfig.scopes.menus) {
        // 1a. GLPI 11/12 main navigation (ul.navbar-nav[id^="menu_"]) & sidebar nav lists
        document.querySelectorAll('ul.navbar-nav[id^="menu_"], aside.navbar .navbar-nav, .navbar-vertical .navbar-nav').forEach(function (nav) {
          if (nav.closest('.aurora-switcher')) {
            return;
          }
          const children = Array.prototype.slice.call(nav.children).filter(function (c) {
            return c.matches('.nav-item, a.nav-link') && !c.classList.contains('aurora-switcher');
          });
          sortFlexContainer(nav, children, currentMode, usageMap);
        });

        // 1b. GLPI 11/12 multi-column dropdown submenus (horizontal & vertical layouts)
        document.querySelectorAll('ul.navbar-nav[id^="menu_"] .dropdown-menu-columns, aside.navbar .dropdown-menu-columns, .navbar-vertical .dropdown-menu-columns').forEach(function (colsContainer) {
          if (colsContainer.closest('.aurora-switcher')) {
            return;
          }
          sortDropdownColumns(colsContainer, currentMode, usageMap);
        });

        // 1c. Flat dropdown submenus without .dropdown-menu-columns
        document.querySelectorAll('ul.navbar-nav[id^="menu_"] .dropdown-menu, .navbar-vertical .dropdown-menu').forEach(function (menu) {
          if (menu.closest('.aurora-switcher') || menu.querySelector('.dropdown-menu-columns')) {
            return;
          }
          sortFlatDropdownMenu(menu, currentMode, usageMap);
        });

        // 1d. Standalone aside.navbar containing direct a.nav-link children (e.g. preview.html)
        document.querySelectorAll('aside.navbar').forEach(function (aside) {
          if (aside.querySelector('.navbar-nav')) {
            return;
          }
          const links = Array.prototype.slice.call(aside.children).filter(function (c) {
            return c.matches('a.nav-link');
          });
          sortFlexContainer(aside, links, currentMode, usageMap);
        });
      }

      // 2. Helpdesk / service catalog & non-GridStack card grids (pure CSS `order`)
      if (serverConfig.scopes.cards) {
        document.querySelectorAll('.service-catalog .row, .aurora-sortable-cards, .dashboard > .grid').forEach(function (grid) {
          if (grid.closest('.grid-stack') || grid.classList.contains('grid-stack')) {
            return;
          }
          const cards = Array.prototype.slice.call(grid.children).filter(function (c) {
            return c.matches('.card, [class*="col-"]') && !c.hasAttribute('data-aurora-sort-ignore');
          });
          sortFlexContainer(grid, cards, currentMode, usageMap);
        });
      }

      // 3. Flat, non-form list tables (reversible DOM row reordering)
      if (serverConfig.scopes.tables) {
        document.querySelectorAll('table.search-results, table.table').forEach(function (table) {
          sortSafeTable(table, currentMode, usageMap);
        });
      }
    } finally {
      isApplying = false;
    }
  }

  function scheduleApply() {
    if (scheduledTimer !== null) {
      window.clearTimeout(scheduledTimer);
    }
    scheduledTimer = window.setTimeout(function () {
      scheduledTimer = null;
      applyAll();
    }, 60);
  }

  function setMode(mode) {
    if (!serverConfig.enabled || VALID_MODES.indexOf(mode) === -1) {
      return;
    }
    currentMode = mode;
    if (!serverConfig.hasServerMeta) {
      try {
        window.localStorage.setItem(STORAGE_SORT_KEY, mode);
      } catch (_err) {
        // Ignore storage errors.
      }
    } else {
      persistModeToServer(mode);
    }
    applyAll();
  }

  function clearUsage() {
    try {
      window.localStorage.removeItem(STORAGE_USAGE_KEY);
    } catch (_err) {
      // Ignore storage errors.
    }
    if (serverConfig.enabled) {
      applyAll();
    }
  }

  function init() {
    loadServerConfig();
    currentMode = loadSavedMode();

    // When disabled in general or user settings, stay completely inert (zero DOM/listener overhead).
    if (!serverConfig.enabled) {
      return;
    }

    // Track local clicks on GLPI navigation items, catalog cards, and list links.
    document.addEventListener('click', function (ev) {
      const target = ev.target;
      if (!(target instanceof Element) || target.closest('.aurora-switcher')) {
        return;
      }
      const interactive = target.closest(
        'ul[id^="menu_"] a.dropdown-item, ul[id^="menu_"] a.nav-link, aside.navbar a.nav-link, .navbar-vertical a.dropdown-item, .service-catalog a, table.search-results tbody a, table.table tbody a, .aurora-interactive-card'
      );
      if (!interactive) {
        return;
      }
      const href = extractItemHref(interactive);
      const label = extractItemLabel(interactive);
      const key = normalizeUsageKey(href, label);
      if (!key) {
        return;
      }
      const now = Date.now();
      let updated = recordUsageEntry(loadUsageMap(), key, now);

      // When clicking a submenu item, also record usage on its parent top-level menu
      // so top-level GLPI menus rank accurately in most_used / recently_used modes.
      const parentNavItem = interactive.matches('a.dropdown-item')
        ? interactive.closest('ul[id^="menu_"] > li.nav-item, .navbar-nav > li.nav-item')
        : null;
      if (parentNavItem) {
        const parentKey = normalizeUsageKey(extractItemHref(parentNavItem), extractItemLabel(parentNavItem));
        if (parentKey && parentKey !== key) {
          updated = recordUsageEntry(updated, parentKey, now);
        }
      }

      saveUsageMap(updated);

      if (currentMode === 'most_used' || currentMode === 'recently_used') {
        scheduleApply();
      }
    }, true);

    applyAll();

    // Re-apply cleanly when GLPI injects dynamic menus, AJAX tabs, or search results.
    if (typeof MutationObserver !== 'undefined' && document.body) {
      const observer = new MutationObserver(function (mutations) {
        if (isApplying || currentMode === 'default') {
          return;
        }
        const relevant = mutations.some(function (m) {
          return m.type === 'childList' && m.addedNodes.length > 0;
        });
        if (relevant) {
          scheduleApply();
        }
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  rootScope.AuroraListSort = {
    VALID_MODES: VALID_MODES,
    MODE_LABELS: MODE_LABELS,
    isEnabled: function () { return serverConfig.enabled; },
    getMode: function () { return currentMode; },
    setMode: setMode,
    clearUsage: clearUsage,
    applyAll: applyAll,
    computeOrder: computeOrder,
    distributeIntoColumns: distributeIntoColumns,
    normalizeUsageKey: normalizeUsageKey
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})(typeof window !== 'undefined' ? window : globalThis);
