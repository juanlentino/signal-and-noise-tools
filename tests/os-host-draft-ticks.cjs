'use strict';
// A tick the reader set survives a repaint, as typed text does
// (os-host-draft-memory.cjs). The real assets/os-host.js runs in a VM against
// a small document. The morph here does what OpenStation's does: it always
// sets the `checked` attribute the server painted, also on the control the
// reader is in; it sets a native box's `checked` property only when the reader
// is elsewhere; and it knows nothing of the box a kit control draws inside.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

let forms = [];
class Form {
  constructor(tag, action, hidden = {}) { this.nodeName = tag; this.hidden = { action, _wpnonce: 'n1', ...hidden }; this.ticks = []; }
  getAttribute() { return 'post'; }
  hasAttribute(n) { return n === 'os-action'; }
  querySelector(sel) { return sel.includes('name="action"') ? { value: this.hidden.action } : null; }
  querySelectorAll() { return Object.entries(this.hidden).map(([name, value]) => ({ name, value })); }
  closest(sel) { return sel.includes('snt-app') ? root : null; }
}
class Tick {
  constructor(tag, name, value, on, form, type) {
    this.nodeName = tag; this.attrs = { name, value }; this.form = form; this.painted = on;
    if (type) { this.type = this.attrs.type = type; this.checked = on; } else { this.box = { checked: on }; this.shadowRoot = { querySelector: () => this.box }; }
    if (on) { this.attrs.checked = ''; }
    if (form) { form.ticks.push(this); }
  }
  getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; }
  hasAttribute(n) { return n in this.attrs; }
  setAttribute(n, v) { this.attrs[n] = v; }
  removeAttribute(n) { delete this.attrs[n]; }
  closest(sel) { return sel === 'form, os-form' ? this.form : root; }
  contains(x) { return x === this; }
  morph() { if (this.painted) { this.attrs.checked = ''; } else { delete this.attrs.checked; } if (this.type && document.activeElement !== this) { this.checked = this.painted; } }
  // What a submit sends, and what the reader sees: they must agree.
  get sends() { return this.type ? this.checked : 'checked' in this.attrs; }
  get shows() { return this.type ? this.checked : this.box.checked; }
}
class Text extends Tick {
  constructor(name, value, form) { super('OS-TEXT-FIELD', name, value, false, form); this.painted = value; }
  get value() { return this.attrs.value; } set value(v) { this.attrs.value = v; }
  morph() { if (document.activeElement !== this) { this.value = this.painted; } }
}

const listeners = {};
const leaf = { getAttribute: () => 'settings/notifications' };
let loose = [];
const all = () => [...forms.flatMap((form) => form.ticks), ...loose];
const root = {
  nodeType: 1, matches: () => true,
  querySelector: (sel) => (sel === '.snt-leaf' ? leaf : null),
  querySelectorAll: (sel) => (sel === 'form, os-form' ? forms : sel.includes('input[name]') ? all() : []),
};
const document = { activeElement: null, addEventListener: (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); }, querySelector: () => null, querySelectorAll: () => [] };
const window = { document, setTimeout: () => 0, requestAnimationFrame: () => 0, WeakMap, Map, Set };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'os-host.js'), 'utf8'), { window, document, WeakMap, Map, Set, console });

const fire = (type, event) => (listeners[type] || []).forEach((fn) => fn({ type, ...event }));
const paint = (answer = '', action = '') => {
  all().forEach((tick) => tick.morph());
  fire('os-app-effect', { target: root, detail: { effect: { type: 'snt-paint', refused: answer === 'refused', saved: answer === 'saved', answered: action } } });
};
const submit = (form) => fire(form.nodeName === 'FORM' ? 'submit' : 'os-form-submit', { target: form });
/** A click: the inner box moves first and its `input` leaves the kit control before the control's own state does. */
const click = (tick, on = !tick.sends) => {
  if (tick.type) {
    if (tick.type === 'radio') { tick.form.ticks.filter((t) => t.type === 'radio' && t.attrs.name === tick.attrs.name).forEach((t) => { t.checked = false; }); }
    tick.checked = on; fire('input', { target: tick }); fire('change', { target: tick }); return;
  }
  tick.box.checked = on; fire('input', { target: tick });
  if (on) { tick.attrs.checked = ''; } else { delete tick.attrs.checked; }
  fire('os-checkbox-change', { target: tick, detail: { checked: on } });
};
const is = (tick, on, why) => { assert.equal(tick.sends, on, why + ' (sent)'); assert.equal(tick.shows, on, why + ' (shown)'); };

