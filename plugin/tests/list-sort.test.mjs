import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const sort = require('../public/aurora-list-sort.js');

const sampleItems = [
  { key: 'url:/front/ticket.php', label: 'Tickets', origIndex: 0 },
  { key: 'url:/front/computer.php', label: 'Assets 10', origIndex: 1 },
  { key: 'url:/front/asset2.php', label: 'Assets 2', origIndex: 2 },
  { key: 'url:/front/knowbaseitem.php', label: 'Équipements', origIndex: 3 },
  { key: 'url:/front/setup.php', label: 'Setup', origIndex: 4 }
];

test('alpha_asc uses natural numeric and accent-aware collation', () => {
  const res = sort.computeOrder(sampleItems, 'alpha_asc', {});
  assert.deepEqual(
    res.map((x) => x.label),
    ['Assets 2', 'Assets 10', 'Équipements', 'Setup', 'Tickets']
  );
});

test('alpha_desc reverses natural alphabetical order', () => {
  const res = sort.computeOrder(sampleItems, 'alpha_desc', {});
  assert.deepEqual(
    res.map((x) => x.label),
    ['Tickets', 'Setup', 'Équipements', 'Assets 10', 'Assets 2']
  );
});

test('most_used sorts by descending click count, then recency, then alpha', () => {
  const usage = {
    'url:/front/setup.php': { count: 9, lastUsed: 1000 },
    'url:/front/ticket.php': { count: 4, lastUsed: 3000 },
    'url:/front/computer.php': { count: 4, lastUsed: 2000 }
  };
  const res = sort.computeOrder(sampleItems, 'most_used', usage);
  assert.deepEqual(
    res.map((x) => x.label),
    ['Setup', 'Tickets', 'Assets 10', 'Assets 2', 'Équipements']
  );
});

test('recently_used sorts by newest timestamp first, then count, then alpha', () => {
  const usage = {
    'url:/front/setup.php': { count: 9, lastUsed: 1000 },
    'url:/front/knowbaseitem.php': { count: 1, lastUsed: 5000 },
    'url:/front/ticket.php': { count: 3, lastUsed: 4000 }
  };
  const res = sort.computeOrder(sampleItems, 'recently_used', usage);
  assert.deepEqual(
    res.map((x) => x.label),
    ['Équipements', 'Tickets', 'Setup', 'Assets 2', 'Assets 10']
  );
});

test('default and unknown modes restore exact original GLPI order', () => {
  const shuffled = [sampleItems[4], sampleItems[1], sampleItems[0], sampleItems[3], sampleItems[2]];
  assert.deepEqual(
    sort.computeOrder(shuffled, 'default', {}).map((x) => x.origIndex),
    [0, 1, 2, 3, 4]
  );
  assert.deepEqual(
    sort.computeOrder(shuffled, 'nonexistent_mode', {}).map((x) => x.origIndex),
    [0, 1, 2, 3, 4]
  );
});

test('normalizeUsageKey strips volatile pagination/CSRF params and keeps stable identifiers', () => {
  assert.equal(
    sort.normalizeUsageKey('/front/ticket.form.php?id=42&start=20&_glpi_csrf_token=abc&forcetab=Ticket$1', 'Ticket #42'),
    'url:/front/ticket.form.php?forcetab=Ticket$1&id=42'
  );
  assert.equal(sort.normalizeUsageKey('#tickets', 'Tickets'), 'hash:#tickets');
  assert.equal(sort.normalizeUsageKey('', '  Knowledge   Base  '), 'label:knowledge base');
});

test('recordUsageEntry increments counters and pruneUsageMap enforces 250-entry cap', () => {
  let map = {};
  for (let i = 0; i < 270; i++) {
    map = sort.recordUsageEntry(map, 'label:item-' + i, 1000 + i);
  }
  assert.equal(Object.keys(map).length, 250);
  // Most recent entries survive pruning when counts are equal.
  assert.ok('label:item-269' in map);
  assert.ok(!('label:item-0' in map));
});

