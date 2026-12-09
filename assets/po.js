/* v2.68.0 — PO form: lines, live totals, amount in words, reading the material Excel (OFM PO) and the approved PR PDF (Solar PO).
   Both files are read here, in the browser. Nothing is uploaded: only the values go into the form. */
(function () {
  tblFind();    // v2.70.1: search boxes over long item lists
  pickForm();   // v2.70.0: the "Make a bill from this PO" items (on the PO page, not the edit form)
  var form = document.getElementById('poForm'); if (!form) return;
  var body = document.getElementById('poLines'), tpl = document.getElementById('poLineTpl'), solar = form.getAttribute('data-type') === 'po_solar';
  function n(v) { var x = Number(String(v == null ? '' : v).replace(/,/g, '')); return isNaN(x) ? 0 : x; }
  function money(v) { return n(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  var ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
  var tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
  function three(x) { var o = []; if (x >= 100) { o.push(ones[Math.floor(x / 100)] + ' Hundred'); x %= 100; } if (x >= 20) o.push(tens[Math.floor(x / 10)] + (x % 10 ? '-' + ones[x % 10] : '')); else if (x > 0) o.push(ones[x]); return o.join(' '); }
  function words(i) { if (i === 0) return 'Zero'; var p = [], sc = [[1e9, 'Billion'], [1e6, 'Million'], [1e3, 'Thousand']]; sc.forEach(function (s) { if (i >= s[0]) { p.push(three(Math.floor(i / s[0])) + ' ' + s[1]); i %= s[0]; } }); if (i > 0) p.push(three(i)); return p.join(' '); }
  function rupees(a) { a = Math.round(Math.abs(a) * 100) / 100; var r = Math.floor(a), ps = Math.round((a - r) * 100); if (ps === 100) { r++; ps = 0; } return words(r) + ' Rupees' + (ps ? ' and ' + words(ps) + ' Paisa' : '') + ' Only'; }
  function renumber() { Array.prototype.forEach.call(body.querySelectorAll('tr'), function (tr, i) { var s = tr.querySelector('.sno'); if (s) s.textContent = i + 1; }); }
  function recalc() {
    var t = 0, q = 0;
    var pm = 0, pp = 0, nm = 0, np = 0, hasPR = form.querySelector('[name="pr_total"]') && form.querySelector('[name="pr_total"]').value !== '';
    Array.prototype.forEach.call(body.querySelectorAll('tr'), function (tr) {
      var rm = isRm(tr), qty = n(tr.querySelector('[name="ln_qty[]"]').value), rate = n(tr.querySelector('[name="ln_rate[]"]').value), a = rm ? 0 : Math.round(qty * rate * 100) / 100;
      tr.querySelector('.amt').textContent = money(a); if (!rm) { t += a; q += qty; }
      var pqEl = tr.querySelector('[name="ln_prq[]"]'), pq = pqEl && pqEl.value !== '' ? n(pqEl.value) : null, desc = (tr.querySelector('[name="ln_desc[]"]') || {}).value || '';
      if (rm) { if (pq !== null) { pm += pq * rate; nm++; } } else if (pq === null) { if (hasPR && (desc.trim() || qty)) { pp += qty * rate; np++; } } else { var d = (qty - pq) * rate; if (d < -0.004) { pm -= d; nm++; } else if (d > 0.004) { pp += d; np++; } }
      tagRow(tr, rm, pq, qty, hasPR, desc); });
    var tr = n((form.querySelector('[name="transport"]') || {}).value), g = Math.round((t + tr) * 100) / 100;
    document.getElementById('poSub').textContent = money(t); document.getElementById('poQty').textContent = (Math.round(q * 10000) / 10000).toLocaleString('en-US', { maximumFractionDigits: 4 });
    document.getElementById('poGrand').textContent = money(g); document.getElementById('poWords').textContent = rupees(g);
    var ab = document.getElementById('apprBox');   // v2.72.0: PO amount going up -> additional approval
    if (ab) { var up = g > n(ab.getAttribute('data-orig')) + 0.5; ab.style.display = up ? '' : 'none'; var an = document.getElementById('apprNew'); if (an) an.textContent = 'Rs ' + money(g);
      Array.prototype.forEach.call(ab.querySelectorAll('input'), function (x) { x.required = up; }); }
    var prt = form.querySelector('[name="pr_total"]'), box = document.getElementById('prBox'), why = document.getElementById('prWhy');
    if (prt && box && prt.value !== '') {   // v2.70.0: PR vs PO — lines can be added / removed; a reason is asked when they differ
      box.style.display = 'grid'; var set = function (id, v) { var e = document.getElementById(id); if (e) e.textContent = v; };
      set('pbPR', money(prt.value)); set('pbMinus', money(pm)); set('pbPlus', money(pp)); set('pbNM', nm); set('pbNP', np); set('pbPO', money(g));
      var diff = Math.abs(n(prt.value) - g) > 1 || nm > 0 || np > 0; form.setAttribute('data-diff', diff ? '1' : '0'); if (why) why.style.display = diff ? '' : 'none';
    }
  }
  function isRm(tr) { var r = tr.querySelector('[name="ln_rm[]"]'); return !!(r && r.value === '1'); }
  function tagRow(tr, rm, pq, qty, hasPR, desc) {
    var box = tr.querySelector('.ln-tags'); if (!box) return; var b = n(tr.getAttribute('data-billed')), h = '';
    if (rm) h += '<span class="ln-tag rm">Removed</span>';
    else if (hasPR && pq === null && desc.trim()) h += '<span class="ln-tag add">Added · not in PR</span>';
    else if (pq !== null && Math.abs(pq - qty) > 0.00001) h += '<span class="ln-tag chg">Qty changed ' + pq + ' → ' + qty + '</span>';
    if (b > 0) h += '<span class="ln-tag bil">Billed ' + b + '</span>';
    box.innerHTML = h;
    var a = tr.querySelector('.ln-rm'); if (a) a.textContent = rm ? 'Restore' : 'Remove'; tr.classList.toggle('ln-removed', rm);
  }
  function addLine(v) {
    var tr = tpl.content ? tpl.content.firstElementChild.cloneNode(true) : document.importNode(tpl, true).firstElementChild;
    v = v || {}; var set = function (nm, val) { var el = tr.querySelector('[name="' + nm + '"]'); if (el && val != null) el.value = val; };
    set('ln_desc[]', v.desc); set('ln_prq[]', v.prq); set('ln_material[]', v.material); set('ln_unit[]', v.unit); set('ln_qty[]', v.qty); set('ln_rate[]', v.rate); set('ln_unit_id[]', v.unit_id); set('ln_campus[]', v.campus);
    var sel = tr.querySelector('[name="ln_material[]"]'); if (sel && v.material && sel.tagName === 'SELECT' && !Array.prototype.some.call(sel.options, function (o) { return o.value === v.material; })) { var o = document.createElement('option'); o.value = o.textContent = v.material; sel.appendChild(o); sel.value = v.material; }
    body.appendChild(tr); renumber(); recalc(); return tr;
  }
  form.addEventListener('input', function (e) { if (e.target.matches('[name="ln_qty[]"],[name="ln_rate[]"],[name="transport"]')) recalc(); });
  form.addEventListener('click', function (e) {
    if (e.target.closest('.ln-del')) { e.preventDefault(); e.target.closest('tr').remove(); renumber(); recalc(); }
    var rmA = e.target.closest('.ln-rm');
    if (rmA) { e.preventDefault(); var tr = rmA.closest('tr'), r = tr.querySelector('[name="ln_rm[]"]'), k = tr.querySelector('[name="ln_k[]"]'), pq = tr.querySelector('[name="ln_prq[]"]');
      if (!isRm(tr) && n(tr.getAttribute('data-billed')) > 0) { alert('This line is already billed, so it cannot be removed.'); return; }
      if (!isRm(tr) && (!k || k.value === '') && (!pq || pq.value === '')) { tr.remove(); renumber(); recalc(); return; }   // a new line typed now: just take it away
      r.value = isRm(tr) ? '0' : '1'; recalc(); }
    var qb = e.target.closest('.qb');
    if (qb) { e.preventDefault(); var tr2 = qb.closest('tr'); if (isRm(tr2)) return; var qi = tr2.querySelector('[name="ln_qty[]"]'), v = n(qi.value) + (qb.classList.contains('qp') ? 1 : -1), bl = n(tr2.getAttribute('data-billed'));
      if (v < 0) v = 0; if (v < bl) { alert('Already billed: ' + bl + '. The quantity cannot go below that.'); v = Math.max(n(qi.value), bl); }
      qi.value = Math.round(v * 10000) / 10000; recalc(); }
    if (e.target.closest('#poAdd')) { e.preventDefault(); addLine({ unit: solar ? 'No.' : '' }); }
  });
  form.addEventListener('submit', function (e) {
    var why = form.querySelector('[name="change_reason"]');
    if (why && form.getAttribute('data-diff') === '1' && !why.value.trim()) { e.preventDefault(); alert('The PO is different from the PR. Type why, in the box under the items.'); why.focus(); return; }
    var bad = Array.prototype.filter.call(body.querySelectorAll('tr'), function (tr) { return !isRm(tr) && n(tr.querySelector('[name="ln_qty[]"]').value) < n(tr.getAttribute('data-billed')) - 0.00001; });
    if (bad.length) { e.preventDefault(); alert('A billed line cannot have less quantity than what is already billed.'); }
  });
  var msg = function (t, cls) { var m = document.getElementById('poReadMsg'); m.className = 'flash ' + (cls || 'ok'); m.innerHTML = t; m.style.display = ''; };
  var setF = function (nm, v) { var el = form.querySelector('[name="' + nm + '"]'); if (el && v != null && String(v).trim() !== '') el.value = v; };
  // ---- material Excel (OFM PO)
  var xl = document.getElementById('poExcel');
  if (xl) xl.addEventListener('change', function () {
    var f = xl.files[0]; if (!f) return; if (!window.XLSX) { msg('The Excel reader did not load. Refresh the page and try again.', 'err'); return; }
    var rd = new FileReader();
    rd.onload = function () {
      try {
        var wb = XLSX.read(new Uint8Array(rd.result), { type: 'array' }), ws = wb.Sheets[wb.SheetNames[0]];
        var r = poExcelParse(XLSX.utils.sheet_to_json(ws, { header: 1, raw: true, defval: '' }));
        if (!r.lines.length) { msg('No lines found in this sheet. ' + r.warnings.join(' '), 'err'); return; }
        ['supplier', 'address', 'contact', 'cell', 'email', 'offer', 'site_contractor', 'site_contacts', 'site_address', 'note', 'transport_note', 'qty_label'].forEach(function (k) { setF(k, r[k]); });
        if (r.project_ids) setF('project_ids', r.project_ids); if (r.project_name) setF('project_name', r.project_name); setF('transport', r.transport);
        if (r.terms.length) setF('terms', r.terms.join('\n')); if (r.signs.length) setF('signs', r.signs.join('\n'));
        body.innerHTML = ''; r.lines.forEach(addLine);
        msg('Read <b>' + r.lines.length + ' lines</b> from ' + f.name.replace(/[<>&]/g, '') + '. Check everything below before saving' + (r.po_no ? ' (the sheet\'s own PO No. ' + r.po_no.replace(/[<>&]/g, '') + ' is not used — the ERP gives the next number; you can change it).' : '.') + (r.warnings.length ? '<br>' + r.warnings.join('<br>') : ''), r.warnings.length ? 'warn' : 'ok');
      } catch (err) { console.error(err); msg('This file could not be read as an Excel sheet.', 'err'); }
    };
    rd.readAsArrayBuffer(f);
  });
  // ---- approved PR (Solar PO)
  var pr = document.getElementById('prPdf');
  if (pr) pr.addEventListener('change', function () {
    var f = pr.files[0]; if (!f) return; if (!window.pdfjsLib) { msg('The PDF reader did not load. Refresh the page and try again.', 'err'); return; }
    pdfjsLib.GlobalWorkerOptions.workerSrc = pr.getAttribute('data-worker');
    msg('Reading the PR…', 'warn');
    var rd = new FileReader();
    rd.onload = function () {
      pdfjsLib.getDocument({ data: new Uint8Array(rd.result) }).promise.then(function (doc) {
        var jobs = []; for (var i = 1; i <= doc.numPages; i++) jobs.push(doc.getPage(i).then(function (pg) { return pg.getTextContent(); }));
        return Promise.all(jobs);
      }).then(function (tcs) {
        var pages = tcs.map(function (tc) { return tc.items.filter(function (t) { return t.str && t.str.trim(); }).map(function (t) { return { x: t.transform[4], y: t.transform[5], s: t.str }; }); });
        var r = prParse(pages);
        if (!r.lines.length) { msg('No lines could be read from this PDF (a scanned picture cannot be read). Type the lines by hand.' + (r.warnings.length ? '<br>' + r.warnings.join('<br>') : ''), 'err'); return; }
        setF('pr_no', r.pr_no); setF('pr_date', r.pr_date); setF('expense_type', r.expense_type); setF('purpose', r.purpose); setF('advance_pct', r.advance_pct); setF('pr_created_by', r.created_by); setF('item_code', r.item_code);
        var bc = form.querySelector('[name="budget_class"]'); if (bc && r.expense_type) bc.value = /fixed asset|capex/i.test(r.expense_type) ? 'CAPEX' : 'OPEX';
        var pt = form.querySelector('[name="pr_total"]'); if (pt) pt.value = r.total != null ? r.total : '';
        body.innerHTML = ''; r.lines.forEach(function (l) { addLine({ desc: l.desc, material: l.material, unit: 'No.', qty: l.qty, rate: l.rate, prq: l.qty, unit_id: l.unit_id, campus: '' }); });   // region · area is filled from the school list on saving
        msg('Read PR <b>' + (r.pr_no || '').replace(/[<>&]/g, '') + '</b>: <b>' + r.lines.length + ' lines</b>' + (r.total != null ? ', PR total Rs ' + money(r.total) : '') + '. The PDF was read on this computer and is not saved anywhere. Check the lines, pick the vendor, then save.' + (r.warnings.length ? '<br>' + r.warnings.join('<br>') : ''), r.warnings.length ? 'warn' : 'ok');
      }).catch(function (err) { console.error(err); msg('This PDF could not be read.', 'err'); });
    };
    rd.readAsArrayBuffer(f);
  });
  renumber(); recalc();
  function tblFind() {   // filter the rows of a table by Unit ID / school (inputs included)
    Array.prototype.forEach.call(document.querySelectorAll('input.tbl-find'), function (inp) {
      var box = document.querySelector(inp.getAttribute('data-target')), out = inp.parentNode.querySelector('.tbl-find-n'); if (!box) return;
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
      inp.addEventListener('input', function () {
        var ws = inp.value.trim().toLowerCase().split(/[\s,]+/).filter(Boolean), shown = 0, all = 0;
        Array.prototype.forEach.call(box.tagName === 'TBODY' ? box.querySelectorAll('tr') : box.querySelectorAll('tbody tr'), function (tr) {
          if (tr.classList.contains('total')) return; all++;
          var txt = tr.textContent; Array.prototype.forEach.call(tr.querySelectorAll('input[type=text],textarea'), function (x) { txt += ' ' + x.value; }); txt = txt.toLowerCase();
          var ok = !ws.length || ws.some(function (w) { return txt.indexOf(w) !== -1; }); tr.style.display = ok ? '' : 'none'; if (ok) shown++; });
        if (out) out.textContent = ws.length ? shown + ' of ' + all + ' shown' : ''; });
    });
  }
  function pickForm() {   // v2.70.0: tick items -> this bill's amount
    var f = document.getElementById('mbForm'); if (!f) return;
    var nn = function (v) { var x = Number(String(v == null ? '' : v).replace(/,/g, '')); return isNaN(x) ? 0 : x; };
    var mm = function (v) { return nn(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function sum() { var t = 0;
      Array.prototype.forEach.call(f.querySelectorAll('tbody tr'), function (tr) { var cb = tr.querySelector('.mb-k'), qi = tr.querySelector('.mb-q'), out = tr.querySelector('.mb-a'); if (!cb || !qi || !out) return;
        var q = nn(qi.value), mx = nn(qi.getAttribute('data-max')); qi.style.borderColor = q > mx + 0.00001 ? '#b3261e' : '';
        var a = cb.checked ? Math.round(q * nn(qi.getAttribute('data-rate')) * 100) / 100 : 0; out.textContent = cb.checked ? mm(a) : '—'; t += a; });
      document.getElementById('mbTot').textContent = mm(t); var ad = document.getElementById('mbAdv'); if (ad) ad.textContent = mm(t * nn(f.getAttribute('data-adv')) / 100); if (typeof count === 'function') count();
      if (f.hasAttribute('data-target')) {   // v2.71.0: item details must add up to the bill amount
        var d = Math.round((t - nn(f.getAttribute('data-target'))) * 100) / 100, dv = document.getElementById('mbDiff'), sv = document.getElementById('mbSave'), ok = d >= -1;   // v2.72.0: items worth more than the invoice = saving
        if (dv) { dv.textContent = Math.abs(d) <= 1 ? 'matches the bill' : (d > 0 ? 'invoice Rs ' + mm(d) + ' below the PO value — saving, no PO revision' : 'items Rs ' + mm(-d) + ' less than the invoice — tick more items, or revise the PO'); dv.style.color = Math.abs(d) <= 1 ? '#145440' : (d > 0 ? '#7A4100' : '#b3261e'); }
        if (sv) sv.disabled = !ok; } }
    // v2.70.1: find by Unit ID / school, tick many Unit IDs at once
    var rows = Array.prototype.slice.call(f.querySelectorAll('tr.mb-row')), find = document.getElementById('mbFind'), only = document.getElementById('mbOnly'), msg = document.getElementById('mbMsg');
    var rowText = function (tr) { return (tr.getAttribute('data-uid') + ' ' + tr.textContent).toLowerCase(); };
    function filter() { var t = find ? find.value.trim().toLowerCase() : '', ws = t.split(/[\s,]+/).filter(Boolean), shown = 0;
      rows.forEach(function (tr) { var cb = tr.querySelector('.mb-k'), txt = rowText(tr), ok = !ws.length || ws.some(function (w) { return txt.indexOf(w) !== -1; });
        if (only && only.checked && !(cb && cb.checked)) ok = false; tr.style.display = ok ? '' : 'none'; if (ok) shown++; });
      return shown; }
    function count() { var n = f.querySelectorAll('.mb-k:checked').length, c = document.getElementById('mbCount'); if (c) c.textContent = n + ' item(s) ticked · Rs ' + document.getElementById('mbTot').textContent; }
    if (find) find.addEventListener('input', function () { filter(); });
    ['mbFind', 'mbIds'].forEach(function (id) { var el = document.getElementById(id); if (el) el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); if (id === 'mbIds' && document.getElementById('mbTickIds')) document.getElementById('mbTickIds').click(); } }); });   // Enter never makes the bill
    if (only) only.addEventListener('change', function () { filter(); });
    var ti = document.getElementById('mbTickIds');
    if (ti) ti.addEventListener('click', function () {
      var ids = (document.getElementById('mbIds').value.match(/\d+/g) || []), hit = [], none = [], done = [], n = 0;
      ids.forEach(function (id) { var found = false, open = false;
        rows.forEach(function (tr) { if ((' ' + tr.getAttribute('data-uid') + ' ').indexOf(' ' + id + ' ') === -1) return; found = true; var cb = tr.querySelector('.mb-k'); if (cb) { if (!cb.checked) n++; cb.checked = true; open = true; } });
        if (!found) none.push(id); else if (!open) done.push(id); else hit.push(id); });
      msg.innerHTML = (ids.length ? '<b>' + n + ' item(s) ticked</b> for ' + hit.length + ' Unit ID(s).' : 'Type or paste Unit IDs first.') + (none.length ? ' <span style="color:#b3261e">Not on this PO: ' + none.join(', ') + '.</span>' : '') + (done.length ? ' <span style="color:#7A4100">Already fully billed: ' + done.join(', ') + '.</span>' : '');
      if (only) only.checked = true; filter(); sum(); });
    var ts = document.getElementById('mbTickShown'); if (ts) ts.addEventListener('click', function () { rows.forEach(function (tr) { var cb = tr.querySelector('.mb-k'); if (cb && tr.style.display !== 'none') cb.checked = true; }); sum(); });
    var cl = document.getElementById('mbClear'); if (cl) cl.addEventListener('click', function () { rows.forEach(function (tr) { var cb = tr.querySelector('.mb-k'); if (cb) cb.checked = false; }); if (only) only.checked = false; if (msg) msg.innerHTML = ''; filter(); sum(); });
    f.addEventListener('input', function (e) { if (e.target.classList.contains('mb-q')) { var cb = e.target.closest('tr').querySelector('.mb-k'); if (cb && nn(e.target.value) > 0) cb.checked = true; } sum(); });
    f.addEventListener('change', sum);
    f.addEventListener('submit', function (e) { if (!f.querySelector('.mb-k:checked')) { e.preventDefault(); alert('Tick the items in this bill.'); return; }
      var sv = document.getElementById('mbSave'); if (sv && sv.disabled) { e.preventDefault(); alert('The items are worth less than the invoice. Tick more items, revise the PO (additional approval), or send the bill back to Abbas.'); } });
    sum();
  }
})();