const brief = new Form('OS-FORM', 'sn_brief_save');
const alerts = new Tick('OS-CHECKBOX-LABEL', 'alerts', '1', false, brief);
const daily = new Tick('OS-SWITCH', 'daily', '1', true, brief);
const test = new Form('OS-FORM', 'sn_brief_save', { send_test: '1' });
const hookA = new Form('FORM', 'sn_webhook_update', { webhook_id: 'a' });
const eventsA = ['published', 'updated'].map((v) => new Tick('INPUT', 'events[]', v, true, hookA, 'checkbox'));
const rotateA = new Tick('INPUT', 'rotate', '1', false, hookA, 'checkbox');
const hookB = new Form('FORM', 'sn_webhook_update', { webhook_id: 'b' });
const eventsB = ['published', 'updated'].map((v) => new Tick('INPUT', 'events[]', v, true, hookB, 'checkbox'));
const rotateB = new Tick('INPUT', 'rotate', '1', false, hookB, 'checkbox');
const tags = new Form('FORM', '');
const into = ['5', '6', '7'].map((v) => new Tick('INPUT', 'into', v, v === '5', tags, 'radio'));
const alone = new Tick('OS-SWITCH', 'acts_at_once', '1', false, null);
forms = [brief, test, hookA, hookB, tags];
loose = [alone];
paint();

// Another button on the screen repaints it: Send test posts the same action from its own form.
click(alerts); click(daily); click(eventsA[1]); click(into[2]);
submit(test); paint('saved', 'sn_brief_save');
is(alerts, true, 'a kit checkbox keeps its tick when another form is answered');
is(daily, false, 'and a switch that was turned off stays off');
is(eventsA[0], true, 'a native box nobody touched is as painted');
is(eventsA[1], false, 'a native box keeps its choice');
is(eventsB[1], true, 'and the same box in another form is not moved');
is(into[2], true, 'a radio keeps the pick');
is(into[0], false, 'and the painted one stays off: one pick per group');

// A refused save keeps them, after the nonce was renewed too. The reader may still be in the box.
submit(brief);
brief.hidden._wpnonce = 'n2';
document.activeElement = alerts;
paint('refused', 'sn_brief_save');
document.activeElement = null;
is(alerts, true, 'a refused save keeps the tick, in the control the reader is in');
is(daily, false, 'and the switch');

// A save that took ends them: the screen shows what is stored, whichever way it went.
submit(brief); submit(hookA);
alerts.painted = true;
paint('saved', 'sn_brief_save');
is(alerts, true, 'saved: the stored tick is shown');
is(daily, true, 'saved: a choice the server did not store is not shown as if it had');
eventsA[1].painted = false;
paint('saved', 'sn_webhook_update');
is(eventsA[1], false, 'the native form too');
eventsA[1].painted = true; paint();
is(eventsA[1], true, 'and nothing of it comes back later');

// A stored value that changed under the draft wins.
click(alerts);
alerts.painted = false; paint(); alerts.painted = true; paint();
is(alerts, true, 'a new stored value ends the draft');

// A form that takes another's place on the screen does not take its ticks.
click(rotateA); paint();
is(rotateA, true, 'Rotate secret stays ticked on its own webhook');
forms = [brief, test, hookB, tags]; paint();
is(rotateB, false, 'webhook a is deleted and b moves up: its Rotate secret is not ticked');

// A row of a list is known by its words: its fields are named by position only.
const page = new Form('OS-FORM', 'sn_page_save');
const words = ['First', 'Second'].map((v, i) => new Text(`rows[${i}][title]`, v, page));
const shown = [0, 1].map((i) => new Tick('OS-CHECKBOX-LABEL', `rows[${i}][show]`, '1', false, page));
forms.push(page); paint(); click(shown[0]);
document.activeElement = words[0];
words[0].value = 'First, longer'; fire('input', { target: words[0] });
paint(); document.activeElement = null; paint();
is(shown[0], true, 'typing in a row leaves the tick of that row alone');
words[0].painted = 'Second'; words[1].painted = 'First'; paint();
is(shown[0], false, 'the list was saved in another order elsewhere: the tick does not go to the row now in its place');

// A one-time tick is off again after its save, though the reader is still in it.
click(rotateB); submit(hookB);
document.activeElement = rotateB;
paint('saved', 'sn_webhook_update');
document.activeElement = null;
is(rotateB, false, 'Rotate secret is off after the save that rotated it');

// A control outside a form acts at once: the server's answer is its state.
click(alone); paint();
assert.equal(alone.sends, false, 'a control with no form is as the server painted it');
console.log('PASS: ticks survive repaints until the save that stores them');
