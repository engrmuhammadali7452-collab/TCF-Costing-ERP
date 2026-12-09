/* Departmental OPEX Dashboard (v2.67.0) — read-only. Every number is built from the claims / advances the page sends, so a number and the list behind it always agree.
 * Consumed = verified amount of paid (or settled) claims + the Jul–Sep opening per head. Pending = claims not paid yet (verified, else claimed amount).
 * Advances are never consumed: they are shown as a position today (all years). */
(function () {
  'use strict';
  var el = document.getElementById('rc-data'); if (!el) return;
  var D = JSON.parse(el.textContent);
  var root = document.getElementById('rc'), main = document.getElementById('rc-main'), fEl = document.getElementById('rc-f'), dr = document.getElementById('rc-dr');

  /* ---------- helpers ---------- */
  var dn = function (s) { return s ? Math.round(Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5) : null; };
  var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var big = function (v) { var a = Math.abs(v), s = v < 0 ? '− ' : ''; return s + 'Rs ' + (a >= 1e9 ? (a / 1e9).toFixed(2) + 'bn' : a >= 1e6 ? (a / 1e6).toFixed(2) + 'M' : Math.round(a).toLocaleString('en-US')); };
  var full = function (v) { return v === null || v === undefined || v === '' ? '—' : Math.round(+v).toLocaleString('en-US'); };
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var dmy = function (s) { return s ? s.slice(8, 10) + '-' + MN[+s.slice(5, 7) - 1] + '-' + s.slice(2, 4) : '—'; };
  var S = function (L, k) { var t = 0; for (var i = 0; i < L.length; i++) t += +(typeof k === 'function' ? k(L[i]) : L[i][k]) || 0; return t; };
  var pct = function (a, b) { return b ? Math.round(a / b * 100) : 0; };
  var T = dn(D.today);
  var STG = { E: 'Claim entered', H: 'At HO', A: 'With Accounts', F: 'In Finance', P: 'Paid' };
  var STC = { E: '#B9C2BD', H: '#7FA7C9', A: '#2E6F9E', F: '#E59B2B', P: '#088C45' };
  var TYL = { reimb: 'Self Expense Claim', settle: 'Advance Settlement' };
  var PAL = ['#1D6D52', '#088C45', '#6FB98F', '#2E6F9E', '#F6921E', '#A63D2E', '#8E6BB0', '#C77D3A', '#4F5B55', '#B9A03B'];
  var AGE = { a1: '0–7 days', a2: '8–15 days', a3: '16–30 days', a4: '31–60 days', a5: 'More than 60 days' };
  var AGC = { a1: '#9CCB5B', a2: '#F2A93B', a3: '#F08A6C', a4: '#C8402A', a5: '#8E1F12' };
  var FAG = [['f1', '0–7 days', 0, 7], ['f2', '8–15 days', 8, 15], ['f3', '16–30 days', 16, 30], ['f4', 'More than 30 days', 31, 1e9]];

  /* ---------- data ---------- */
  var CL = D.c.map(function (c) {
    c.val = c.a !== null ? +c.a : (c.ca !== null && c.ca !== undefined ? +c.ca : 0);   // pending value: verified, else claimed
    c.mk = c.lp ? 'L' : c.m; c.amt = c.st === 'P' ? c.pa : c.val; c.fw = c.st === 'F' && c.sb ? T - dn(c.sb) : null; return c;
  });
  var OPN = [];   // Jul–Sep opening per head (Paid till Sep, head-wise) — counts as consumed, like a paid claim
  D.heads.forEach(function (h) { if (h.op) OPN.push({ op: 1, id: 'op', fy: h.fy, e: '', n: 'Paid till Sep (opening, head-wise)', d: '', g: '', h: h.n, m: '', mk: 'L', lp: 1, ty: '', adv: '', ca: null, a: h.op, aj: 0, pa: h.op, st: 'P', val: h.op, amt: h.op, l: '' }); });
  var ADV = D.adv || [];

  /* ---------- filters ---------- */
  var F0 = function () { return { fy: F ? F.fy : D.fy, h: '', d: '', n: '', ty: '', st: '' }; };
  var F = null; F = F0(); F.fy = D.fy;
  var cPass = function (c) { return c.fy === F.fy && (!F.h || c.h === F.h) && (!F.d || c.d === F.d) && (!F.n || c.n === F.n) && (!F.ty || c.ty === F.ty) && (!F.st || c.st === F.st); };
  var opnOn = function () { return !F.d && !F.n && !F.ty && (!F.st || F.st === 'P'); };
  var aPass = function (a) { return (!F.h || a.h === F.h) && (!F.d || a.d === F.d) && (!F.n || a.n === F.n); };
  function renderFilters() {
    var Y = CL.filter(function (c) { return c.fy === F.fy; }), uniq = function (L, k) { var o = {}; L.forEach(function (x) { if (x[k]) o[x[k]] = 1; }); return Object.keys(o).sort(); };
    var heads = D.heads.filter(function (h) { return h.fy === F.fy; }).map(function (h) { return h.n; });
    var sel = function (k, lab, opts) { return '<label>' + lab + '<select data-f="' + k + '"><option value="">All</option>' + opts.map(function (o) { o = Array.isArray(o) ? o : [o, o]; return '<option value="' + esc(o[0]) + '"' + (F[k] === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select></label>'; };
    fEl.innerHTML = '<label>Financial Year<select data-f="fy">' + D.fys.map(function (y) { return '<option' + (y === F.fy ? ' selected' : '') + '>' + esc(y) + '</option>'; }).join('') + '</select></label>' +
      sel('h', 'Budget head', heads) + sel('d', 'Department', uniq(Y.concat(ADV), 'd')) + (D.mgmt ? '' : sel('n', 'Person', uniq(Y.concat(ADV), 'n'))) +
      sel('ty', 'Category', [['reimb', 'Self Expense Claim'], ['settle', 'Advance Settlement']]) + sel('st', 'Stage', Object.keys(STG).map(function (k) { return [k, STG[k]]; })) +
      '<button type="button" class="rc-fbtn" data-act="reset">Clear</button>';
  }

  /* ---------- drill-down registry ---------- */
  var REG = [], CH = [], st = { r: null, q: '' };
  var regId = function (kind, L, title, extra) { REG.push(Object.assign({ kind: kind, L: L, title: title }, extra || {})); return REG.length - 1; };
  var tile = function (kind, L, title, label, n, sub, tone, extra) {
    return '<button type="button" class="rc-kpi rc-click' + (tone ? ' ' + tone : '') + '" data-act="open" data-r="' + regId(kind, L, title, extra) + '"><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="s">' + esc(sub || '') + '</span></button>';
  };
  var ptile = function (label, n, sub, tone) { return '<div class="rc-kpi' + (tone ? ' ' + tone : '') + '"><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="s">' + sub + '</span></div>'; };
  var box = function (title, sub, body, cls) { return '<section class="rc-box' + (cls ? ' ' + cls : '') + '"><div class="rc-bh"><span>' + title + '</span>' + (sub ? '<small>' + sub + '</small>' : '') + '</div>' + body + '</section>'; };
  var cell = function (kind, L, title, txt, extra) { return L.length ? '<button type="button" class="rc-link" data-act="open" data-r="' + regId(kind, L, title, extra) + '">' + txt + '</button>' : '<span class="rc-z">' + txt + '</span>'; };
  function chart(id, cfg, pick) {
    var c = document.getElementById(id); if (!c || typeof Chart === 'undefined') return;
    cfg.options = cfg.options || {}; cfg.options.responsive = true; cfg.options.maintainAspectRatio = false;
    cfg.options.plugins = Object.assign({ legend: { display: false } }, cfg.options.plugins || {});
    if (pick) { cfg.options.onClick = function (e, els) { if (!els.length) return; var r = pick(els[0]); if (r === null || r === undefined) return; st.r = r; st.q = ''; renderDrill(); };
      cfg.options.onHover = function (e, els) { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; }; }
    CH.push(new Chart(c, cfg));
  }
  var pcell = function (L, title) { var noA = L.filter(function (c) { return c.a === null && (c.ca === null || c.ca === undefined); }).length; return L.length ? cell('c', L, title, full(S(L, 'val'))) + '<span class="rc-mini">' + L.length + (L.length === 1 ? ' claim' : ' claims') + (noA ? ', ' + noA + ' no amount yet' : '') + '</span>' : '<span class="rc-z">0</span>'; };
  var psub = function (L) { var noA = L.filter(function (c) { return c.a === null && (c.ca === null || c.ca === undefined); }).length; return big(S(L, 'val')) + (noA ? ' · ' + noA + ' no amount yet' : ''); };
  var tick = function (v) { var a = Math.abs(v); return a >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : a >= 1e3 ? Math.round(v / 1e3) + 'k' : v; };
  var money = { callbacks: { label: function (x) { return ' ' + x.dataset.label + ': Rs ' + full(x.raw); } } };

  /* ---------- main page ---------- */
  function render() {
    REG = []; CH.forEach(function (c) { c.destroy(); }); CH = [];
    var heads = D.heads.filter(function (h) { return h.fy === F.fy && (!F.h || h.n === F.h); });
    var B = S(heads, 'b'), Lc = CL.filter(cPass), real = Lc.filter(function (c) { return !c.lp; });
    var opn = opnOn() ? OPN.filter(function (o) { return o.fy === F.fy && (!F.h || o.h === F.h); }) : [];
    var cons = Lc.filter(function (c) { return c.st === 'P' && c.pa; }).concat(opn), CONS = S(cons, 'pa');
    var pend = real.filter(function (c) { return c.st !== 'P'; }), PEN = S(pend, 'val');
    var A = ADV.filter(aPass), aOpen = A.filter(function (a) { return a.st === 'issued' || a.st === 'partial' || a.st === 'refund'; }), aOver = aOpen.filter(function (a) { return a.od; });
    var other = F.d || F.n || F.ty || F.st, h = '';

    /* 1. headline */
    h += '<div class="rc-hero">' +
      ptile('Approved budget', big(B), heads.length + (heads.length === 1 ? ' budget head' : ' budget heads') + ' · FY ' + esc(F.fy)) +
      tile('c', cons, 'Consumed — paid claims' + (opn.length ? ' + Jul–Sep opening' : ''), 'Consumed (paid)', big(CONS), pct(CONS, B) + '% of budget used', 'grn') +
      tile('c', pend, 'Pending claims — not paid yet', 'Pending claims', big(PEN), pend.length + ' claims in process' + (pend.filter(function (c) { return c.a === null && (c.ca === null || c.ca === undefined); }).length ? ' (' + pend.filter(function (c) { return c.a === null && (c.ca === null || c.ca === undefined); }).length + ' no amount yet)' : ''), PEN > 0 ? 'amb' : '') +
      ptile('Balance budget', big(B - CONS), 'budget − consumed', B - CONS < 0 ? 'red' : 'blu') +
      (D.ready ? tile('a', aOpen, 'Staff advances outstanding', 'Advances outstanding', big(S(aOpen, 'out')), aOpen.length + ' advances not cleared', S(aOpen, 'out') > 0 ? 'amb' : '') +
        tile('a', aOver, 'Overdue advances (more than ' + D.odDays + ' days)', 'Overdue advances', aOver.length + '', big(S(aOver, 'out')) + ' · over ' + D.odDays + ' days', aOver.length ? 'red' : 'grn') : '') + '</div>' +
      (other ? '<div class="rc-hint">Budget is the year total' + (F.h ? ' of the head' : '') + '; the Jul–Sep opening is head-wise, so it is left out while a department, person, category or stage filter is on.</div>' : '');

    /* 2. budget by head */
    var HR = heads.map(function (x) {
      var cc = cons.filter(function (c) { return c.h === x.n; }), pp = pend.filter(function (c) { return c.h === x.n; }), cs = S(cc, 'pa');
      return { n: x.n, b: x.b, op: opn.some(function (o) { return o.h === x.n; }) ? x.op : 0, cc: cc, cl: cc.filter(function (c) { return !c.op; }), pp: pp, cs: cs, pe: S(pp, 'val'), bal: x.b - cs, u: x.b ? cs / x.b * 100 : (cs ? 100 : 0) };
    });
    var used = pct(CONS, B), dCol = used > 90 ? '#C0392B' : used > 70 ? '#E59B2B' : '#088C45';
    h += '<div class="rc-row2">' + box('Budget vs consumed by head', 'Green = consumed (paid) · amber = pending claims · grey bar = budget. Click a bar.', '<div class="rc-cv" style="height:' + Math.max(220, HR.length * 46 + 50) + 'px"><canvas id="cv-hd"></canvas></div>', 'w3') +
      box('Budget used', 'consumed · pending · balance', '<div class="rc-donut-wrap" style="height:220px"><canvas id="cv-bu"></canvas><div class="rc-dc"><b style="color:' + dCol + '">' + used + '%</b><span>of budget used</span></div></div>' +
        '<div class="rc-legend"><span><i style="background:#088C45"></i>Consumed ' + big(CONS) + '</span><span><i style="background:#F2A93B"></i>Pending ' + big(PEN) + '</span><span><i style="background:#DCE3DF"></i>Balance ' + big(Math.max(0, B - CONS - PEN)) + '</span></div>', 'w2') + '</div>';
    h += box('Budget by head', 'Consumed = Jul–Sep opening + claims paid. Balance = budget − consumed. Click any amount to see the claims.',
      '<div class="rc-scroll" style="max-height:none"><table class="rc-t"><thead><tr><th>Budget head</th><th class="num">Budget</th><th class="num">Jul–Sep opening</th><th class="num">Claims paid</th><th class="num">Consumed</th><th class="num">Pending</th><th class="num">Balance</th><th style="width:170px">% used</th></tr></thead><tbody>' +
      HR.map(function (r) { var col = r.u > 90 ? '#C0392B' : r.u > 70 ? '#E59B2B' : '#1D9E75';
        return '<tr><td><b>' + esc(r.n) + '</b></td><td class="num">' + full(r.b) + '</td><td class="num">' + (r.op ? full(r.op) : '<span class="rc-z">0</span>') + '</td>' +
          '<td class="num">' + cell('c', r.cl, r.n + ' — claims paid', full(S(r.cl, 'pa'))) + '</td><td class="num"><b>' + cell('c', r.cc, r.n + ' — consumed', full(r.cs)) + '</b></td>' +
          '<td class="num">' + pcell(r.pp, r.n + ' — pending claims') + '</td><td class="num"' + (r.bal < 0 ? ' style="color:#B0281A;font-weight:700"' : '') + '>' + full(r.bal) + '</td>' +
          '<td><div class="rc-meter" style="margin:3px 0"><i style="width:' + Math.min(100, r.u).toFixed(1) + '%;background:' + col + '"></i></div><span class="rc-mini">' + Math.round(r.u) + '% used</span></td></tr>'; }).join('') +
      '<tr class="tot"><td>Total</td><td class="num">' + full(B) + '</td><td class="num">' + full(S(HR, 'op')) + '</td><td class="num">' + full(CONS - S(HR, 'op')) + '</td><td class="num">' + cell('c', cons, 'Consumed — all heads', full(CONS)) + '</td><td class="num">' + pcell(pend, 'Pending claims — all heads') + '</td><td class="num">' + full(B - CONS) + '</td><td>' + used + '% used</td></tr>' +
      '</tbody></table></div>');

    /* 3. month-wise */
    var y0 = +F.fy.slice(0, 4), MK = [['L', 'Jul–Sep']]; for (var m = 10; m <= 18; m++) { var yy = m > 12 ? y0 + 1 : y0, mm = m > 12 ? m - 12 : m; MK.push([yy + '-' + (mm < 10 ? '0' : '') + mm, MN[mm - 1] + '-' + String(yy).slice(2)]); }
    var hn = HR.map(function (r) { return r.n; });
    var cell2 = function (k, hd) { return cons.filter(function (c) { return c.mk === k && c.h === hd; }); };
    var cum = 0, cumL = MK.map(function (k) { cum += S(cons.filter(function (c) { return c.mk === k[0]; }), 'pa'); return cum; });
    var curM = D.today.slice(0, 7), lastI = -1; MK.forEach(function (k, i) { if (k[0] === 'L' || k[0] <= curM) lastI = i; });
    h += box('Month-wise spending', 'Bars = consumed each month by head (left scale) · line = running total against the budget (right scale). Click a bar.', '<div class="rc-cv" style="height:300px"><canvas id="cv-mo"></canvas></div>' +
      '<div class="rc-legend">' + hn.map(function (n, i) { return '<span><i style="background:' + PAL[i % PAL.length] + '"></i>' + esc(n) + '</span>'; }).join('') + '<span><i style="background:#26302B;height:3px"></i>Running total</span><span><i style="background:#C0392B;height:3px"></i>Budget</span></div>');

    /* 4. claims in process */
    var stg = Object.keys(STG).map(function (k) { return { k: k, L: real.filter(function (c) { return c.st === k; }) }; });
    var inF = real.filter(function (c) { return c.st === 'F'; });
    var tyT = function (t) { var X = real.filter(function (c) { return c.ty === t; }); return tile('c', X, TYL[t] + 's', TYL[t] + 's', X.length + '', big(S(X, 'amt')) + ' · paid ' + big(S(X.filter(function (c) { return c.st === 'P'; }), 'pa')), t === 'settle' ? 'blu' : ''); };
    h += '<div class="rc-row2">' + box('Claims by stage', real.length + ' claims of FY ' + esc(F.fy) + ' (count). Click a slice.', '<div class="rc-donut-wrap" style="height:220px"><canvas id="cv-st"></canvas><div class="rc-dc"><b>' + real.length + '</b><span>claims</span></div></div>' +
        '<div class="rc-legend">' + stg.map(function (s) { return '<span><i style="background:' + STC[s.k] + '"></i>' + STG[s.k] + ' <b>' + cell('c', s.L, 'Claims — ' + STG[s.k], s.L.length + '') + '</b></span>'; }).join('') + '</div>', 'w2') +
      box('Claims in process', 'Pending value = verified amount, else the claimed amount', '<div class="rc-alerts">' +
        ['H', 'A', 'F', 'E'].map(function (k) { var X = pend.filter(function (c) { return c.st === k; }); return tile('c', X, 'Pending — ' + STG[k], STG[k], X.length + '', psub(X), k === 'F' && X.length ? 'amb' : ''); }).join('') + '</div>' +
        '<div class="rc-sub" style="margin-top:14px">Waiting in Finance — days since submission</div><div class="rc-alerts">' +
        FAG.map(function (g) { var X = inF.filter(function (c) { return c.fw !== null && c.fw >= g[2] && c.fw <= g[3]; }); return tile('c', X, 'In Finance ' + g[1], g[1], X.length + '', psub(X), g[0] === 'f4' && X.length ? 'red' : g[0] === 'f3' && X.length ? 'amb' : ''); }).join('') + '</div>' +
        (D.ready ? '<div class="rc-sub" style="margin-top:14px">By category</div><div class="rc-alerts">' + tyT('reimb') + tyT('settle') + '</div>' : ''), 'w3') + '</div>';

    /* 5. staff advances */
    if (D.ready) {
      var aS = function (k) { return A.filter(function (a) { return k.indexOf(a.st) >= 0; }); };
      var paid = aS(['issued', 'partial', 'refund', 'settled', 'refunded']), part = aS(['partial']), refP = aS(['refund']), notP = aS(['requested', 'finance']);
      var ag = Object.keys(AGE).map(function (k) { return { k: k, L: aOpen.filter(function (a) { return a.age === k; }) }; });
      var oldest = aOpen.slice().sort(function (a, b) { return (b.days || 0) - (a.days || 0); }).slice(0, 5);
      h += '<div class="rc-row2">' + box('Staff advances', 'Position today (all years). Advances are not budget spending — only the verified expenses settled against them are.' + (D.advLink ? ' <a class="rc-a" href="' + esc(D.advLink) + '">Open Staff Advances</a>' : ''), '<div class="rc-alerts">' +
          tile('a', paid, 'Advances issued (paid)', 'Issued', big(S(paid, 'iss')), paid.length + ' advances') +
          tile('a', aOpen, 'Advances outstanding', 'Outstanding', big(S(aOpen, 'out')), aOpen.length + ' not cleared', S(aOpen, 'out') > 0 ? 'amb' : '') +
          tile('a', part, 'Partially settled advances', 'Partially settled', big(S(part, 'out')), part.length + ' · left to settle') +
          tile('a', refP, 'Refund pending', 'Refund pending', big(S(refP, 'out')), refP.length + ' · to be refunded', refP.length ? 'red' : '') +
          tile('a', aOver, 'Overdue advances', 'Overdue', aOver.length + '', big(S(aOver, 'out')) + ' · over ' + D.odDays + ' days', aOver.length ? 'red' : 'grn') +
          tile('a', notP, 'Advance requests not paid yet', 'Requested, not paid', notP.length + '', big(S(notP, 'rq')) + ' requested') + '</div>' +
          '<div class="rc-sub" style="margin-top:14px">Settled from advances ' + big(S(A, 'set')) + ' · refunded ' + big(S(A, 'ref')) + ' · verified expenses against advances ' + big(S(A, 've')) + '</div>', 'w3') +
        box('Advance aging', 'Outstanding by days since the advance was paid. Click a bar.', '<div class="rc-cv" style="height:170px"><canvas id="cv-ag"></canvas></div>' +
          '<div class="rc-sub" style="margin-top:10px">Oldest outstanding</div>' + (oldest.length ? oldest.map(function (a) { return '<div class="rc-li" data-act="open" data-r="' + regId('a', [a], 'Advance ' + (a.code || '#' + a.id)) + '"><span>' + esc(a.code || 'no code') + (a.n ? ' · ' + esc(a.n) : ' · ' + esc(a.d)) + '</span><span><b>' + full(a.out) + '</b> · ' + a.days + ' days</span></div>'; }).join('') : '<div class="rc-hint">No outstanding advance.</div>'), 'w2') + '</div>';
      REG.ag = ag;
    }

    /* 6. people and departments */
    var per = {}, dep = {};
    real.concat([]).forEach(function (c) { var k = c.n || '(no name)'; var p = per[k] || (per[k] = { n: k, d: c.d, C: [], P: [], E: [] }); if (c.st === 'P' && c.pa) p.C.push(c); else if (c.st !== 'P') p.E.push(c); p.P.push(c);
      var q = dep[c.d] || (dep[c.d] = { d: c.d, C: [], E: [], P: [], who: {} }); if (c.st === 'P' && c.pa) q.C.push(c); else if (c.st !== 'P') q.E.push(c); q.P.push(c); q.who[k] = 1; });
    var mon = function (L) { var o = {}; L.forEach(function (c) { if (c.pa) o[c.mk] = 1; }); return Object.keys(o).reduce(function (t, k) { return t + (k === 'L' ? 3 : 1); }, 0); };
    var PL = Object.keys(per).map(function (k) { var p = per[k]; p.cs = S(p.C, 'pa'); p.pe = S(p.E, 'val'); var mm = mon(p.C); p.avg = mm ? p.cs / mm : 0; p.ad = A.filter(function (a) { return a.n === p.n; }); p.ao = S(p.ad.filter(function (a) { return a.st === 'issued' || a.st === 'partial' || a.st === 'refund'; }), 'out'); return p; })
      .sort(function (a, b) { return b.cs - a.cs || b.pe - a.pe; });
    var DL = Object.keys(dep).map(function (k) { var q = dep[k]; q.cs = S(q.C, 'pa'); q.pe = S(q.E, 'val'); q.np = Object.keys(q.who).length; q.ao = S(aOpen.filter(function (a) { return a.d === q.d; }), 'out'); return q; }).sort(function (a, b) { return b.cs - a.cs; });
    var depT = '<table class="rc-t"><thead><tr><th>Department</th><th class="num">People</th><th class="num">Claims</th><th class="num">Consumed</th><th class="num">Pending</th><th class="num">Advances outstanding</th></tr></thead><tbody>' +
      DL.map(function (q) { return '<tr><td><b>' + esc(q.d) + '</b></td><td class="num">' + q.np + '</td><td class="num">' + cell('c', q.P, q.d + ' — all claims', q.P.length + '') + '</td><td class="num">' + cell('c', q.C, q.d + ' — consumed', full(q.cs)) + '</td><td class="num">' + pcell(q.E, q.d + ' — pending') + '</td><td class="num">' + cell('a', aOpen.filter(function (a) { return a.d === q.d; }), q.d + ' — advances outstanding', full(q.ao)) + '</td></tr>'; }).join('') +
      (DL.length ? '' : '<tr><td colspan="6" class="rc-z">No claims.</td></tr>') + '</tbody></table>' + (opn.length ? '<div class="rc-hint">Jul–Sep opening (' + big(S(opn, 'pa')) + ') is head-wise, not person-wise, so it is not in this table.</div>' : '');
    if (D.mgmt) h += box('Department-wise', 'Totals only.', depT);
    else {
      var top = PL.filter(function (p) { return p.cs > 0; }).slice(0, 10);
      h += '<div class="rc-row2">' + box('Top 10 people by spending', 'Consumed (paid claims) this year. Click a bar.', '<div class="rc-cv" style="height:' + Math.max(160, top.length * 30 + 40) + 'px"><canvas id="cv-pp"></canvas></div>', 'w2') + box('Department-wise', '', depT, 'w3') + '</div>';
      REG.top = top;
      h += box('Every person', PL.length + ' people with claims this year. Click a number to see the claims.', '<input type="search" class="rc-search" id="rc-pq" placeholder="Search a name…" value="' + esc(st.pq || '') + '"><div class="rc-scroll"><table class="rc-t" id="rc-pt"><thead><tr><th>Name</th><th>Department</th><th class="num">Claims</th><th class="num">Consumed</th><th class="num">Monthly average</th><th class="num">Pending</th><th class="num">Advance outstanding</th></tr></thead><tbody>' +
        PL.map(function (p) { return '<tr data-name="' + esc(p.n.toLowerCase()) + '"><td><b>' + esc(p.n) + '</b></td><td>' + esc(p.d) + '</td><td class="num">' + cell('c', p.P, p.n + ' — all claims', p.P.length + '') + '</td><td class="num">' + cell('c', p.C, p.n + ' — consumed', full(p.cs)) + '</td><td class="num">' + (p.avg ? full(p.avg) : '<span class="rc-z">—</span>') + '</td><td class="num">' + pcell(p.E, p.n + ' — pending') + '</td><td class="num">' + cell('a', p.ad, p.n + ' — advances', full(p.ao)) + '</td></tr>'; }).join('') +
        (PL.length ? '' : '<tr><td colspan="7" class="rc-z">No claims.</td></tr>') + '</tbody></table></div>');
    }
    h += '<div class="rc-foot">Consumed = verified amount of claims once paid (a settlement with nothing to pay counts on its settled date) + the Jul–Sep opening per head (Paid till Sep). Pending = claims entered but not paid (verified amount, else the claimed amount). ' +
      'Advances are money given before spending; they are never counted as budget spending. Overdue advance = outstanding for more than ' + D.odDays + ' days since paid. Finance waiting days are calendar days since submission in Finance.</div>';
    main.innerHTML = h;

    /* charts */
    chart('cv-hd', { type: 'bar', data: { labels: HR.map(function (r) { return r.n.length > 34 ? r.n.slice(0, 33) + '…' : r.n; }), datasets: [
        { label: 'Budget', data: HR.map(function (r) { return r.b; }), backgroundColor: '#DCE3DF', stack: 'b', barPercentage: 0.9 },
        { label: 'Consumed', data: HR.map(function (r) { return r.cs; }), backgroundColor: '#088C45', stack: 'c', barPercentage: 0.9 },
        { label: 'Pending', data: HR.map(function (r) { return r.pe; }), backgroundColor: '#F2A93B', stack: 'c', barPercentage: 0.9 }] },
      options: { indexAxis: 'y', plugins: { tooltip: money }, scales: { x: { stacked: true, ticks: { callback: tick } }, y: { stacked: true } } } },
      function (e) { var r = HR[e.index]; return e.datasetIndex === 2 ? regId('c', r.pp, r.n + ' — pending claims') : e.datasetIndex === 1 ? regId('c', r.cc, r.n + ' — consumed') : regId('c', r.cc.concat(r.pp), r.n + ' — all claims'); });
    chart('cv-bu', { type: 'doughnut', data: { labels: ['Consumed', 'Pending', 'Balance'], datasets: [{ data: [CONS, PEN, Math.max(0, B - CONS - PEN)], backgroundColor: ['#088C45', '#F2A93B', '#DCE3DF'], borderWidth: 0 }] },
      options: { cutout: '70%', plugins: { tooltip: { callbacks: { label: function (x) { return ' ' + x.label + ': Rs ' + full(x.raw); } } } } } },
      function (e) { return e.index === 0 ? regId('c', cons, 'Consumed — all heads') : e.index === 1 ? regId('c', pend, 'Pending claims') : null; });
    var mds = HR.map(function (r, i) { return { type: 'bar', label: r.n, data: MK.map(function (k) { return S(cell2(k[0], r.n), 'pa'); }), backgroundColor: PAL[i % PAL.length], stack: 's', yAxisID: 'y', order: 2 }; });
    mds.push({ type: 'line', label: 'Running total', data: cumL.map(function (v, i) { return i <= lastI ? v : null; }), borderColor: '#26302B', backgroundColor: '#26302B', borderWidth: 2, pointRadius: 3, yAxisID: 'y1', order: 1 });
    mds.push({ type: 'line', label: 'Budget', data: MK.map(function () { return B; }), borderColor: '#C0392B', borderDash: [6, 4], borderWidth: 1.5, pointRadius: 0, yAxisID: 'y1', order: 0 });
    chart('cv-mo', { type: 'bar', data: { labels: MK.map(function (k) { return k[1]; }), datasets: mds },
      options: { plugins: { tooltip: money }, scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { callback: tick }, title: { display: true, text: 'Month (Rs)' } }, y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: { callback: tick }, title: { display: true, text: 'Running total (Rs)' } } } } },
      function (e) { if (e.datasetIndex >= HR.length) { var L = cons.filter(function (c) { var i = MK.findIndex(function (k) { return k[0] === c.mk; }); return i >= 0 && i <= e.index; }); return regId('c', L, 'Consumed up to ' + MK[e.index][1]); } var hd = HR[e.datasetIndex].n; return regId('c', cell2(MK[e.index][0], hd), hd + ' — ' + MK[e.index][1]); });
    chart('cv-st', { type: 'doughnut', data: { labels: stg.map(function (s) { return STG[s.k]; }), datasets: [{ data: stg.map(function (s) { return s.L.length; }), backgroundColor: stg.map(function (s) { return STC[s.k]; }), borderWidth: 0 }] }, options: { cutout: '68%' } },
      function (e) { var s = stg[e.index]; return regId('c', s.L, 'Claims — ' + STG[s.k]); });
    if (D.ready && REG.ag) { var AGL = REG.ag;
      chart('cv-ag', { type: 'bar', data: { labels: AGL.map(function (x) { return AGE[x.k]; }), datasets: [{ label: 'Outstanding', data: AGL.map(function (x) { return S(x.L, 'out'); }), backgroundColor: AGL.map(function (x) { return AGC[x.k]; }) }] },
        options: { plugins: { tooltip: money }, scales: { y: { beginAtZero: true, ticks: { callback: tick } } } } }, function (e) { var x = AGL[e.index]; return regId('a', x.L, 'Advances outstanding ' + AGE[x.k]); }); }
    if (REG.top) { var TP = REG.top;
      chart('cv-pp', { type: 'bar', data: { labels: TP.map(function (p) { return p.n; }), datasets: [{ label: 'Consumed', data: TP.map(function (p) { return p.cs; }), backgroundColor: '#1D6D52' }] },
        options: { indexAxis: 'y', plugins: { tooltip: money }, scales: { x: { ticks: { callback: tick } } } } }, function (e) { var p = TP[e.index]; return regId('c', p.C, p.n + ' — consumed'); }); }
    var pq = document.getElementById('rc-pq'); if (pq) { var fl = function () { var q = pq.value.toLowerCase().trim(); st.pq = pq.value; document.querySelectorAll('#rc-pt tbody tr').forEach(function (tr) { var n = tr.getAttribute('data-name'); tr.style.display = !q || (n && n.indexOf(q) >= 0) ? '' : 'none'; }); }; pq.addEventListener('input', fl); fl(); }
  }

  /* ---------- drill-down ---------- */
  var match = function (x, q) { return !q || [x.n, x.d, x.h, x.e, x.code, x.adv, x.ds].join(' ').toLowerCase().indexOf(q) >= 0; };
  function listC(L) {
    var q = st.q.toLowerCase().trim(), R = L.filter(function (c) { return match(c, q); });
    return '<table class="rc-l"><thead><tr><th>Ref</th>' + (D.mgmt ? '' : '<th>Name</th>') + '<th>Department</th><th>Budget head</th><th>Month</th><th>Category</th><th class="num">Claimed</th><th class="num">Verified</th><th class="num">Advance adjusted</th><th>Stage</th><th>HO received</th><th>To Finance</th><th>Paid / settled</th><th class="num">Consumed</th></tr></thead><tbody>' +
      R.map(function (c) { var mo = c.op ? 'Jul–Sep (opening)' : c.lp ? 'Jul–Sep' : MN[+c.m.slice(5, 7) - 1] + '-' + c.m.slice(2, 4);
        return '<tr' + (c.l ? ' class="rc-row" data-act="go" data-v="' + esc(c.l) + '"' : '') + '><td style="font-family:monospace">' + esc(c.op ? '—' : (c.e || '#' + c.id)) + '</td>' + (D.mgmt ? '' : '<td>' + (c.op ? '<i>' + esc(c.n) + '</i>' : esc(c.n || '(no name)')) + '</td>') + '<td>' + esc(c.d) + '</td><td>' + esc(c.h) + '</td><td>' + mo + '</td>' +
          '<td>' + esc(c.op ? 'Opening' : (TYL[c.ty] || '') + (c.adv ? ' · ' + c.adv : '')) + '</td><td class="num">' + full(c.ca) + '</td><td class="num">' + full(c.a) + '</td><td class="num">' + (c.aj ? full(c.aj) : '') + '</td><td>' + STG[c.st] + '</td><td>' + dmy(c.hr) + '</td><td>' + dmy(c.sb) + '</td><td>' + dmy(c.pd) + '</td><td class="num"><b>' + (c.st === 'P' ? full(c.pa) : '') + '</b></td></tr>'; }).join('') +
      (R.length ? '' : '<tr><td colspan="14" style="color:#5E6A64">Nothing to show.</td></tr>') + '</tbody></table>';
  }
  function listA(L) {
    var q = st.q.toLowerCase().trim(), R = L.filter(function (a) { return match(a, q); });
    return '<table class="rc-l"><thead><tr><th>Advance Code</th>' + (D.mgmt ? '' : '<th>Name</th>') + '<th>Department</th><th>Expected head</th><th>Paid on</th><th class="num">Issued</th><th class="num">Settled</th><th class="num">Refunded</th><th class="num">Outstanding</th><th>Status</th><th class="num">Days</th></tr></thead><tbody>' +
      R.map(function (a) { return '<tr' + (a.l ? ' class="rc-row" data-act="go" data-v="' + esc(a.l) + '"' : '') + '><td style="font-family:monospace">' + esc(a.code || 'no code yet') + '</td>' + (D.mgmt ? '' : '<td>' + esc(a.n) + '</td>') + '<td>' + esc(a.d) + '</td><td>' + esc(a.h) + '</td><td>' + dmy(a.pd) + '</td><td class="num">' + full(a.iss) + '</td><td class="num">' + full(a.set) + '</td><td class="num">' + full(a.ref) + '</td><td class="num"><b>' + full(a.out) + '</b></td><td>' + esc(D.advSt[a.st] || a.st) + '</td><td class="num">' + (a.days === null ? '' : a.days) + '</td></tr>'; }).join('') +
      (R.length ? '' : '<tr><td colspan="11" style="color:#5E6A64">Nothing to show.</td></tr>') + '</tbody></table>';
  }
  function renderDrill() {
    if (st.r === null) { dr.classList.remove('open'); dr.innerHTML = ''; document.body.style.overflow = ''; return; }
    document.body.style.overflow = 'hidden';
    var R = REG[st.r], isA = R.kind === 'a', n = R.L.length, amt = isA ? S(R.L, function (a) { return a.st === 'requested' || a.st === 'finance' ? a.rq : a.out || a.iss; }) : S(R.L, 'amt');
    dr.innerHTML = '<button type="button" aria-label="Close" data-act="close" style="flex:1 1 30px;background:transparent;border:0;cursor:pointer"></button><div class="rc-side"><div class="rc-dh"><div>' +
      '<div style="font-size:12px;color:#5E6A64">Departmental OPEX · FY ' + esc(F.fy) + '</div><h2 style="margin:2px 0 0;font-size:19px;font-weight:600">' + esc(R.title) + '</h2>' +
      '<div style="font-size:14px;margin-top:4px"><b>' + n.toLocaleString('en-US') + (isA ? (n === 1 ? ' advance' : ' advances') : (n === 1 ? ' entry' : ' entries')) + '</b> · <b>' + big(amt) + '</b> <span style="color:#5E6A64">' + (isA ? 'outstanding (issued when cleared, requested when not paid)' : 'consumed for paid, pending value for the rest') + '</span></div></div>' +
      '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' + (D.admin ? '<button type="button" class="rc-btn" data-act="csv">Download list (Excel CSV)</button>' : '') + '<button type="button" class="rc-btn pri" data-act="close">Close</button></div></div><div class="rc-db">' +
      '<div style="padding:10px 20px;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><input id="rc-q" type="search" placeholder="Search name, head, department, ref…" value="' + esc(st.q) + '" style="flex:1 1 280px;max-width:420px;border:1px solid #D5DDD8;border-radius:8px;padding:8px 10px">' +
      (D.mgmt ? '' : '<span style="font-size:12.5px;color:#5E6A64">Click a row to open it in the ERP.</span>') + '</div><div id="rc-list" style="padding:0 20px 20px">' + (isA ? listA(R.L) : listC(R.L)) + '</div></div></div>';
    dr.classList.add('open');
    var q = document.getElementById('rc-q'); q.addEventListener('input', function () { st.q = q.value; document.getElementById('rc-list').innerHTML = isA ? listA(R.L) : listC(R.L); });
  }
  function csv() {
    var R = REG[st.r]; if (!R) return; var c = function (v) { v = String(v === null || v === undefined ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }, out;
    if (R.kind === 'a') { out = [['Advance Code', 'Name', 'Department', 'Expected head', 'Paid on', 'Issued', 'Settled', 'Refunded', 'Outstanding', 'Status', 'Days'].join(',')];
      R.L.forEach(function (a) { out.push([a.code, a.n, a.d, a.h, a.pd, a.iss, a.set, a.ref, a.out, D.advSt[a.st] || a.st, a.days].map(c).join(',')); }); }
    else { out = [['Ref', 'Name', 'Department', 'Budget head', 'Month', 'Category', 'Advance', 'Claimed', 'Verified', 'Advance adjusted', 'Stage', 'HO received', 'To Finance', 'Paid / settled', 'Consumed'].join(',')];
      R.L.forEach(function (x) { out.push([x.op ? 'Opening' : x.e, x.n, x.d, x.h, x.op || x.lp ? 'Jul-Sep' : x.m, x.op ? '' : TYL[x.ty], x.adv, x.ca, x.a, x.aj, STG[x.st], x.hr, x.sb, x.pd, x.st === 'P' ? x.pa : ''].map(c).join(',')); }); }
    var blob = new Blob(['﻿' + out.join('\r\n')], { type: 'text/csv;charset=utf-8' }), a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = 'opex-' + R.title.replace(/[^a-z0-9]+/gi, '-').toLowerCase().slice(0, 50) + '-' + D.today + '.csv'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  /* ---------- events ---------- */
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-act]'); if (!t) return;
    var a = t.getAttribute('data-act');
    if (a === 'open') { st.r = +t.getAttribute('data-r'); st.q = ''; renderDrill(); }
    else if (a === 'go') { var u = t.getAttribute('data-v'); if (u) window.location.href = u; }
    else if (a === 'close') { st.r = null; renderDrill(); }
    else if (a === 'csv') csv();
    else if (a === 'reset') { F = F0(); renderFilters(); render(); }
  });
  fEl.addEventListener('change', function (e) { var k = e.target.getAttribute('data-f'); if (!k) return; F[k] = e.target.value; if (k === 'fy') { F.h = ''; renderFilters(); } render(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && st.r !== null) { st.r = null; renderDrill(); } });
  renderFilters();
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();   // Chart.js loads at the end of the page
})();
