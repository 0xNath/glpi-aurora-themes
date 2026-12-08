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
