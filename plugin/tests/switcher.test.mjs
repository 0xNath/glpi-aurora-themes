import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const switcherSource = fs.readFileSync(
  path.join(__dirname, '..', 'public', 'aurora-switcher.js'),
  'utf8'
);

function createClassList(initial = []) {
  const set = new Set(initial.filter(Boolean));
  return {
    add(...names) {
      names.forEach((n) => set.add(n));
    },
    remove(...names) {
      names.forEach((n) => set.delete(n));
    },
    contains(name) {
      return set.has(name);
    },
    toArray() {
      return Array.from(set);
    }
  };
}

function createStyle() {
  const map = new Map();
  return {
    setProperty(k, v) {
      map.set(k, String(v));
    },
    removeProperty(k) {
      map.delete(k);
    },
    getPropertyValue(k) {
      return map.get(k) || '';
    }
  };
}

function createElement(tagName, initialClass = '') {
  const attrs = new Map();
  const children = [];
  const listeners = new Map();
  const classList = createClassList(initialClass ? initialClass.split(/\s+/) : []);

  const el = {
    tagName: tagName.toUpperCase(),
    parentNode: null,
    children,
    classList,
    style: createStyle(),
    textContent: '',
    type: '',
    checked: false,
    id: '',
    value: '',
    get className() {
      return classList.toArray().join(' ');
    },
    set className(val) {
      const existing = classList.toArray();
      existing.forEach((c) => classList.remove(c));
      String(val || '')
        .split(/\s+/)
        .filter(Boolean)
        .forEach((c) => classList.add(c));
    },
    get nextSibling() {
      if (!this.parentNode) return null;
      const idx = this.parentNode.children.indexOf(this);
      return idx >= 0 && idx + 1 < this.parentNode.children.length
        ? this.parentNode.children[idx + 1]
        : null;
    },
    get firstChild() {
      return children.length > 0 ? children[0] : null;
    },
    setAttribute(name, value) {
      const str = String(value);
      attrs.set(name, str);
      if (name === 'class') {
        this.className = str;
      } else if (name === 'id') {
        this.id = str;
      }
    },
    getAttribute(name) {
      if (name === 'class') return this.className;
      return attrs.has(name) ? attrs.get(name) : null;
    },
    removeAttribute(name) {
      attrs.delete(name);
    },
    appendChild(child) {
      child.parentNode = el;
      children.push(child);
      return child;
    },
    insertBefore(newNode, refNode) {
      newNode.parentNode = el;
      if (!refNode) {
        children.push(newNode);
        return newNode;
      }
      const idx = children.indexOf(refNode);
      if (idx === -1) {
        children.push(newNode);
      } else {
        children.splice(idx, 0, newNode);
      }
      return newNode;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    getListenerCount(type) {
      return (listeners.get(type) || []).length;
    },
    dispatchEvent(type, ev) {
      (listeners.get(type) || []).forEach((fn) => fn(ev));
    },
    contains(target) {
      if (target === el) return true;
      return children.some((c) => c === target || (typeof c.contains === 'function' && c.contains(target)));
    },
    querySelector() {
      return null;
    },
    closest() {
      return null;
    }
  };
  return el;
}

function findDescendants(root, predicate, out = []) {
  for (const child of root.children) {
    if (predicate(child)) out.push(child);
    findDescendants(child, predicate, out);
  }
  return out;
}

function runSwitcher({
  inIframe = false,
  hasFrameElement = false,
  bodyClasses = [],
  pathname = '/front/ticket.form.php',
  search = '',
  hasUserMenu = false,
  hasTopbarSlot = false,
  resolved = {
    source: 'user',
    palette: 'aurora-mocha',
    dark: true,
    company_mode: 'dark',
    css_vars: {},
    company_vars: {},
    profile_default: { source: 'none', palette: '', dark: false, label: 'GLPI Default', css_vars: {} }
  }
} = {}) {
  const docElement = createElement('html');
  const body = createElement('body', bodyClasses.join(' '));
  let userMenuDropdown = null;
  let topbarSlot = null;

  if (hasUserMenu) {
    const outerDropdown = createElement('div', 'dropdown');
    userMenuDropdown = createElement('div', 'dropdown-menu');
    userMenuDropdown.setAttribute('data-testid', 'user-menu-dropdown');
    userMenuDropdown.closest = (sel) => (sel === '.dropdown' ? outerDropdown : null);
    outerDropdown.appendChild(userMenuDropdown);
    body.appendChild(outerDropdown);
  }

  if (hasTopbarSlot) {
    const header = createElement('header', 'navbar');
    topbarSlot = createElement('div', 'navbar-nav flex-row');
    header.appendChild(topbarSlot);
    body.appendChild(header);
  }

  const metaValues = new Map([
    ['aurora-themes-resolved', JSON.stringify(resolved)],
    ['aurora-themes-ajax', '/plugins/aurorathemes/ajax/preference.php']
  ]);

  const docListeners = new Map();
  const document = {
    readyState: 'complete',
    documentElement: docElement,
    body,
    createElement: (tag) => createElement(tag),
    createElementNS: (_ns, tag) => createElement(tag),
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    },
    querySelector(selector) {
      const metaMatch = /^meta\[name="([^"]+)"\]$/.exec(selector);
      if (metaMatch) {
        return metaValues.has(metaMatch[1])
          ? { getAttribute: (n) => (n === 'content' ? metaValues.get(metaMatch[1]) : null) }
          : null;
      }
      if (selector === '.aurora-switcher') {
        return findDescendants(body, (el) => el.classList.contains('aurora-switcher'))[0] || null;
      }
      if (selector === 'header.navbar .navbar-nav.flex-row:not(.user-menu)') {
        return topbarSlot;
      }
      return null;
    },
    querySelectorAll(selector) {
      if (selector === '[data-testid="user-menu-dropdown"]' && userMenuDropdown) {
        return [userMenuDropdown];
      }
      return [];
    }
  };

  const storage = new Map();
  const windowObj = {
    frameElement: hasFrameElement ? {} : null,
    location: { pathname, search },
    localStorage: {
      getItem: (k) => (storage.has(k) ? storage.get(k) : null),
      setItem: (k, v) => storage.set(k, String(v)),
      removeItem: (k) => storage.delete(k)
    },
    getComputedStyle: () => ({ getPropertyValue: () => '#141420' }),
    setTimeout: (fn) => fn(),
    fetch: () => Promise.resolve({})
  };
  windowObj.self = windowObj;
  windowObj.top = inIframe ? {} : windowObj;

  const context = vm.createContext({
    window: windowObj,
    document,
    URLSearchParams
  });
  vm.runInContext(switcherSource, context, { filename: 'aurora-switcher.js' });

  const switchers = findDescendants(body, (el) => el.classList.contains('aurora-switcher'));
  return {
    window: windowObj,
    document,
    docElement,
    body,
    userMenuDropdown,
    topbarSlot,
    switchers,
    docListeners
  };
}

