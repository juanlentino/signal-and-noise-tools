/**
 * Signal & Noise Tools — the Provenance leaf's live commits stepper.
 *
 * The commits table's <tbody> is the live region AND the config carrier: it
 * holds the poll endpoint and ledger base (the section renders no outer
 * wrapper: the dispatcher's .sn-section is the only ancestor).
 *
 * The classic page only: the window's leaf refreshes through the runtime's
 * own poll (snt_kit_poll()). wp.apiFetch carries the REST nonce and asks for a
 * new one when it has expired, so a page left open keeps its table current.
 */
(function () {
  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = String(text);
    return n;
  }

  // Every sentence the poller paints comes translated from the tbody the
  // server renders (inc/provenance-admin.php); the English here is only the
  // fallback for markup that predates the attributes.
  function text(live, name, fallback) {
    var t = live.getAttribute('data-text-' + name);
    return t ? t : fallback;
  }

  function clear(node) {
    while (node.firstChild) node.removeChild(node.firstChild);
  }

  function ledgerUrl(live, uid) {
    var ledgerBase = live.getAttribute('data-ledger') || '';
    if (!ledgerBase) return '';
    return ledgerBase + encodeURIComponent(String(uid));
  }

  // A 36-char UUID wraps one char per line in the narrow UID column; show a
  // head…tail digest instead (full value stays in the title + the ledger link).
  function shortUid(uid) {
    var s = String(uid);
    if (s.length <= 13) return s;
    return s.slice(0, 8) + '…' + s.slice(-4);
  }

  // Status -> pill modifier: pending (sent, awaiting confirmation) reads amber,
  // unanchored (never dispatched) reads red so they don't look identical.
  // Anything else falls back to the plain pill.
  var STATUS_PILL = { pending: 'sn-pill--warn', unanchored: 'sn-pill--err' };
  // Capitalized labels mirroring the PHP sn_prov_admin_status_label() map so the
  // commits-table pill text matches the server-rendered Genesis pill casing.
  var STATUS_LABEL = {
    pending: 'Pending',
    confirmed: 'Confirmed',
    unanchored: 'Unanchored',
    genesis: 'Genesis'
  };

  function statusLabel(status) {
    var key = String(status);
    return STATUS_LABEL[key] || (key ? key.charAt(0).toUpperCase() + key.slice(1) : key);
  }

  function statusPill(status) {
    var key = String(status);
    var pill = document.createElement('span');
    pill.className = 'sn-pill ' + (STATUS_PILL[key] || '');
    pill.textContent = statusLabel(key);
    return pill;
  }

  function commitRow(live, p) {
    var tr = el('tr');

    var full = String(p.note_uid);
    // The four cells carry the core list-table responsive contract: the first
    // is the row's primary column, and every cell names its header. Under 782px
    // core stacks the row and reads data-colname as each cell's label, so a cell
    // without one renders as an unlabelled value.
    var tdUid = el('td', 'column-primary');
    tdUid.setAttribute('data-colname', 'UID');
    var code = el('code', null, shortUid(full));
    code.title = full;
    tdUid.appendChild(code);
    tr.appendChild(tdUid);

    var tdVersion = el('td', null, 'v' + Number(p.version));
    tdVersion.setAttribute('data-colname', 'Version');
    tr.appendChild(tdVersion);

    var tdStatus = el('td');
    tdStatus.setAttribute('data-colname', 'Status');
    tdStatus.appendChild(statusPill(p.status));
    tr.appendChild(tdStatus);

    var tdLedger = el('td');
    tdLedger.setAttribute('data-colname', 'Ledger');
    // v12.8.0: prefer the row's OWN ledger url. The shared base + uid only works
    // while every subject is a Note; a signed page lives under pages/ and would
    // get a 404 link from the base. The server resolves it so the kind ->
    // directory map lives in exactly one place. Falls back to the base for any
    // payload that predates the field.
    var href = p.ledger_url || ledgerUrl(live, full);
    if (href) {
      // The kit leaf's words: the link names its record, and a missing one
      // says so instead of a dash a screen reader skips (WCAG 1.3.1).
      var a = el('a', null, text(live, 'ledger', 'v%s on the ledger').replace('%s', String(Number(p.version))));
      a.href = href;
      a.target = '_blank';
      a.rel = 'noopener';
      tdLedger.appendChild(a);
    } else {
      tdLedger.appendChild(document.createTextNode(text(live, 'no-ledger', 'No ledger record')));
    }
    tr.appendChild(tdLedger);

    return tr;
  }

  // Empty/error/loading states share a single full-width row spanning the four
  // columns (UID / Version / Status / Ledger).
  function messageRow(text, cls) {
    var tr = el('tr');
    var td = el('td', cls, text);
    td.colSpan = 4;
    tr.appendChild(td);
    return tr;
  }

  function render(live, d) {
    // Genesis status lives in its own server-rendered fieldset — the Commits
    // table shows ONLY commit rows (or the empty state), no duplicated line.
    clear(live);

    var pending = d.pending || [];
    var cut = Number(live.getAttribute('data-unlisted')) > 0;
    if (!pending.length) {
      // What this table measures (pending proofs), the kit leaf's sentence:
      // the old "every commit anchored" line read as "all is well" beside
      // integrity failures, which this table does not measure. When the
      // newest-100 cut leaves proofs out (data-unlisted), it says where they
      // are instead of "No pending proofs" beside a Pending tile above 0.
      live.appendChild(messageRow(cut
        ? text(live, 'empty-cut', 'None of the newest 100 subjects has a proof waiting.')
        : text(live, 'empty', 'No pending proofs; a new one appears here within 30 seconds of minting.')));
      return;
    }
    pending.forEach(function (p) {
      live.appendChild(commitRow(live, p));
    });
    // The proofs past the newest-100 cut, said under the rows the poll lists:
    // a proof minted under an empty table must not leave the cut unsaid.
    var cutText = cut ? text(live, 'cut', '') : '';
    if (cutText) {
      live.appendChild(messageRow(cutText, 'sn-field-helper'));
    }
  }

  function renderError(live, e) {
    clear(live);
    var msg = text(live, 'error', 'Status check failed: reload the page to check again.');
    var status = e && e.data && e.data.status;
    var why = status ? 'HTTP ' + status : e && e.message;
    if (why) msg += ' (' + why + ')';
    live.appendChild(messageRow(msg, 'sn-prov-error'));
  }

  var live = document.querySelector('.sn-prov-live');
  if (!live) return;
  function poll() {
    window.wp.apiFetch({ url: live.getAttribute('data-endpoint') })
      .then(function (d) { render(live, d); })
      .catch(function (e) { renderError(live, e); });
  }
  poll();
  setInterval(poll, 30000);
})();
