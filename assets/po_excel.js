/* v2.68.0 — reads a material PO sheet (the PO-73 Excel layout) in the browser and returns the values for the PO form.
   poExcelParse(rows) — rows: the sheet as an array of rows (SheetJS sheet_to_json with header: 1). */
(function (root) {
  function clean(v) { return String(v == null ? '' : v).replace(/\s+/g, ' ').trim(); }
  function num(v) { if (typeof v === 'number') return v; var n = Number(String(v).replace(/[^0-9.\-]/g, '')); return isNaN(n) ? null : n; }
  function material(d) { d = d.toLowerCase();
    if (/deformed|rebar|steel|\bbars?\b|tmt/.test(d)) return 'Steel'; if (/cement|opc|src/.test(d)) return 'Cement'; if (/brick|block/.test(d)) return 'Bricks';
    if (/paint|emulsion|enamel|weather ?sheet/.test(d)) return 'Paint'; if (/inverter/.test(d)) return 'Solar Inverter'; if (/batter/.test(d)) return 'Solar Battery'; if (/panel|module/.test(d)) return 'Solar Panel'; return 'Other'; }
  function poExcelParse(rows) {
    var out = { supplier: '', address: '', contact: '', cell: '', email: '', offer: '', project_name: '', project_ids: '', po_no: '', po_date: '', lines: [], transport: 0, transport_note: '', terms: [], signs: [], note: '', site_contractor: '', site_contacts: '', site_address: '', qty_label: '', warnings: [] };
    var R = rows.map(function (r) { return (r || []).map(function (c) { return c; }); });
    var cellsOf = function (r) { return R[r].map(clean).filter(function (c) { return c !== ''; }); };
    var after = function (label) { // value written after "Label:" in the same cell, or in the next non-empty cell of the row
      for (var r = 0; r < R.length; r++) for (var c = 0; c < R[r].length; c++) { var t = clean(R[r][c]); var re = new RegExp('^' + label + '\\s*[:#]?\\s*', 'i');
        if (re.test(t)) { var rest = t.replace(re, '').replace(/^[:\-\s']+/, '').trim(); if (rest) return rest;
          for (var k = c + 1; k < R[r].length; k++) { var v = clean(R[r][k]); if (v) return v.replace(/^'/, ''); } } }
      return ''; };
    out.supplier = after('M/S'); out.address = after('Address'); out.contact = after('Contact Person'); out.cell = after('Cell'); out.email = after('E-?Mail');
    out.po_no = after('PO Number'); out.po_date = after('PO Dated'); out.offer = after('Supplier Offer'); out.project_name = after('Project Name'); out.project_ids = after('Project ID').replace(/^[-\s]+/, '');
    out.site_contractor = after('Mobilized Contractor at Site'); out.site_contacts = after('Contact Persons for receipt of delivery'); out.site_address = after('Project Site Address\\/Site Location');
    // the item table
    var hr = -1, C = {};
    for (var r = 0; r < R.length && hr < 0; r++) { var row = R[r].map(clean);
      var d = row.findIndex(function (x) { return /item description|description/i.test(x); }), q = row.findIndex(function (x) { return /^qty|quantity/i.test(x); });
      if (d >= 0 && q >= 0) { hr = r; C.desc = d; C.qty = q; C.sno = row.findIndex(function (x) { return /^s\.?\s*#|^s\.?\s*no/i.test(x); }); C.unit = row.findIndex(function (x) { return /^unit$/i.test(x); });
        C.rate = row.findIndex(function (x) { return /rate/i.test(x); }); C.amount = row.findIndex(function (x) { return /amount/i.test(x); }); } }
    if (hr < 0) { out.warnings.push('No item table found (a row with "Item Description" and "Qty").'); return out; }
    var r2 = hr + 1;
    for (; r2 < R.length; r2++) { var cells = R[r2].map(clean), joined = cells.join(' ');
      if (/total/i.test(joined) && !cells[C.desc]) break; if (/^total/i.test(cells[C.desc] || '')) break;
      var desc = cells[C.desc] || ''; var qty = num(R[r2][C.qty]), rate = C.rate >= 0 ? num(R[r2][C.rate]) : null;
      if (!desc && qty == null) continue;
      if (!desc && qty != null && out.lines.length) continue;
      out.lines.push({ desc: String(R[r2][C.desc] == null ? '' : R[r2][C.desc]).replace(/\s*\n\s*/g, ' · ').trim(), unit: C.unit >= 0 ? cells[C.unit] : '', qty: qty || 0, rate: rate || 0, material: material(desc),
                       amount: C.amount >= 0 ? num(R[r2][C.amount]) : null }); }
    for (; r2 < R.length; r2++) { var cs = cellsOf(r2), j = cs.join(' ');
      if (/^total quantity/i.test(j)) { var mq = j.match(/in\s+(\w+)/i); if (mq) out.qty_label = 'in ' + mq[1]; }
      if (/transportation charges/i.test(j)) { var nn = R[r2].map(num).filter(function (x, i) { return x != null && typeof R[r2][i] === 'number'; }); out.transport = nn.length ? nn[nn.length - 1] : 0;
        out.transport_note = (j.split(':').slice(1).join(':').replace(/[\d,.]+\s*$/, '').trim()); }
      if (/terms and conditions/i.test(j)) { r2++; break; } }
    for (; r2 < R.length; r2++) { var cs2 = cellsOf(r2), j2 = cs2.join(' ');
      if (!j2) continue;
      if (/manager|vice president|sr\.? manager|director|hod/i.test(j2) && r2 > 0 && cellsOf(r2 - 1).length >= 2) {   // signature titles under the names
        var names = cellsOf(r2 - 1); out.signs = names.map(function (n, i) { return n + ' | ' + (cs2[i] || ''); }); out.terms.pop(); r2++; break; }
      out.terms.push(j2); }
    for (; r2 < R.length; r2++) { var j3 = cellsOf(r2).join(' '); if (/^note\s*:/i.test(j3)) out.note = j3.replace(/^note\s*:\s*/i, ''); }
    out.lines.forEach(function (l, i) { if (l.amount != null && Math.abs(l.qty * l.rate - l.amount) > 1) out.warnings.push('Line ' + (i + 1) + ': Qty × Rate is not equal to the Amount in the sheet — the ERP uses Qty × Rate.'); });
    return out;
  }
  root.poExcelParse = poExcelParse;
  if (typeof module !== 'undefined') module.exports = poExcelParse;
})(this);