test('hides switcher in GLPI iframe modal (?_in_modal=1) while still hydrating theme', () => {
  const env = runSwitcher({
    inIframe: true,
    hasFrameElement: true,
    pathname: '/front/itilcategory.form.php',
    search: '?_in_modal=1',
    hasUserMenu: false,
    hasTopbarSlot: false
  });

  assert.equal(env.docElement.getAttribute('data-glpi-theme'), 'aurora-mocha');
  assert.equal(env.docElement.getAttribute('data-aurora-hydrated'), '1');
  assert.equal(env.switchers.length, 0);
  assert.equal((env.docListeners.get('click') || []).length, 0);
  assert.equal((env.docListeners.get('keydown') || []).length, 0);
});

test('hides switcher when body has in_modal class even if user menu or topbar exists', () => {
  const env = runSwitcher({
    inIframe: false,
    bodyClasses: ['in_modal'],
    pathname: '/front/itilcategory.form.php',
    search: '',
    hasUserMenu: true,
    hasTopbarSlot: true
  });

  assert.equal(env.docElement.getAttribute('data-glpi-theme'), 'aurora-mocha');
  assert.equal(env.switchers.length, 0);
  assert.equal((env.docListeners.get('click') || []).length, 0);
});

test('hides switcher in popup.php, ?popup=1, and frameless pages without user menu or topbar', () => {
  const popupPathEnv = runSwitcher({
    pathname: '/front/popup.php',
    search: '',
    hasUserMenu: true,
    hasTopbarSlot: false
  });
  assert.equal(popupPathEnv.switchers.length, 0);

  const popupQueryEnv = runSwitcher({
    pathname: '/front/help.php',
    search: '?popup=1',
    hasUserMenu: false,
    hasTopbarSlot: true
  });
  assert.equal(popupQueryEnv.switchers.length, 0);

  const framelessEnv = runSwitcher({
    pathname: '/front/notification.tags.php',
    search: '',
    hasUserMenu: false,
    hasTopbarSlot: false
  });
  assert.equal(framelessEnv.switchers.length, 0);
  assert.equal(framelessEnv.docElement.getAttribute('data-glpi-theme'), 'aurora-mocha');
});

