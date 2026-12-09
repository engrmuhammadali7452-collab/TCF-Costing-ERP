/* v2.68.0 — reads an approved Purchase Requisition (PDF from the procurement software) in the browser.
   The PDF never leaves the computer: only the values found are put into the PO form.
   prParse(pages) — pages: [[{x, y, s}, ...], ...] text pieces with their position (PDF.js getTextContent). */
(function (root) {
  function num(s) { var n = Number(String(s).replace(/,/g, '')); return isNaN(n) ? null : n; }
  function prParse(pages) {
    var out = { pr_no: '', pr_date: '', expense_type: '', purpose: '', advance_pct: '', created_by: '', item_code: '', total: null, lines: [], warnings: [] };
    // ---- header fields: read the first page as lines of text
    var p1 = (pages[0] || []).slice().sort(function (a, b) { return b.y - a.y || a.x - b.x; });
    var lines = [], cur = null;
    p1.forEach(function (it) { if (!cur || Math.abs(cur.y - it.y) > 2.5) { cur = { y: it.y, parts: [] }; lines.push(cur); } cur.parts.push(it); });
    var flat = lines.map(function (l) { return l.parts.sort(function (a, b) { return a.x - b.x; }).map(function (p) { return p.s; }).join(' '); }).join('\n');
    var all = pages.map(function (pg) { return pg.map(function (i) { return i.s; }).join(' '); }).join(' ');
    var m;
    if ((m = all.match(/Requisition No\s*:\s*([A-Z]{2}\s*-\s*\d+\s*-\s*\d+)/i))) out.pr_no = m[1].replace(/\s+/g, '');
    if ((m = all.match(/Document Date\s*:\s*(\d{1,2}\/\d{1,2}\/\d{4})/i))) out.pr_date = m[1];
    var lab = function (label) { // value to the right of a label on page 1
      var L = p1.filter(function (i) { return i.s.replace(/\s+/g, ' ').trim().toLowerCase().indexOf(label.toLowerCase()) === 0; })[0]; if (!L) return '';
      var vals = p1.filter(function (i) { return i.x > L.x + 20 && i.x < L.x + 240 && i.y <= L.y + 2 && i.y > L.y - 40 && i !== L; });
      // stop at the next label below in the same column
      var below = p1.filter(function (i) { return Math.abs(i.x - L.x) < 6 && i.y < L.y - 2 && /:\s*$/.test(i.s); }).sort(function (a, b) { return b.y - a.y; })[0];
      if (below) vals = vals.filter(function (i) { return i.y > below.y + 2; });
      vals.sort(function (a, b) { return b.y - a.y || a.x - b.x; });
      return vals.map(function (v) { return v.s; }).join(' ').replace(/\s+-\s+/g, ' - ').replace(/\s+/g, ' ').trim();
    };
    out.expense_type = lab('Expense Type'); out.purpose = lab('Purpose'); out.advance_pct = (lab('Advanced %').match(/\d+(\.\d+)?/) || [''])[0]; out.created_by = lab('Created By:').replace(/\s*\S+:\s*$/, '');
    if ((m = all.match(/Total\s*:\s*([\d,]+(?:\.\d+)?)(?:\s+(\d))?/))) { var t = m[1]; if (m[2] && /\.\d$/.test(t)) t += m[2]; out.total = num(t); }
    // ---- the table: columns from the header row
    var H = {}; (pages[0] || []).forEach(function (i) { var s = i.s.trim();
      if (/^S\.?\s*NO\.?$/i.test(s)) { H.sno = i.x; H.y = i.y; } else if (s === 'Item') H.item = i.x; else if (/^Item Description$/i.test(s)) H.desc = i.x; else if (/^GL Code$/i.test(s)) H.gl = i.x;
      else if (/^GL Description$/i.test(s)) H.gld = i.x; else if (/^Quantity$/i.test(s)) H.qty = i.x; else if (/^Department$/i.test(s)) H.dept = i.x; else if (/^Program$/i.test(s)) H.prog = i.x;
      else if (/^Region$/i.test(s)) H.region = i.x; else if (/^Area$/i.test(s)) H.area = i.x; else if (/^School$/i.test(s)) H.school = i.x; else if (/^Project$/i.test(s)) H.project = i.x; });
    if (H.desc == null || H.gl == null || H.qty == null) { out.warnings.push('The table of this PR could not be found — type the lines by hand.'); return out; }
    var dL = H.item != null ? H.item + 0.6 * (H.desc - H.item) : H.desc - 15, dR = H.gl - 10;
    var amtRe = /^[\d,]+\.\d{1,2}$/, rows = [], last = null, done = false;
    // split the pieces of one column between the rows: rows are stacked and their text is centred, so between two row numbers
    // the cut is at the widest gap between text lines; pieces at the top of a page above a wider gap finish the previous page's last row
    var assign = function (items, anchors, med) {
      var byA = anchors.map(function () { return []; }), cont = [];
      var srt = items.slice().sort(function (a, b) { return b.y - a.y || a.x - b.x; });
      if (!anchors.length) return { byA: byA, cont: cont };
      var ys = function (arr) { var u = []; arr.forEach(function (i) { if (!u.length || Math.abs(u[u.length - 1] - i.y) > 1.5) u.push(i.y); }); return u; };
      // above the first row number
      var top = srt.filter(function (i) { return i.y > anchors[0].y + 1.5; }), cut = Infinity;
      var u = ys(top.concat([{ y: anchors[0].y }])), best = 0;
      for (var k = 0; k + 1 < u.length; k++) { var g = u[k] - u[k + 1]; if (g > best) { best = g; if (g > med + 0.8) cut = (u[k] + u[k + 1]) / 2; } }
      if (best <= med + 0.8) cut = Infinity;
      top.forEach(function (i) { (i.y > cut ? cont : byA[0]).push(i); });
      srt.filter(function (i) { return Math.abs(i.y - anchors[0].y) <= 1.5; }).forEach(function (i) { byA[0].push(i); });
      for (var a = 0; a < anchors.length; a++) {
        var ya = anchors[a].y, yb = a + 1 < anchors.length ? anchors[a + 1].y : -Infinity;
        var mid = srt.filter(function (i) { return i.y < ya - 1.5 && i.y > yb + 1.5; });
        if (a + 1 >= anchors.length) { mid.forEach(function (i) { byA[a].push(i); }); break; }
        var uu = ys([{ y: ya }].concat(mid, [{ y: yb }])), c = (ya + yb) / 2, bg = -1;
        for (var k2 = 0; k2 + 1 < uu.length; k2++) { var g2 = uu[k2] - uu[k2 + 1]; if (g2 > bg) { bg = g2; c = (uu[k2] + uu[k2 + 1]) / 2; } }
        mid.forEach(function (i) { (i.y > c ? byA[a] : byA[a + 1]).push(i); });
        srt.filter(function (i) { return Math.abs(i.y - yb) <= 1.5; }).forEach(function (i) { byA[a + 1].push(i); });
      }
      return { byA: byA, cont: cont };
    };
    var txt = function (arr) { return arr.slice().sort(function (a, b) { return b.y - a.y || a.x - b.x; }).map(function (i) { return i.s; }).join(' '); };
    pages.forEach(function (pg, pi) {
      if (done) return;
      var tot = pg.filter(function (i) { return /^Total\s*:?$/.test(i.s.trim()) || /^Total\s*:\s*[\d,]/.test(i.s.trim()); })[0];
      var floor = tot ? tot.y + 1 : -Infinity; if (tot) done = true;
      var ceil = pi === 0 && H.y != null ? H.y - 2 : Infinity;
      var body = pg.filter(function (i) { return i.y > floor && i.y < ceil && !/^Page\s*\d|^of$/.test(i.s.trim()); });
      var anchors = body.filter(function (i) { return i.x < (H.sno + 30) && /^\d{1,3}$/.test(i.s.trim()); })
        .filter(function (i) { return body.some(function (j) { return Math.abs(j.y - i.y) < 3 && j.x > H.qty - 20 && j.x < (H.dept || 9999) && amtRe.test(j.s.trim()); }); })
        .sort(function (a, b) { return b.y - a.y; });
      if (!anchors.length) return;
      var col = function (x0, x1, skipDash) { return body.filter(function (i) { return i.x >= x0 && i.x < x1 && i.s.trim() !== '' && !(skipDash && /^-$/.test(i.s.trim())); }); };
      var dItems = col(dL, dR, true);
      var gaps = []; var ysd = dItems.map(function (i) { return i.y; }).sort(function (a, b) { return b - a; });
      for (var k = 0; k + 1 < ysd.length; k++) { var g = ysd[k] - ysd[k + 1]; if (g > 1.5 && g < 30) gaps.push(g); }
      gaps.sort(function (a, b) { return a - b; }); var med = gaps.length ? gaps[Math.floor(gaps.length / 2)] : 9.3;
      var D = assign(dItems, anchors, med), R = H.region != null ? assign(col(H.region - 12, (H.area || H.region + 45) - 12), anchors, med) : null, A = H.area != null ? assign(col(H.area - 12, (H.school || H.area + 40) - 6), anchors, med) : null;
      if (last) { if (D.cont.length) last.desc += ' ' + txt(D.cont); if (R && R.cont.length) last.region += ' ' + txt(R.cont); if (A && A.cont.length) last.area += ' ' + txt(A.cont); }
      anchors.forEach(function (a, ai) {
        var nums = body.filter(function (i) { return Math.abs(i.y - a.y) < 3 && i.x > (H.gld != null ? H.gld + 30 : H.gl + 60) && i.x < (H.dept || 9999) && /^[\d,]+(\.\d+)?$/.test(i.s.trim()); }).sort(function (x, y) { return x.x - y.x; });
        var r = { sno: Number(a.s), desc: txt(D.byA[ai]), region: R ? txt(R.byA[ai]) : '', area: A ? txt(A.byA[ai]) : '', qty: null, rate: null, amount: null,
                  school: (body.filter(function (i) { return Math.abs(i.y - a.y) < 3 && H.school != null && Math.abs(i.x - H.school) < 25 && /^\d+$/.test(i.s.trim()); })[0] || {}).s || '' };
        if (nums.length >= 3) { r.qty = num(nums[nums.length - 3].s); r.rate = num(nums[nums.length - 2].s); r.amount = num(nums[nums.length - 1].s); }
        rows.push(r); last = r;
      });
    });
    rows.forEach(function (r) {
      r.desc = r.desc.replace(/\s+/g, ' ').replace(/\(\s*Unit ID\s*:\s*/gi, '(Unit ID: ').trim(); r.region = r.region.replace(/\s+/g, ' ').trim(); r.area = r.area.replace(/\s+/g, ' ').trim();
      var u = r.desc.match(/Unit ID\s*:\s*(\d{3,5})/i); r.unit_id = u ? u[1] : '';
      var d = r.desc.toLowerCase(); r.material = /invert|invrter/.test(d) ? 'Solar Inverter' : (/panel/.test(d) ? 'Solar Panel' : (/batter/.test(d) ? 'Solar Battery' : 'Solar Equipment'));
      if (r.qty != null && r.rate != null && r.amount != null && Math.abs(r.qty * r.rate - r.amount) > 1) out.warnings.push('Line ' + r.sno + ': quantity × rate is not equal to the amount on the PR — please check it.');
      if (r.amount == null) out.warnings.push('Line ' + r.sno + ': the quantity / rate / amount could not be read — please type them.');
    });
    out.lines = rows;
    if ((m = all.match(/([A-Z]{2,5}\s*CL\s*-\s*\d{5})/))) out.item_code = m[1].replace(/\s+/g, ' ').replace(/\s*-\s*/, '-');
    return out;
  }
  root.prParse = prParse;
  if (typeof module !== 'undefined') module.exports = prParse;
})(this);
