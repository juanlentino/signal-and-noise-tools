'use strict';
// The Posts table's sort in the real assets/admin.js, pressed twice on a
// stand-in table: the header carries aria-sort's own words, the rows follow,
// and assets/admin.css draws an arrow for each word the script writes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const asset = (name) => fs.readFileSync(path.join(__dirname, '..', 'assets', name), 'utf8');
const css = asset('admin.css');
const clicks = [];
const document = { addEventListener: (type, fn) => { if (type === 'click') { clicks.push(fn); } } };
vm.runInNewContext(asset('admin.js'), { document, window: {}, console });

const withAttrs = (attrs) => ({
  getAttribute: (name) => attrs[name] ?? null,
  setAttribute: (name, value) => { attrs[name] = value; },
  removeAttribute: (name) => { delete attrs[name]; },
});
const rows = ['20', '', '3'].map((v) => ({ cells: [withAttrs({ 'data-v': v })] }));
const body = { rows, appendChild: (row) => { rows.splice(rows.indexOf(row), 1); rows.push(row); } };
const header = withAttrs({ 'data-sort': 'num' });
header.parentNode = { children: [header] };
header.closest = () => ({ tBodies: [body] });
const button = { closest: (sel) => sel === '.sn-posts-sort' ? button : sel === 'th' ? header : null };

for (const [word, order] of [['ascending', ['3', '20', '']], ['descending', ['20', '3', '']], ['ascending', ['3', '20', '']]]) {
  clicks.forEach((fn) => fn({ target: button }));
  assert.equal(header.getAttribute('aria-sort'), word, 'the header says ' + word);
  assert.deepEqual(rows.map((row) => row.cells[0].getAttribute('data-v')), order, word + ': the rows follow, a gap last');
  assert.ok(css.includes('th[aria-sort="' + word + '"] .sn-posts-sort::after'), word + ': the stylesheet draws its arrow');
}
assert.ok(/\.sn-posts-table \.sn-posts-sort:focus-visible \{[^}]*outline: 2px solid/.test(css), 'the header the keyboard is on has an outline');
console.log('PASS: the Posts table says its sort direction');