test('distributeIntoColumns sorts GLPI multi-column Gestion menu alphabetically across columns', () => {
  assert.equal(typeof sort.distributeIntoColumns, 'function', 'distributeIntoColumns helper must exist');

  const gestionItems = [
    { key: 'url:/front/softwarelicense.php', label: 'Licences', origIndex: 0, origCol: 0 },
    { key: 'url:/front/budget.php', label: 'Budgets', origIndex: 1, origCol: 0 },
    { key: 'url:/front/supplier.php', label: 'Fournisseurs', origIndex: 2, origCol: 0 },
    { key: 'url:/front/contact.php', label: 'Contacts', origIndex: 3, origCol: 0 },
    { key: 'url:/front/contract.php', label: 'Contrats', origIndex: 4, origCol: 0 },
    { key: 'url:/front/document.php', label: 'Documents', origIndex: 5, origCol: 0 },
    { key: 'url:/front/line.php', label: 'Lignes téléphoniques', origIndex: 6, origCol: 1 },
    { key: 'url:/front/certificate.php', label: 'Certificats', origIndex: 7, origCol: 1 },
    { key: 'url:/front/datacenter.php', label: 'Data centers', origIndex: 8, origCol: 1 },
    { key: 'url:/front/cluster.php', label: 'Clusters', origIndex: 9, origCol: 1 },
    { key: 'url:/front/domain.php', label: 'Domaines', origIndex: 10, origCol: 1 },
    { key: 'url:/front/appliance.php', label: 'Applicatifs', origIndex: 11, origCol: 1 },
    { key: 'url:/front/database.php', label: 'Bases de données', origIndex: 12, origCol: 2 }
  ];

  const cols = sort.distributeIntoColumns(gestionItems, [6, 6, 1], 'alpha_asc', {});
  assert.equal(cols.length, 3);
  assert.deepEqual(
    cols[0].map((x) => x.label),
    ['Applicatifs', 'Bases de données', 'Budgets', 'Certificats', 'Clusters', 'Contacts']
  );
  assert.deepEqual(
    cols[1].map((x) => x.label),
    ['Contrats', 'Data centers', 'Documents', 'Domaines', 'Fournisseurs', 'Licences']
  );
  assert.deepEqual(
    cols[2].map((x) => x.label),
    ['Lignes téléphoniques']
  );

  // Restoring default puts every item back in its exact original column & order
  const restored = sort.distributeIntoColumns(gestionItems, [6, 6, 1], 'default', {});
  assert.deepEqual(
    restored[0].map((x) => x.label),
    ['Licences', 'Budgets', 'Fournisseurs', 'Contacts', 'Contrats', 'Documents']
  );
  assert.deepEqual(
    restored[2].map((x) => x.label),
    ['Bases de données']
  );

  // most_used promotes frequently clicked items from later columns to the top of column 0
  const usage = {
    'url:/front/database.php': { count: 12, lastUsed: 5000 },
    'url:/front/appliance.php': { count: 5, lastUsed: 4000 }
  };
  const byUsage = sort.distributeIntoColumns(gestionItems, [6, 6, 1], 'most_used', usage);
  assert.equal(byUsage[0][0].label, 'Bases de données');
  assert.equal(byUsage[0][1].label, 'Applicatifs');
  assert.equal(byUsage[0].length, 6);
  assert.equal(byUsage[1].length, 6);
  assert.equal(byUsage[2].length, 1);
});

test('normalizeUsageKey falls back to label for bare # and javascript: links', () => {
  assert.equal(sort.normalizeUsageKey('#', 'Assets'), 'label:assets');
  assert.equal(sort.normalizeUsageKey('#', 'Assistance'), 'label:assistance');
  assert.equal(sort.normalizeUsageKey('#!', 'Tools'), 'label:tools');
  assert.equal(sort.normalizeUsageKey('javascript:void(0)', 'Setup'), 'label:setup');
});
