'use strict';
// Enter in the classic confirm box of the real assets/snt-confirm.js: on Cancel
// or the close x it cancels, on the action button or anywhere else it confirms.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const listeners = [];
let focused = null;
class Element {
  constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.on = {}; }
  appendChild(node) { node.parentNode = this; this.children.push(node); return node; }
  removeChild(node) { this.children = this.children.filter((kid) => kid !== node); return node; }
  setAttribute() {}
  addEventListener(type, fn) { this.on[type] = fn; }
  contains(node) { return node === this || this.children.some((kid) => kid.contains(node)); }
  closest(sel) { return sel.split(', ').includes(this.tagName.toLowerCase()) ? this : this.parentNode ? this.parentNode.closest(sel) : null; }
  all() { return this.children.flatMap((kid) => [kid, ...kid.all()]); }
  focus() { focused = this; }
}
const document = {
  body: new Element('body'),
  createElement: (tag) => new Element(tag),
  addEventListener: (type, fn) => { listeners.push({ type, fn }); },
  removeEventListener: (type, fn) => { listeners.splice(listeners.findIndex((l) => l.fn === fn), 1); },
};
const window = { document };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'snt-confirm.js'), 'utf8'), { window, document, Promise, Date, Math, setTimeout });

/** Press Enter with `label` focused, as a browser does: the key first, then the button's own click unless the key was taken. */
async function enterOn(label) {
  const answer = window.sntConfirm({ message: 'Sure?', confirmLabel: 'Delete' });
  const box = document.body.children.at(-1);
  const target = label ? box.all().find((el) => el.textContent === label) : document.body;
  let taken = false;
  const event = { type: 'keydown', key: 'Enter', target, preventDefault: () => { taken = true; } };
  listeners.filter((l) => l.type === 'keydown').forEach((l) => l.fn(event));
  if (!taken && target.on.click) { target.on.click({ target }); }
  const result = await answer;
  assert.equal(document.body.children.length, 0, 'the box is gone');
  return result;
}

(async () => {
  assert.equal(await enterOn('Cancel'), false, 'Enter on Cancel cancels');
  assert.equal(await enterOn('×'), false, 'Enter on the close x cancels');
  assert.equal(await enterOn('Delete'), true, 'Enter on the action button confirms');
  assert.equal(await enterOn(''), true, 'Enter with no button focused still confirms');
  assert.equal(focused.textContent, 'Delete', 'the box opens on its action button');
  console.log('PASS: Enter follows the focused button in the confirm box');
})().catch((error) => { console.log('FAIL: ' + error.message); process.exit(1); });