test('mounts switcher inside user menu dropdown on normal GLPI page', () => {
  const env = runSwitcher({
    inIframe: false,
    pathname: '/front/ticket.form.php',
    search: '?id=42',
    hasUserMenu: true,
    hasTopbarSlot: true
  });

  assert.equal(env.switchers.length, 1);
  assert.equal(env.switchers[0].parentNode, env.userMenuDropdown);
  assert.equal(env.switchers[0].classList.contains('aurora-switcher--user-menu'), true);
  assert.equal(env.switchers[0].classList.contains('aurora-switcher--floating'), false);
  assert.equal((env.docListeners.get('click') || []).length, 1);
});

test('mounts switcher inside topbar slot in standalone preview without floating class', () => {
  const env = runSwitcher({
    inIframe: false,
    pathname: '/preview.html',
    search: '',
    hasUserMenu: false,
    hasTopbarSlot: true
  });

  assert.equal(env.switchers.length, 1);
  assert.equal(env.switchers[0].parentNode, env.topbarSlot);
  assert.equal(env.switchers[0].classList.contains('aurora-switcher--floating'), false);
  assert.equal((env.docListeners.get('click') || []).length, 1);
});

test('clears data-glpi-theme-dark when applying light aurora-company mode', () => {
  const env = runSwitcher({
    hasUserMenu: true,
    resolved: {
      source: 'user',
      palette: 'aurora-company',
      dark: false,
      company_mode: 'light',
      css_vars: {},
      company_vars: {},
      profile_default: { source: 'none', palette: '', dark: false, label: 'GLPI Default', css_vars: {} }
    }
  });

  // Switch via API simulating preview/profile change with FALLBACK_PALETTES metadata (dark: true)
  env.window.AuroraThemes.applyResolved({
    palette: 'aurora-company',
    company_mode: 'light',
    css_vars: {}
  });
  assert.equal(env.docElement.getAttribute('data-aurora-company-mode'), 'light');
  assert.equal(env.docElement.getAttribute('data-glpi-theme-dark'), null);
});

test('stops click propagation inside switcher panel and puts role=menu only on the option list', () => {
  const env = runSwitcher({
    hasUserMenu: true
  });

  const panel = findDescendants(env.body, (el) => el.classList.contains('aurora-switcher__panel'))[0];
  const list = findDescendants(env.body, (el) => el.classList.contains('aurora-switcher__list'))[0];
  assert.ok(panel, 'panel must exist');
  assert.ok(list, 'list must exist');
  assert.equal(panel.getAttribute('role'), null);
  assert.equal(list.getAttribute('role'), 'menu');
  assert.equal(list.children[0].getAttribute('role'), 'none');

  let propagated = true;
  panel.dispatchEvent('click', {
    stopPropagation() {
      propagated = false;
    }
  });
  assert.equal(propagated, false);
});
