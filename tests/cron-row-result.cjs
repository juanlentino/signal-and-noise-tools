'use strict';
// The real assets/cron-dashboard.js against a small stand-in for one table row
// as inc/cron-dashboard-admin.php prints it: a run keeps the history button and
// its panel, and the result, good or bad, stands in the row itself.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

class Node {
  after(...nodes) {
    const added = nodes.map((node) => typeof node === 'string' ? new Text(node) : node);
    const list = this.parentNode.childNodes;
    list.splice(list.indexOf(this) + 1, 0, ...added);
    added.forEach((node) => { node.parentNode = this.parentNode; });
  }
}
class Text extends Node {
  constructor(value) { super(); this.nodeType = 3; this.nodeValue = value; }
  get textContent() { return this.nodeValue; }
}
class Element extends Node {
  constructor(tag, cls = '', attrs = {}, kids = []) {
    super();
    Object.assign(this, { nodeType: 1, tag, className: cls, attrs, style: {}, on: {}, childNodes: [], disabled: false });
    this.append(...kids);
    this.classList = { contains: (name) => this.className.split(' ').includes(name) };
  }
  append(...nodes) { nodes.forEach((node) => this.appendChild(node)); }
  appendChild(node) { node.parentNode = this; this.childNodes.push(node); return node; }
  removeChild(node) { this.childNodes.splice(this.childNodes.indexOf(node), 1); return node; }
  get firstChild() { return this.childNodes[0]; }
  get children() { return this.childNodes.filter((node) => node.nodeType === 1); }
  get lastElementChild() { return this.children.at(-1); }
  get nextElementSibling() { const all = this.parentNode.children; return all[all.indexOf(this) + 1]; }
  get textContent() { return this.childNodes.map((node) => node.textContent).join(''); }
  set textContent(value) { this.childNodes = []; this.appendChild(new Text(value)); }
  getAttribute(name) { return this.attrs[name] ?? null; }
  setAttribute(name, value) { this.attrs[name] = String(value); }
  addEventListener(type, fn) { this.on[type] = fn; }
  matches(sel) { return sel.split(/(?=[.#])/).every((part) => part[0] === '.' ? this.classList.contains(part.slice(1)) : part[0] === '#' ? this.attrs.id === part.slice(1) : part === this.tag); }
  closest(sel) { return this.matches(sel) ? this : this.parentNode ? this.parentNode.closest(sel) : null; }
  querySelectorAll(sel) {
    if (sel.startsWith(':scope > ')) { return this.children.filter((el) => el.matches(sel.slice(9))); }
    const last = sel.split(' ').at(-1);
    return this.children.flatMap((el) => [...(el.matches(last) ? [el] : []), ...el.querySelectorAll(sel)]);
  }
  querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
}

const el = (tag, cls, attrs, kids) => new Element(tag, cls, attrs, kids);
const source = (name) => fs.readFileSync(path.join(__dirname, '..', 'assets', name), 'utf8');

/** One row: `fired` is the cell's own text, `ago` its second line when a time is recorded. */
async function press(cls, fired, ago, answer, also) {
  const history = el('button', 'button-link sn-cron-history-toggle', { 'aria-expanded': 'true' }, [new Text('hide')]);
  const panel = el('div', 'sn-cron-history-panel', {}, [el('small', '', {}, [new Text('Loading history')])]);
  const lead = ago ? [new Text(fired), el('br'), el('small', '', {}, [new Text(ago)]), new Text(' ')] : [new Text(fired + ' ')];
  const cell = el('td', 'sn-cron-last-fired', {}, [...lead, history, panel]);
  const actions = el('td', '', {}, [el('button', 'sn-cron-run-now', {}, [new Text('Run now')]), el('button', 'sn-cron-unschedule', {}, [new Text('Unschedule')])]);
  const row = el('tr', 'sn-cron-row', { 'data-hook': 'a_hook', 'data-sig': 'c4ca4238a0b923820dcc509a6f75849b' }, [cell, actions]);
  const document = el('html', '', {}, [el('table', '', { id: 'sn-cron-table' }, [el('tbody', '', {}, [row])])]);
  Object.assign(document, { readyState: 'complete', createElement: (tag) => el(tag), createTextNode: (text) => new Text(text) });
  const spoken = [];
  const timers = [];
  const sent = [];
  const window = {
    document,
    wp: {
      a11y: { speak: (text) => spoken.push(text) },
      apiFetch: () => {},
      data: { dispatch: () => ({ createNotice: () => {} }) },
      i18n: { __: (text) => text, sprintf: (text, ...args) => { let n = 0; return text.replace(/%(?:(\d)\$)?[sd]/g, (m, at) => args[at ? at - 1 : n++]); } },
    },
    sntConfirm: () => Promise.resolve(true),
    sntAbilityRun: (slug, input) => { sent.push([slug, { ...input }]); return answer(); },
  };
  const context = vm.createContext({ window, document, Promise, JSON, Math, Array, setTimeout: (fn, ms) => timers.push({ fn, ms }), console: { log: () => {} } });
  vm.runInContext(source('snt-status.js'), context);
  vm.runInContext(source('cron-dashboard.js'), context);
  row.querySelector(cls).on.click({ preventDefault: () => {} });
  if (also) { await also(row); }
  await new Promise((done) => setImmediate(done));
  return { row, timers, sent, unschedule: row.querySelector('.sn-cron-unschedule'), cell, history, panel, actions, spoken, run: row.querySelector('.sn-cron-run-now') };
}

(async () => {
  const ran = () => Promise.resolve({ ok: true, last_fired_formatted: '2026-12-24 12:00:00', elapsed_ms: 7.2 });
  for (const [name, fired, ago] of [['a recorded time', '2026-12-01 08:00:00', '3 weeks ago'], ['no recorded time', 'not recorded yet', '']]) {
    const got = await press('.sn-cron-run-now', fired, ago, ran);
    assert.ok(got.cell.childNodes.includes(got.history) && got.cell.childNodes.includes(got.panel), name + ': the history button and its panel stay');
    assert.deepEqual(got.cell.childNodes.slice(0, 4).map((node) => node.textContent), ['2026-12-24 12:00:00', '', 'just now', ' '], name + ': the cell reads the new time');
    assert.equal(got.panel.textContent, 'Loading history', name + ': an open panel keeps its text');
    assert.ok(got.actions.textContent.endsWith('a_hook fired in 7ms'), name + ': the result stands beside the buttons');
    assert.deepEqual(got.spoken, ['a_hook fired in 7ms'], name + ': and is spoken once');
    assert.equal(got.run.disabled, false, name + ': the button is ready again');
  }
  const refused = await press('.sn-cron-run-now', 'not recorded yet', '', () => Promise.resolve({ ok: false, error: 'no handler' }));
  assert.ok(refused.actions.textContent.endsWith('Run failed: no handler'), 'a refused run says why in the row');
  assert.equal(refused.cell.firstChild.textContent, 'not recorded yet ', 'and leaves the time alone');
  const failed = await press('.sn-cron-unschedule', 'not recorded yet', '', () => Promise.reject(new Error('offline')));
  assert.ok(failed.actions.textContent.endsWith('Unschedule failed: offline'), 'a failed Unschedule says why in the row');
  const gone = await press('.sn-cron-unschedule', 'not recorded yet', '', () => Promise.resolve({ success: true, cleared: 1 }));
  assert.deepEqual(gone.spoken, ['a_hook unscheduled (1 event(s) cleared)'], 'an unscheduled event is spoken, since its row leaves');
  assert.ok(gone.actions.textContent.endsWith('a_hook unscheduled (1 event(s) cleared)'), 'and is written in the row');
  assert.ok(gone.unschedule.disabled && gone.run.disabled && gone.unschedule.textContent === 'Unschedule', 'neither button can be pressed again');
  assert.equal(gone.timers.length, 1, 'one wait before the row leaves');
  assert.ok(gone.timers[0].ms >= 4000 && gone.row.style.opacity !== '0', 'the row stays in full view for a few seconds, long enough to read');
  gone.timers[0].fn();
  assert.equal(gone.row.style.opacity, '0', 'then it fades');
  gone.timers[1].fn();
  assert.equal(gone.row.parentNode.childNodes.length, 0, 'and is removed');
  assert.deepEqual(gone.sent, [['unschedule-cron-event', { hook: 'a_hook', args_signature: 'c4ca4238a0b923820dcc509a6f75849b' }]], 'the row is named by its signature, not by args read off the page');
  const none = await press('.sn-cron-unschedule', 'not recorded yet', '', () => Promise.resolve({ success: true, cleared: 0 }));
  assert.ok(/Nothing was removed/.test(none.actions.textContent), 'nothing cleared: the row says that nothing was removed');
  assert.equal(none.timers.length, 0, 'and the row stays');
  assert.ok(!none.unschedule.disabled && !none.run.disabled && none.unschedule.textContent === 'Unschedule' && null === none.row.getAttribute('data-unscheduled'), 'with both buttons ready again');
  // Run now, then Unschedule while the run is still on its way; either answer may come first.
  const wait = () => new Promise((done) => setImmediate(done));
  const ends = [{ ok: true, last_fired_formatted: '2026-12-24 12:00:00', elapsed_ms: 7.2 }, { success: true, cleared: 1 }];
  for (const [first, second] of [[0, 1], [1, 0]]) {
    const answers = [];
    const both = await press('.sn-cron-run-now', 'not recorded yet', '', () => new Promise((done) => answers.push(done)), async (row) => {
      await wait();
      row.querySelector('.sn-cron-unschedule').on.click({ preventDefault: () => {} });
      await wait();
      answers[first](ends[first]);
      await wait();
      answers[second](ends[second]);
    });
    assert.ok(both.run.disabled && both.unschedule.disabled, (first ? 'the unschedule' : 'the run') + ' answers first: both buttons stay off while the row leaves');
  }
  console.log('PASS: a cron row keeps its history and shows its result');
})().catch((error) => { console.log('FAIL: ' + error.message); process.exit(1); });
