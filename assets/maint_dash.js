/* School Building R&M Dashboard (v2.66.0) — read-only. Every number is built from the project list the page sends, so a number and the list behind it always agree.
 * Completion aging is in CALENDAR days (weekends and holidays counted) from the committed completion date on the LOA letter. */
(function () {
  'use strict';
  var el = document.getElementById('rc-data'); if (!el) return;
  var D = JSON.parse(el.textContent);
  var root = document.getElementById('rc'), main = document.getElementById('rc-main'), fEl = document.getElementById('rc-f'), dr = document.getElementById('rc-dr');

  /* ---------- helpers ---------- */
  var dn = function (s) { return s ? Math.round(Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5) : null; };
  var iso = function (n) { return new Date(n * 864e5).toISOString().slice(0, 10); };
  var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var big = function (v) { var a = Math.abs(v); return 'Rs ' + (a >= 1e9 ? (v / 1e9).toFixed(2) + 'bn' : a >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : Math.round(v).toLocaleString('en-US')); };
  var full = function (v) { return Math.round(v).toLocaleString('en-US'); };
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var dmy = function (n) { if (n === null || n === undefined) return '—'; var s = iso(n); return s.slice(8) + '-' + MN[+s.slice(5, 7) - 1] + '-' + s.slice(2, 4); };
  var S = function (L, k) { var t = 0; for (var i = 0; i < L.length; i++) t += +L[i][k] || 0; return t; };
  var days = function (n) { return n + (n === 1 ? ' day' : ' days'); };
  var T = dn(D.today), GR = 14;   // final bill may reach Engineering up to 14 days after the committed completion date and still count on time
  var STL = { 'Closed': 'Completed', 'In Progress': 'In Progress', 'Awarded': 'Awarded – no bill', 'On Hold': 'On Hold', 'Not Awarded': 'Not Awarded', 'Cancelled': 'Cancelled' };
  var STG = { S: 'At site', H: 'At HO', A: 'With Accounts', F: 'In Finance', P: 'Paid' };
  var ckey = function (s) { return String(s || '').toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9]+/g, '').replace(/(pvt|private|ltd|limited|smc)+$/, ''); };
  var nIds = function (s) { return String(s || '').split(/[,&\/;\s]+/).filter(function (x) { return x.trim() !== ''; }).length; };

  /* ---------- the projects ---------- */
  var ALL = D.p.map(function (x, i) {
    var p = x; p.i = i; p.ldn = dn(x.ld); p.cdn = dn(x.cd); p.finn = dn(x.fin);
    x.b.forEach(function (b) { b.net = b.a - (b.od || 0); });   // amount after the OFM recovered from it (no double count with the supplier's OFM bill)
    p.rec = S(x.b, 'net'); p.paid = S(x.b.filter(function (b) { return b.p; }), 'net'); p.out = p.rec - p.paid; p.nb = x.b.length;
    p.unb = Math.max(0, p.aw - p.rec);                    // awarded but not yet billed (contract commitment, not a bill)
    p.done = x.st === 'Closed'; p.live = x.st === 'Awarded' || x.st === 'In Progress';
    p.ck = ckey(x.c) || '_none'; p.units = x.un || nIds(x.u) || 1;
    // completion aging (calendar days)
    p.left = p.cdn !== null ? p.cdn - T : null;
    if (!p.done && !p.live) p.ag = 'na';
    else if (p.cdn === null) p.ag = 'nodate';
    else if (p.done) p.ag = p.finn === null ? 'donend' : (p.finn <= p.cdn + GR ? 'ontime' : 'late');
    else if (p.left < -GR) { var o = -p.left - GR; p.ag = o <= 7 ? 'o1' : o <= 15 ? 'o2' : o <= 30 ? 'o3' : 'o4'; }
    else if (p.left < 0) p.ag = 'grace';
    else p.ag = p.left <= 7 ? 'due7' : p.left <= 30 ? 'soon' : 'track';
    p.over = p.left !== null && p.left < -GR && !p.done && p.live ? -p.left - GR : 0;   // days past the 14-day final-bill window
    p.late = p.done && p.finn !== null && p.cdn !== null && p.finn > p.cdn + GR ? p.finn - p.cdn - GR : 0;
    // bill position
    p.bc = x.st === 'Awarded' ? 'nobill' : p.nb === 0 ? 'none' : p.paid <= 0 ? 'unpaid' : p.out > 0.5 ? 'part' : 'full';   // no bill = same projects as the status card
    return p;
  });
  var AGN = { track: 'On track (31+ days left)', soon: 'Approaching (8–30 days left)', due7: 'Due within 7 days', grace: 'Date passed — within 14-day bill window', o1: 'Overdue 1–7 days', o2: 'Overdue 8–15 days', o3: 'Overdue 16–30 days', o4: 'Overdue 30+ days',
    ontime: 'Completed on time', late: 'Completed late', donend: 'Completed (no final-bill date)', nodate: 'No completion date (no LOA date)', na: 'On Hold / not awarded' };
  var AGC = { track: '#2E9E5B', soon: '#9CCB5B', due7: '#F2A93B', grace: '#F6C26B', o1: '#F08A6C', o2: '#E2613F', o3: '#C8402A', o4: '#8E1F12', ontime: '#088C45', late: '#C0392B', donend: '#9AA5A0', nodate: '#C9D2CD', na: '#DADFDC' };

  /* ---------- filters ---------- */
  var F = { fy: D.fy, rg: '', g: '', cat: '', c: '', st: '', ofm: '', ld0: '', ld1: '', cd0: '', cd1: '' };
  function inFy(p) { return !F.fy || p.fy === F.fy; }
  function pass(p) {
    if (!inFy(p)) return false;
    if (F.rg && p.rg !== F.rg) return false; if (F.g && p.g !== F.g) return false; if (F.cat && p.cat !== F.cat) return false;
    if (F.c && p.ck !== F.c) return false; if (F.st && p.st !== F.st) return false;
    if (F.ofm === 'y' && !p.ofm) return false; if (F.ofm === 'n' && p.ofm) return false;
    if (F.ld0 && (p.ldn === null || p.ldn < dn(F.ld0))) return false; if (F.ld1 && (p.ldn === null || p.ldn > dn(F.ld1))) return false;
    if (F.cd0 && (p.cdn === null || p.cdn < dn(F.cd0))) return false; if (F.cd1 && (p.cdn === null || p.cdn > dn(F.cd1))) return false;
    return true;
  }
  function renderFilters() {
    var Y = ALL.filter(inFy), uniq = function (f) { var o = {}; Y.forEach(function (p) { var v = f(p); if (v[0] !== '') o[v[0]] = v[1]; }); return Object.keys(o).sort(function (a, b) { return o[a].localeCompare(o[b]); }).map(function (k) { return [k, o[k]]; }); };
    var sel = function (k, lab, opts, all) { return '<label>' + lab + '<select data-f="' + k + '"><option value="">' + (all || 'All') + '</option>' + opts.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (F[k] === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select></label>'; };
    var dt = function (k, lab) { return '<label>' + lab + '<input type="date" data-f="' + k + '" value="' + esc(F[k]) + '"></label>'; };
    fEl.innerHTML = '<label>Financial Year<select data-f="fy">' + D.fys.map(function (y) { return '<option' + (y === F.fy ? ' selected' : '') + '>' + esc(y) + '</option>'; }).join('') + '</select></label>' +
      sel('rg', 'Region', uniq(function (p) { return [p.rg, p.rg]; })) + sel('g', 'Budget group', [['Engineering', 'Engineering'], ['Regional', 'Regional']]) +
      (D.mgmt ? '' : sel('c', 'Contractor', uniq(function (p) { return [p.c ? p.ck : '', p.c]; }))) +
      sel('st', 'Project status', Object.keys(STL).map(function (k) { return [k, STL[k]]; })) +
      (st && st.more ? sel('cat', 'Project type (budget head)', uniq(function (p) { return [p.cat, p.cat]; })) + sel('ofm', 'OFM', [['y', 'OFM projects'], ['n', 'Non-OFM']]) +
        dt('ld0', 'LOA date from') + dt('ld1', 'LOA date to') + dt('cd0', 'Completion from') + dt('cd1', 'Completion to') : '') +
      '<button type="button" class="rc-fbtn" data-act="more">' + (st && st.more ? 'Fewer filters' : 'More filters' + (F.cat || F.ofm || F.ld0 || F.ld1 || F.cd0 || F.cd1 ? ' (on)' : '')) + '</button>' +
      '<button type="button" class="rc-fbtn" data-act="reset">Clear</button>';
  }

  /* ---------- drill-down registry: every clickable number keeps its own list ---------- */
  var REG = [];
  var reg = function (kind, L, title) { REG.push({ kind: kind, L: L, title: title }); return ' data-act="open" data-r="' + (REG.length - 1) + '"'; };
  var billsOf = function (L, f) { var o = []; L.forEach(function (p) { p.b.forEach(function (b) { if (!f || f(b)) o.push({ b: b, p: p }); }); }); return o; };

  function card(kind, L, title, label, n, amt, note, tone) {
    return '<button type="button" class="rc-card rc-click' + (tone ? ' ' + tone : '') + '"' + reg(kind, L, title) + '><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="a">' + esc(amt) + '</span><span class="f">' + esc(note || '') + '</span></button>';
  }
  function plainCard(label, n, amt, note) { return '<div class="rc-card"><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="a">' + esc(amt) + '</span><span class="f">' + note + '</span></div>'; }
  var cnt = function (L) { return L.length.toLocaleString('en-US'); };

  /* ---------- main page (v2.66.0 layout: headline, budget, status, aging, regions, alerts, contractors, money, payments) ---------- */
  var CH = [];
  function chart(id, cfg, regIds) {
    var c = document.getElementById(id); if (!c || typeof Chart === 'undefined') return;
    cfg.options = cfg.options || {}; cfg.options.responsive = true; cfg.options.maintainAspectRatio = false;
    cfg.options.plugins = Object.assign({ legend: { display: false } }, cfg.options.plugins || {});
    if (regIds) { cfg.options.onClick = function (e, els) { if (!els.length) return; var r = regIds(els[0]); if (r === null || r === undefined) return; st.r = r; st.proj = null; st.q = ''; renderDrill(); };
      cfg.options.onHover = function (e, els) { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; }; }
    CH.push(new Chart(c, cfg));
  }
  var regId = function (kind, L, title, extra) { REG.push(Object.assign({ kind: kind, L: L, title: title }, extra || {})); return REG.length - 1; };
  var tile = function (kind, L, title, label, n, sub, tone, extra) {
    return '<button type="button" class="rc-kpi rc-click' + (tone ? ' ' + tone : '') + '" data-act="open" data-r="' + regId(kind, L, title, extra) + '"><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="s">' + esc(sub || '') + '</span></button>';
  };
  var ptile = function (label, n, sub, tone) { return '<div class="rc-kpi' + (tone ? ' ' + tone : '') + '"><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="s">' + sub + '</span></div>'; };
  var box = function (title, sub, body, cls) { return '<section class="rc-box' + (cls ? ' ' + cls : '') + '"><div class="rc-bh"><span>' + title + '</span>' + (sub ? '<small>' + sub + '</small>' : '') + '</div>' + body + '</section>'; };
  var M = function (v) { return (v / 1e6).toFixed(1) + 'M'; };

  function render() {
    REG = []; CH.forEach(function (c) { c.destroy(); }); CH = [];
    var L = ALL.filter(pass), Y = ALL.filter(function (p) { return inFy(p) && (!F.g || p.g === F.g); });
    var bud = D.bud[F.fy] || { eng: 0, reg: 0, rev: false }, bE = F.g === 'Regional' ? 0 : bud.eng, bR = F.g === 'Engineering' ? 0 : bud.reg, B = bE + bR, LEy = S(Y, 'le');
    var other = F.rg || F.cat || F.c || F.st || F.ofm || F.ld0 || F.ld1 || F.cd0 || F.cd1;
    var aw = L.filter(function (p) { return p.aw > 0; }), paidB = billsOf(L, function (b) { return b.p; }), outB = billsOf(L, function (b) { return !b.p; });
    var done = L.filter(function (p) { return p.done; }), prog = L.filter(function (p) { return p.st === 'In Progress'; }), nob = L.filter(function (p) { return p.st === 'Awarded'; }),
      pfin = L.filter(function (p) { return p.nb > 0 && !p.done; }), hold = L.filter(function (p) { return !p.done && !p.live; }), live = L.filter(function (p) { return p.live; });
    var AG = {}; Object.keys(AGN).forEach(function (k) { AG[k] = L.filter(function (p) { return p.ag === k; }); });
    var od = AG.o1.concat(AG.o2, AG.o3, AG.o4).sort(function (a, b) { return b.over - a.over || b.aw - a.aw; }), d7 = AG.due7.slice().sort(function (a, b) { return a.left - b.left; });
    var h = '';

    /* 1. headline */
    h += '<div class="rc-hero">' +
      ptile('Approved budget', big(B), (F.g || 'Engineering + Regional') + (bud.rev ? ' · revised' : '')) +
      tile('p', Y, 'Latest Estimate — projects of FY ' + F.fy, 'Latest Estimate (L.E)', big(LEy), (B ? Math.round(LEy / B * 100) : 0) + '% of budget used', 'blu') +
      tile('p', aw, 'Awarded projects', 'Awarded', big(S(aw, 'aw')), aw.length + ' projects') +
      tile('b', paidB, 'Paid bills', 'Paid', big(S(L, 'paid')), paidB.length + ' bills paid', 'grn') +
      tile('b', outB, 'Outstanding bills (received, not paid)', 'Outstanding bills', big(S(L, 'out')), outB.length + ' bills not paid', S(L, 'out') > 0 ? 'amb' : '') +
      ptile('Remaining budget', big(B - LEy), 'budget − L.E', B - LEy < 0 ? 'red' : 'grn') + '</div>' +
      (other ? '<div class="rc-hint">Budget, L.E and remaining are year totals' + (F.g ? ' for ' + esc(F.g) : '') + '; the other figures follow the filters.</div>' : '');

    /* 2. budget — Engineering vs Regional */
    var grpRow = function (g, b) { var X = Y.filter(function (p) { return p.g === g; }), le = S(X, 'le'), u = b ? Math.min(100, le / b * 100) : 0, col = u > 90 ? '#C0392B' : u > 70 ? '#E59B2B' : '#1D9E75';
      return '<tr class="rc-row" data-act="open" data-r="' + regId('p', X, g + ' budget — projects') + '"><td><b>' + g + '</b><div class="rc-meter"><i style="width:' + u.toFixed(1) + '%;background:' + col + '"></i></div><span class="rc-mini">' + Math.round(u) + '% used · ' + X.length + ' projects</span></td>' +
        '<td class="num">' + M(b) + '</td><td class="num">' + M(le) + '</td><td class="num">' + M(S(X, 'aw')) + '</td><td class="num">' + M(S(X, 'rec')) + '</td><td class="num">' + M(S(X, 'paid')) + '</td><td class="num" style="font-weight:700;color:' + (b - le < 0 ? '#B0281A' : '#0B6B37') + '">' + M(b - le) + '</td></tr>'; };
    h += '<div class="rc-row2">' + box('Budget — Engineering and Regional', 'Rs million · click a row for its projects · detail by head on the <a href="' + esc(D.le) + '">L.E page</a>',
      '<table class="rc-t"><thead><tr><th></th><th class="num">Budget</th><th class="num">L.E</th><th class="num">Awarded</th><th class="num">Billed</th><th class="num">Paid</th><th class="num">Remaining</th></tr></thead><tbody>' +
      (F.g !== 'Regional' ? grpRow('Engineering', bud.eng) : '') + (F.g !== 'Engineering' ? grpRow('Regional', bud.reg) : '') +
      '<tr class="tot"><td>Total</td><td class="num">' + M(B) + '</td><td class="num">' + M(LEy) + '</td><td class="num">' + M(S(Y, 'aw')) + '</td><td class="num">' + M(S(Y, 'rec')) + '</td><td class="num">' + M(S(Y, 'paid')) + '</td><td class="num">' + M(B - LEy) + '</td></tr></tbody></table>', 'w3') +
      box('Budget used', 'L.E against the approved budget', '<div class="rc-donut-wrap"><div class="rc-cv" style="height:170px"><canvas id="cv-bud" role="img" aria-label="Budget used donut"></canvas></div><div class="rc-dc"><b>' + (B ? Math.round(LEy / B * 100) : 0) + '%</b><span>used</span></div></div>' +
        '<div class="rc-legend"><span><i style="background:#1D6D52"></i>L.E ' + big(LEy) + '</span><span><i style="background:#DDE7E1"></i>Remaining ' + big(Math.max(0, B - LEy)) + '</span></div>', 'w2') + '</div>';

    /* 3. status + aging */
    var SK = [['nob', 'Awarded, no bill yet', nob, '#9AA5A0'], ['prog', 'In progress', prog, '#2E6F9E'], ['done', 'Completed', done, '#1D9E75'], ['hold', 'On hold / not awarded', hold, '#E59B2B']];
    var skR = SK.map(function (s) { return regId('p', s[2], s[1]); });
    var AK = ['track', 'soon', 'due7', 'grace', 'o1', 'o2', 'o3', 'o4'], AL = ['31+ days left', '8–30 days', '≤ 7 days', 'Bill window', '1–7 late', '8–15 late', '16–30 late', '30+ late'];
    var akR = AK.map(function (k) { return regId('p', AG[k], AGN[k]); });
    h += '<div class="rc-row2">' + box('Project status', L.length + ' projects · ' + S(L, 'units') + ' Unit IDs · click a slice',
      '<div class="rc-donut-wrap"><div class="rc-cv" style="height:190px"><canvas id="cv-st" role="img" aria-label="Project status donut"></canvas></div><div class="rc-dc"><b>' + L.length + '</b><span>projects</span></div></div>' +
      '<div class="rc-legend">' + SK.map(function (s, i) { return '<button type="button" class="rc-lg rc-click" data-act="open" data-r="' + skR[i] + '"><i style="background:' + s[3] + '"></i>' + s[1] + ' <b>' + s[2].length + '</b></button>'; }).join('') +
      '<button type="button" class="rc-lg rc-click" data-act="open" data-r="' + regId('p', pfin, 'Awaiting final bill') + '"><i style="background:#C8402A"></i>Awaiting final bill <b>' + pfin.length + '</b></button></div>', 'w2') +
      box('Completion aging — ongoing projects', 'calendar days from the LOA completion date · final bill may reach Engineering up to 14 days later · click a bar',
        '<div class="rc-cv" style="height:230px"><canvas id="cv-ag" role="img" aria-label="Completion aging bar chart"></canvas></div>' +
        '<div class="rc-strip">' + [['Completed on time', AG.ontime, '#088C45', 'final bill in Engineering by date + 14 days'], ['Completed late', AG.late, '#C0392B', AG.late.length ? 'up to ' + Math.max.apply(null, AG.late.map(function (p) { return p.late; })) + ' days late' : ''], ['No LOA date', AG.nodate, '#9AA5A0', 'no completion date']].map(function (x) {
          return '<button type="button" class="rc-lg rc-click" data-act="open" data-r="' + regId('p', x[1], x[0]) + '"><i style="background:' + x[2] + '"></i>' + x[0] + ' <b>' + x[1].length + '</b><span class="rc-mini">' + esc(x[3]) + '</span></button>'; }).join('') + '</div>', 'w3') + '</div>';

    /* 4. regions + alerts */
    var RG = {}; L.forEach(function (p) { var k = p.rg || '(Not set)'; (RG[k] = RG[k] || []).push(p); });
    var rks = Object.keys(RG).sort(function (a, b) { return S(RG[b], 'aw') - S(RG[a], 'aw'); });
    var cellBtn = function (X, title, tone) { return X.length ? '<button type="button" class="rc-cell' + (tone ? ' ' + tone : '') + '" data-act="open" data-r="' + regId('p', X, title) + '">' + X.length + '</button>' : '<span class="rc-z">0</span>'; };
    var mini = function (X, mode) { return X.slice(0, 5).map(function (p) { return '<div class="rc-li rc-click" data-act="proj" data-v="' + p.i + '"><span><b>' + esc(p.n) + '</b><span class="rc-mini">' + esc((p.rg || '—') + (D.mgmt ? '' : ' · ' + (p.c || '—'))) + '</span></span><span class="rc-tag ' + (mode === 'od' ? 'red' : 'amb') + '">' + (mode === 'od' ? p.over + 'd late' : p.left === 0 ? 'today' : p.left + 'd left') + '</span></div>'; }).join('') || '<div class="rc-mini" style="padding:8px 0">None.</div>'; };
    h += '<div class="rc-row2">' + box('By region', rks.length + ' regions · click a row or a number',
      '<div class="rc-scroll"><table class="rc-t"><thead><tr><th>Region</th><th class="num">Projects</th><th class="num">Awarded</th><th class="num">Paid</th><th class="num">Completed</th><th class="num">Due ≤ 7d</th><th class="num">Overdue</th></tr></thead><tbody>' +
      rks.map(function (k) { var X = RG[k]; return '<tr class="rc-row" data-act="open" data-r="' + regId('p', X, 'Region — ' + k) + '"><td><b>' + esc(k) + '</b></td><td class="num">' + X.length + '</td><td class="num">' + M(S(X, 'aw')) + '</td><td class="num">' + M(S(X, 'paid')) + '</td>' +
        '<td class="num">' + cellBtn(X.filter(function (p) { return p.done; }), k + ' · completed') + '</td><td class="num">' + cellBtn(X.filter(function (p) { return p.ag === 'due7'; }), k + ' · due within 7 days', 'amb') + '</td><td class="num">' + cellBtn(X.filter(function (p) { return p.over > 0; }), k + ' · overdue', 'red') + '</td></tr>'; }).join('') +
      '</tbody></table></div>', 'w3') +
      box('Alerts', 'click a tile or a project',
        '<div class="rc-alerts">' + tile('p', d7, 'Due within the next 7 days', 'Due in 7 days', String(d7.length), big(S(d7, 'aw')), 'amb') + tile('p', od, 'Overdue — past the date and the 14-day bill window', 'Overdue', String(od.length), big(S(od, 'aw')), od.length ? 'red' : '') +
        tile('p', AG.grace, 'Date passed — within the 14-day final-bill window', 'In bill window', String(AG.grace.length), 'date passed, < 14 days', '') + tile('p', pfin, 'Awaiting final bill', 'Awaiting final bill', String(pfin.length), big(S(pfin, 'aw')), '') + '</div>' +
        '<div class="rc-two-mini"><div><div class="rc-sub">Most overdue' + (od.length > 5 ? ' <button type="button" class="rc-link" data-act="open" data-r="' + regId('p', od, 'Overdue projects') + '">view all ' + od.length + '</button>' : '') + '</div>' + mini(od, 'od') + '</div>' +
        '<div><div class="rc-sub">Due soonest' + (d7.length > 5 ? ' <button type="button" class="rc-link" data-act="open" data-r="' + regId('p', d7, 'Due within 7 days') + '">view all ' + d7.length + '</button>' : '') + '</div>' + mini(d7, 'up') + '</div></div>', 'w2') + '</div>';

    /* 5. contractors */
    if (!D.mgmt) {
      var CG = {}; L.forEach(function (p) { (CG[p.ck] = CG[p.ck] || { n: p.c || '— (no contractor on the project)', L: [] }).L.push(p); });
      var CR = Object.keys(CG).map(function (k) { var X = CG[k].L, dn_ = X.filter(function (p) { return p.done; }), ot = X.filter(function (p) { return p.ag === 'ontime'; }), lt = X.filter(function (p) { return p.ag === 'late'; });
        return { k: k, n: CG[k].n, L: X, aw: X.filter(function (p) { return p.aw > 0; }), done: dn_, ot: ot, lt: lt, live: X.filter(function (p) { return p.live; }), od: X.filter(function (p) { return p.over > 0; }), d7: X.filter(function (p) { return p.ag === 'due7'; }),
          A: S(X, 'aw'), Bl: S(X, 'rec'), P: S(X, 'paid'), O: S(X, 'out'), pct: (ot.length + lt.length) ? Math.round(ot.length / (ot.length + lt.length) * 100) : null }; });
      var sk = st.csort || 'A';
      CR.sort(function (a, b) { var va = sk === 'n' ? a.n.toLowerCase() : sk === 'pct' ? (a.pct === null ? -1 : a.pct) : sk === 'od' ? a.od.length : sk === 'done' ? a.done.length : a[sk], vb = sk === 'n' ? b.n.toLowerCase() : sk === 'pct' ? (b.pct === null ? -1 : b.pct) : sk === 'od' ? b.od.length : sk === 'done' ? b.done.length : b[sk];
        return sk === 'n' ? (va < vb ? -1 : va > vb ? 1 : 0) : (vb - va) || (b.A - a.A); });
      var top = CR.slice().sort(function (a, b) { return b.A - a.A; }).slice(0, 10), topR = top.map(function (r) { return regId('c', r.L, r.n); });
      var th = function (k, l, num) { return '<th' + (num ? ' class="num"' : '') + '><button type="button" class="rc-sort' + (sk === k ? ' on' : '') + '" data-act="csort" data-v="' + k + '">' + l + (sk === k ? ' ▾' : '') + '</button></th>'; };
      h += box('Contractors — all ' + CR.length + ' · click a name for the full detail', 'on time = final bill received in Engineering by the LOA completion date + 14 days · click a heading to sort',
        '<div class="rc-row2" style="margin:0"><div class="w2"><div class="rc-sub">Top 10 by awarded value — paid · billed not paid · not yet billed</div><div class="rc-cv" style="height:300px"><canvas id="cv-con" role="img" aria-label="Top contractors by awarded value"></canvas></div></div>' +
        '<div class="w3"><input id="rc-cq" class="rc-search" type="search" placeholder="Search contractor…" value="' + esc(st.cq || '') + '"><div class="rc-scroll" style="max-height:330px"><table class="rc-t" id="rc-ct"><thead><tr>' + th('n', 'Contractor') + th('aw', 'Projects', 1) + th('A', 'Awarded (Rs)', 1) + th('done', 'Completed', 1) + th('pct', 'On time', 1) + th('od', 'Overdue', 1) + th('O', 'Outstanding', 1) + '</tr></thead><tbody>' +
        CR.map(function (r) { return '<tr class="rc-row" data-name="' + esc(r.n.toLowerCase()) + '" data-act="open" data-r="' + regId('c', r.L, r.n) + '"><td><b class="rc-a">' + esc(r.n) + '</b></td><td class="num">' + r.aw.length + '</td><td class="num">' + full(r.A) + '</td>' +
          '<td class="num">' + r.done.length + '</td><td class="num">' + (r.pct === null ? '<span class="rc-z">—</span>' : '<span class="rc-tag ' + (r.pct >= 80 ? 'grn' : r.pct >= 50 ? 'amb' : 'red') + '">' + r.ot.length + '/' + (r.ot.length + r.lt.length) + ' · ' + r.pct + '%</span>') + '</td>' +
          '<td class="num">' + (r.od.length ? '<span class="rc-tag red">' + r.od.length + '</span>' : '<span class="rc-z">0</span>') + '</td><td class="num"' + (r.O > 0 ? ' style="color:#B05E05;font-weight:600"' : '') + '>' + full(r.O) + '</td></tr>'; }).join('') +
        '</tbody></table></div></div></div>');
    }

    /* 6. money position + OFM */
    var pd = S(L, 'paid'), ou = S(L, 'out'), nbV = Math.max(0, S(L, 'aw') - S(L, 'rec')), tAw = S(L, 'aw') || 1;
    var mv = [['Paid', pd, '#1D9E75', 'b', paidB], ['Billed, not paid', ou, '#E59B2B', 'b', outB], ['Not yet billed (commitment)', nbV, '#C9D2CD', 'p', L.filter(function (p) { return p.aw > p.rec; })]];
    var OF = L.filter(function (p) { return p.of; }), oPend = OF.filter(function (p) { return p.of.st === 'pending' || p.of.st === 'short'; }), oNob = OF.filter(function (p) { return p.of.ss === 'nobill' && p.of.is > 0; });
    var sumO = function (X, k) { var t = 0; X.forEach(function (p) { t += p.of[k]; }); return t; };
    var otile = function (X, title, label, n, sub, tone, what, f) { return '<button type="button" class="rc-kpi rc-click' + (tone ? ' ' + tone : '') + '" data-act="open" data-r="' + regId('o', X, title, { what: what, amt: f }) + '"><span class="l">' + esc(label) + '</span><span class="n">' + esc(n) + '</span><span class="s">' + esc(sub) + '</span></button>'; };
    h += '<div class="rc-row2">' + box('Where the awarded value stands', big(S(L, 'aw')) + ' awarded · contract commitments and unpaid bills kept apart · click a part',
      '<div class="rc-bar">' + mv.map(function (s) { return s[1] > 0 ? '<button type="button" class="rc-seg" title="' + esc(s[0] + ': ' + big(s[1])) + '" data-act="open" data-r="' + regId(s[3], s[4], s[0]) + '" style="flex:' + s[1] + ' 1 0;background:' + s[2] + '"></button>' : ''; }).join('') + '</div>' +
      '<div class="rc-legend">' + mv.map(function (s) { return '<span><i style="background:' + s[2] + '"></i>' + s[0] + ' <b>' + big(s[1]) + '</b> (' + (s[1] / tAw * 100).toFixed(1) + '%)</span>'; }).join('') + '</div>' +
      '<div class="rc-alerts" style="margin-top:12px">' + tile('p', nob, 'Awarded — no bill received yet', 'No bill yet', String(nob.length), big(S(nob, 'aw')), '') + tile('p', L.filter(function (p) { return p.bc === 'unpaid'; }), 'Bill received — nothing paid yet', 'Billed, unpaid', String(L.filter(function (p) { return p.bc === 'unpaid'; }).length), big(S(L.filter(function (p) { return p.bc === 'unpaid'; }), 'out')), 'amb') +
      tile('p', L.filter(function (p) { return p.bc === 'part'; }), 'Partially paid', 'Partly paid', String(L.filter(function (p) { return p.bc === 'part'; }).length), big(S(L.filter(function (p) { return p.bc === 'part'; }), 'out')) + ' due', 'blu') + tile('p', L.filter(function (p) { return p.bc === 'full'; }), 'Fully paid', 'Fully paid', String(L.filter(function (p) { return p.bc === 'full'; }).length), big(S(L.filter(function (p) { return p.bc === 'full'; }), 'paid')), 'grn') + '</div>', 'w3') +
      box('OFM material', D.ofmlog ? '<a href="' + esc(D.ofmlog) + '">Open the OFM Log Book →</a>' : 'paid to supplier and recovered from contractors',
        D.ofmReady ? '<div class="rc-alerts">' + otile(OF, 'OFM jobs', 'OFM jobs', String(OF.length), big(sumO(OF, 'is')) + ' issued', '', 'issued value', function (p) { return p.of.is; }) +
          otile(OF.filter(function (p) { return p.of.sp > 0; }), 'Paid to OFM suppliers', 'Paid to supplier', big(sumO(OF, 'sp')), OF.filter(function (p) { return p.of.sp > 0; }).length + ' projects', 'grn', 'paid to supplier', function (p) { return p.of.sp; }) +
          otile(OF.filter(function (p) { return p.of.rc > 0; }), 'Recovered from contractor bills', 'Recovered', big(sumO(OF, 'rc')), OF.filter(function (p) { return p.of.rc > 0; }).length + ' projects', 'blu', 'recovered', function (p) { return p.of.rc; }) +
          otile(oPend, 'OFM recovery pending from contractor bills', 'Recovery pending', big(sumO(oPend, 'bl')), oPend.length + ' projects', oPend.length ? 'amb' : '', 'balance to recover', function (p) { return p.of.bl; }) +
          otile(oNob, 'OFM issued — supplier bill not in ERP', 'Supplier bill missing', String(oNob.length), big(sumO(oNob, 'is')) + ' issued', oNob.length ? 'amb' : '', 'issued value', function (p) { return p.of.is; }) +
          otile(OF.filter(function (p) { return p.of.st === 'short'; }), 'Final bill done — OFM not fully recovered', 'Final, not recovered', String(OF.filter(function (p) { return p.of.st === 'short'; }).length), big(sumO(OF.filter(function (p) { return p.of.st === 'short'; }), 'bl')), OF.filter(function (p) { return p.of.st === 'short'; }).length ? 'red' : '', 'not recovered', function (p) { return p.of.bl; }) + '</div>'
        : '<div class="rc-mini">Admin: run the database update (Settings) to switch on OFM.</div>', 'w2') + '</div>';

    /* 7. payments by month + bills by stage */
    var TY = [['running', 'Running', '#1D6D52'], ['final', 'Final', '#2E6F9E'], ['material', 'Material', '#9CCB5B'], ['ofm', 'OFM', '#E59B2B'], ['consultancy', 'Consultancy', '#8E7CC3'], ['solar_maint', 'Solar maint.', '#C9D2CD']];
    var allB = billsOf(L), y0 = +String(F.fy).slice(0, 4), months = [];
    for (var mi = 0; mi < 12; mi++) { var mm = (6 + mi) % 12 + 1, yy = y0 + (mi >= 6 ? 1 : 0), ym = yy + '-' + (mm < 10 ? '0' : '') + mm; if (ym > D.today.slice(0, 7)) break; months.push([ym, MN[mm - 1] + '-' + String(yy).slice(2)]); }
    var usedT = TY.filter(function (t) { return allB.some(function (x) { return x.b.k === t[0]; }); });
    var PM = months.map(function (m) { return usedT.map(function (t) { return allB.filter(function (x) { return x.b.p && x.b.p.slice(0, 7) === m[0] && x.b.k === t[0]; }); }); });
    var pmR = PM.map(function (row, i) { return row.map(function (X, j) { return regId('b', X, 'Paid in ' + months[i][1] + ' — ' + usedT[j][1] + ' bills'); }); });
    var cell = function (X, title) { var v = X.reduce(function (t, x) { return t + x.b.net; }, 0); return '<td class="num">' + (X.length ? '<button type="button" class="rc-cell" data-act="open" data-r="' + regId('b', X, title) + '">' + M(v) + '</button>' : '<span class="rc-z">—</span>') + '</td>'; };
    h += '<div class="rc-row2">' + box('Payments month by month — FY ' + esc(F.fy), 'Rs million, after OFM recovered · click a bar',
      '<div class="rc-cv" style="height:240px"><canvas id="cv-pay" role="img" aria-label="Payments by month"></canvas></div><div class="rc-legend">' + usedT.map(function (t) { return '<span><i style="background:' + t[2] + '"></i>' + t[1] + '</span>'; }).join('') + '</div>', 'w3') +
      box('Bills by stage and type', 'Rs million · click an amount',
        '<div class="rc-scroll"><table class="rc-t"><thead><tr><th>Stage</th>' + usedT.map(function (t) { return '<th class="num">' + t[1] + '</th>'; }).join('') + '<th class="num">Total</th></tr></thead><tbody>' +
        ['S', 'H', 'A', 'F', 'P'].map(function (sg) { var X = allB.filter(function (x) { return x.b.st === sg; }); return '<tr><td>' + STG[sg] + ' <span class="rc-mini">(' + X.length + ')</span></td>' + usedT.map(function (t) { return cell(X.filter(function (x) { return x.b.k === t[0]; }), STG[sg] + ' — ' + t[1] + ' bills'); }).join('') + cell(X, 'Bills — ' + STG[sg]) + '</tr>'; }).join('') +
        '</tbody></table></div>', 'w2') + '</div>';

    h += '<div class="rc-foot">School Building R&amp;M projects of the selected year, one per award. Completed = final bill with Accounts or paid. Committed completion date = the date on the LOA letter; aging counts every calendar day. ' +
      'On time = the final bill reached Engineering (HO receiving) within 14 days after that date. Bill amounts are after the OFM recovered from them. Nothing on this page can be changed.</div>';
    main.innerHTML = h;

    /* charts */
    chart('cv-bud', { type: 'doughnut', data: { labels: ['L.E', 'Remaining'], datasets: [{ data: [LEy, Math.max(0, B - LEy)], backgroundColor: [LEy > B ? '#C0392B' : '#1D6D52', '#DDE7E1'], borderWidth: 2 }] },
      options: { cutout: '72%', plugins: { tooltip: { callbacks: { label: function (c) { return c.label + ': ' + big(c.raw); } } } } } });
    chart('cv-st', { type: 'doughnut', data: { labels: SK.map(function (s) { return s[1]; }), datasets: [{ data: SK.map(function (s) { return s[2].length; }), backgroundColor: SK.map(function (s) { return s[3]; }), borderWidth: 2 }] }, options: { cutout: '64%' } }, function (e) { return skR[e.index]; });
    chart('cv-ag', { type: 'bar', data: { labels: AL, datasets: [{ data: AK.map(function (k) { return AG[k].length; }), backgroundColor: AK.map(function (k) { return AGC[k]; }), borderRadius: 4, maxBarThickness: 34 }] },
      options: { scales: { x: { grid: { display: false }, ticks: { autoSkip: false, font: { size: 11 } } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#E6ECE8' } } },
        plugins: { tooltip: { callbacks: { title: function (c) { return AGN[AK[c[0].dataIndex]]; }, label: function (c) { return c.raw + ' projects · ' + big(S(AG[AK[c.dataIndex]], 'aw')); } } } } } }, function (e) { return akR[e.index]; });
    if (!D.mgmt && document.getElementById('cv-con')) {
      chart('cv-con', { type: 'bar', data: { labels: top.map(function (r) { return r.n.length > 24 ? r.n.slice(0, 23) + '…' : r.n; }),
        datasets: [{ label: 'Paid', data: top.map(function (r) { return r.P / 1e6; }), backgroundColor: '#1D9E75' }, { label: 'Billed, not paid', data: top.map(function (r) { return r.O / 1e6; }), backgroundColor: '#E59B2B' },
          { label: 'Not yet billed', data: top.map(function (r) { return Math.max(0, r.A - r.Bl) / 1e6; }), backgroundColor: '#C9D2CD' }] },
        options: { indexAxis: 'y', scales: { x: { stacked: true, grid: { color: '#E6ECE8' }, ticks: { callback: function (v) { return v + 'M'; } } }, y: { stacked: true, grid: { display: false }, ticks: { font: { size: 11 } } } },
          plugins: { tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': Rs ' + c.raw.toFixed(1) + 'M'; } } } } } }, function (e) { return topR[e.index]; });
      var cq = document.getElementById('rc-cq'); if (cq) cq.addEventListener('input', function () { st.cq = cq.value; var q = cq.value.toLowerCase().trim(); document.querySelectorAll('#rc-ct tbody tr').forEach(function (tr) { tr.style.display = !q || tr.getAttribute('data-name').indexOf(q) >= 0 ? '' : 'none'; }); });
      if (st.cq) cq.dispatchEvent(new Event('input'));
    }
    chart('cv-pay', { type: 'bar', data: { labels: months.map(function (m) { return m[1]; }), datasets: usedT.map(function (t, j) { return { label: t[1], data: PM.map(function (row) { return row[j].reduce(function (s, x) { return s + x.b.net; }, 0) / 1e6; }), backgroundColor: t[2], borderRadius: 3, maxBarThickness: 40 }; }) },
      options: { scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, grid: { color: '#E6ECE8' }, ticks: { callback: function (v) { return v + 'M'; } } } },
        plugins: { tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': Rs ' + c.raw.toFixed(1) + 'M'; } } } } } }, function (e) { return pmR[e.index][e.datasetIndex]; });
  }

  /* contractor detail (drill kind 'c') */
  function contractorDetail(R) {
    var X = R.L, dn_ = X.filter(function (p) { return p.done; }), ot = X.filter(function (p) { return p.ag === 'ontime'; }), lt = X.filter(function (p) { return p.ag === 'late'; }), od = X.filter(function (p) { return p.over > 0; }), lv = X.filter(function (p) { return p.live; });
    var k = function (l, v, s, tone) { return '<div class="rc-kpi' + (tone ? ' ' + tone : '') + '"><span class="l">' + l + '</span><span class="n">' + v + '</span><span class="s">' + s + '</span></div>'; };
    var pct = (ot.length + lt.length) ? Math.round(ot.length / (ot.length + lt.length) * 100) + '%' : '—';
    var h = '<div style="padding:16px 20px"><div class="rc-hero" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">' +
      k('Awarded', big(S(X, 'aw')), X.filter(function (p) { return p.aw > 0; }).length + ' projects') + k('Completed', String(dn_.length), big(S(dn_, 'rec')) + ' actual', 'grn') +
      k('On time', pct, ot.length + ' on time · ' + lt.length + ' late', lt.length ? 'amb' : 'grn') + k('Ongoing', String(lv.length), X.filter(function (p) { return p.ag === 'due7'; }).length + ' due in 7 days', 'blu') +
      k('Overdue', String(od.length), od.length ? 'up to ' + Math.max.apply(null, od.map(function (p) { return p.over; })) + ' days' : 'none', od.length ? 'red' : '') +
      k('Billed / paid', big(S(X, 'rec')), big(S(X, 'paid')) + ' paid') + k('Outstanding', big(S(X, 'out')), 'bills not paid', S(X, 'out') > 0 ? 'amb' : '') + '</div>' +
      '<div class="rc-sub" style="margin:14px 0 6px">Projects of this contractor — click a row for the project</div></div>';
    var L = rowsP(X).slice().sort(function (a, b) { return (b.over - a.over) || ((a.left === null ? 1e9 : a.left) - (b.left === null ? 1e9 : b.left)); });
    h += '<table class="rc-l"><thead><tr><th>#</th><th>School / Campus</th><th>Unit ID</th><th>Region</th><th>Project type</th><th>LOA date</th><th>Completion date</th><th>Final bill in Engineering</th><th>Result</th><th class="num">Awarded</th><th class="num">Billed</th><th class="num">Paid</th><th class="num">Outstanding</th></tr></thead><tbody>' +
      L.map(function (p, i) { return '<tr class="rc-row" data-act="proj" data-v="' + p.i + '"><td style="color:#5E6A64">' + (i + 1) + '</td><td><b>' + esc(p.n) + '</b></td><td>' + esc(p.u || '—') + '</td><td>' + esc(p.rg || '—') + '</td><td>' + esc(p.cat) + '</td><td>' + dmy(p.ldn) + '</td><td>' + dmy(p.cdn) + '</td><td>' + dmy(p.finn) + '</td><td>' + agChip(p) + '</td>' +
        '<td class="num">' + full(p.aw) + '</td><td class="num">' + full(p.rec) + '</td><td class="num">' + full(p.paid) + '</td><td class="num" style="font-weight:600">' + full(p.out) + '</td></tr>'; }).join('') +
      '<tr style="background:#EEF3F0;font-weight:700"><td colspan="9">Total · ' + L.length + ' projects</td><td class="num">' + full(S(L, 'aw')) + '</td><td class="num">' + full(S(L, 'rec')) + '</td><td class="num">' + full(S(L, 'paid')) + '</td><td class="num">' + full(S(L, 'out')) + '</td></tr></tbody></table>';
    return h;
  }

  /* ---------- drill-down window ---------- */
  var st = { r: null, proj: null, q: '' };
  var agText = function (p) {
    if (p.ag === 'na') return STL[p.st] || p.st; if (p.ag === 'nodate') return 'No completion date';
    if (p.done) return p.ag === 'late' ? 'Completed ' + days(p.late) + ' late' : p.ag === 'ontime' ? 'Completed on time' : 'Completed';
    return p.over > 0 ? days(p.over) + ' overdue' : p.left < 0 ? 'In bill window (' + days(GR + p.left) + ' left)' : p.left === 0 ? 'Due today' : days(p.left) + ' left';
  };
  var agChip = function (p) { var c = AGC[p.ag] || '#C9D2CD', dark = ['o2', 'o3', 'o4', 'late', 'ontime', 'track'].indexOf(p.ag) >= 0; return '<span class="rc-chip" style="background:' + c + ';color:' + (dark ? '#FFFFFF' : '#26302B') + '">' + esc(agText(p)) + '</span>'; };
  function rowsP(L) { var q = st.q.toLowerCase().trim(); return q ? L.filter(function (p) { return [p.id, p.n, p.sch, p.u, p.rg, p.cat, p.ds, p.c, p.loa, STL[p.st]].join(' ').toLowerCase().indexOf(q) >= 0; }) : L; }
  function rowsB(L) { var q = st.q.toLowerCase().trim(); return q ? L.filter(function (x) { return [x.b.e, x.b.t, x.b.r, x.b.c, x.p.n, x.p.u, x.p.c, STG[x.b.st]].join(' ').toLowerCase().indexOf(q) >= 0; }) : L; }
  function listP(L0) {
    var L = rowsP(L0).slice().sort(function (a, b) { return (b.over - a.over) || ((a.left === null ? 1e9 : a.left) - (b.left === null ? 1e9 : b.left)) || (b.aw - a.aw); }), sh = !D.mgmt;
    var h = '<table class="rc-l"><thead><tr><th>#</th><th>Project ID</th><th>School / Campus</th><th>School ID</th><th>Unit ID</th><th>Region</th><th>Project description</th>' + (sh ? '<th>Contractor</th>' : '') + '<th>LOA No.</th><th>LOA date</th><th>Committed completion</th><th>Status</th><th>Completion</th><th class="num">Awarded</th><th class="num">Bill received</th><th class="num">Paid</th><th class="num">Outstanding</th></tr></thead><tbody>';
    L.slice(0, 600).forEach(function (p, i) {
      h += '<tr class="rc-row" data-act="proj" data-v="' + p.i + '"><td style="color:#5E6A64">' + (i + 1) + '</td><td>' + p.id + '</td><td><b>' + esc(p.n) + '</b></td><td>' + esc(p.sch || '—') + '</td><td>' + esc(p.u || '—') + '</td><td>' + esc(p.rg || '—') + '</td>' +
        '<td style="white-space:normal;min-width:180px">' + esc(p.cat) + (p.ds ? '<div style="font-size:11px;color:#5E6A64">' + esc(p.ds.slice(0, 90)) + '</div>' : '') + '</td>' + (sh ? '<td>' + esc(p.c || '—') + '</td>' : '') + '<td>' + esc(p.loa || '—') + '</td><td>' + dmy(p.ldn) + '</td>' +
        '<td>' + dmy(p.cdn) + (p.cds === 'auto' ? ' <span style="color:#8B92A0;font-size:11px">LOA+3m</span>' : '') + '</td><td>' + esc(STL[p.st] || p.st) + (p.ofm ? ' <span class="rc-chip" style="background:#EEF5F9;color:#245A80">OFM</span>' : '') + '</td><td>' + agChip(p) + '</td>' +
        '<td class="num">' + full(p.aw) + '</td><td class="num">' + full(p.rec) + '</td><td class="num">' + full(p.paid) + '</td><td class="num" style="font-weight:600">' + full(p.out) + '</td></tr>';
    });
    if (!L.length) h += '<tr><td colspan="17" style="color:#5E6A64;padding:14px 10px">No projects' + (st.q ? ' match the search.' : '.') + '</td></tr>';
    h += '<tr style="background:#EEF3F0;font-weight:700"><td colspan="' + (sh ? 13 : 12) + '">Total · ' + L.length + ' projects</td><td class="num">' + full(S(L, 'aw')) + '</td><td class="num">' + full(S(L, 'rec')) + '</td><td class="num">' + full(S(L, 'paid')) + '</td><td class="num">' + full(S(L, 'out')) + '</td></tr></tbody></table>';
    if (L.length > 600) h += '<div style="padding:10px 20px;font-size:12.5px;color:#5E6A64">Showing the first 600; the total is for all ' + L.length + '.</div>';
    return h;
  }
  function listB(L0) {
    var L = rowsB(L0).slice().sort(function (a, b) { return (a.b.p ? 1 : 0) - (b.b.p ? 1 : 0) || String(a.b.i || '').localeCompare(String(b.b.i || '')); }), sh = !D.mgmt;
    var h = '<table class="rc-l"><thead><tr><th>#</th><th>ERP No.</th><th>School / Campus</th><th>Unit ID</th>' + (sh ? '<th>Contractor / supplier</th>' : '') + '<th>Bill</th><th class="num">Amount (Rs)</th><th class="num">OFM deducted</th><th>Invoice No.</th><th>Invoice</th><th>HO received</th><th>To Finance</th><th>Stage</th><th>Paid on</th></tr></thead><tbody>';
    L.forEach(function (x, i) { var b = x.b, p = x.p;
      h += '<tr class="rc-row" data-act="proj" data-v="' + p.i + '"><td style="color:#5E6A64">' + (i + 1) + '</td><td style="font-family:monospace">' + esc(b.e) + '</td><td>' + esc(p.n) + '</td><td>' + esc(p.u || '—') + '</td>' + (sh ? '<td>' + esc(b.c || p.c || '—') + '</td>' : '') +
        '<td>' + esc(b.t) + '</td><td class="num" style="font-weight:600">' + full(b.net) + '</td><td class="num">' + (b.od ? full(b.od) : '') + '</td><td>' + esc(b.r || '—') + '</td><td>' + dmy(dn(b.i)) + '</td><td>' + dmy(dn(b.h)) + '</td><td>' + dmy(dn(b.s)) + '</td>' +
        '<td><span class="rc-chip" style="background:' + (b.p ? '#E3F2EA;color:#0B6B37' : '#FDEFDD;color:#8A4B06') + '">' + STG[b.st] + '</span></td><td>' + dmy(dn(b.p)) + '</td></tr>'; });
    if (!L.length) h += '<tr><td colspan="14" style="color:#5E6A64;padding:14px 10px">No bills.</td></tr>';
    var t = 0, to = 0; L.forEach(function (x) { t += x.b.net; to += x.b.od || 0; });
    h += '<tr style="background:#EEF3F0;font-weight:700"><td colspan="' + (sh ? 6 : 5) + '">Total · ' + L.length + ' bills</td><td class="num">' + full(t) + '</td><td class="num">' + (to ? full(to) : '') + '</td><td colspan="6"></td></tr></tbody></table>';
    if (to) h += '<div style="padding:8px 20px;font-size:12px;color:#5E6A64">Amount = bill total less the OFM material recovered from it.</div>';
    return h;
  }
  var OST = { pending: ['Recovery pending', '#FEF4E6', '#B05E05'], short: ['Final bill done — not fully recovered', '#FBECE9', '#B0281A'], over: ['Recovered more than paid', '#E4EEF6', '#245A80'], done: ['Recovered in full', '#E3F2EA', '#0B6B37'], novalue: ['No amount yet', '#EEF1EF', '#4F5B55'] };
  var SUPS = { nobill: 'Supplier bill not in ERP', unpaid: 'Supplier bill not paid', paid: 'Supplier paid', zero: 'Supplier bill Rs 0' };
  function listO(L0) {
    var L = rowsP(L0).slice().sort(function (a, b) { return b.of.bl - a.of.bl; }), sh = !D.mgmt, T5 = [0, 0, 0, 0, 0];
    var h = '<table class="rc-l"><thead><tr><th>#</th><th>Project ID</th><th>School / Campus</th><th>Unit ID</th><th>Region</th>' + (sh ? '<th>Contractor</th>' : '') + '<th>OFM material</th><th class="num">Issued value</th><th class="num">Supplier billed</th><th class="num">Paid to supplier</th><th class="num">Recovered from contractor</th><th class="num">Balance to recover</th><th>Supplier</th><th>Recovery status</th><th>Project status</th></tr></thead><tbody>';
    L.forEach(function (p, i) { var o = p.of, s = OST[o.st]; [o.is, o.sb, o.sp, o.rc, o.bl].forEach(function (v, j) { T5[j] += v; });
      h += '<tr class="rc-row" data-act="proj" data-v="' + p.i + '"><td style="color:#5E6A64">' + (i + 1) + '</td><td>' + p.id + '</td><td><b>' + esc(p.n) + '</b></td><td>' + esc(p.u || '—') + '</td><td>' + esc(p.rg || '—') + '</td>' + (sh ? '<td>' + esc(p.c || '—') + '</td>' : '') +
        '<td style="white-space:normal;min-width:160px">' + esc(o.lb) + '</td><td class="num">' + full(o.is) + '</td><td class="num">' + full(o.sb) + '</td><td class="num">' + full(o.sp) + '</td><td class="num">' + full(o.rc) + '</td><td class="num" style="font-weight:700;color:' + (o.bl > 0.5 ? '#B0281A' : '#0B6B37') + '">' + full(o.bl) + '</td>' +
        '<td>' + esc(SUPS[o.ss] || '') + '</td><td><span class="rc-chip" style="background:' + s[1] + ';color:' + s[2] + '">' + s[0] + '</span></td><td>' + esc(STL[p.st] || p.st) + '</td></tr>'; });
    if (!L.length) h += '<tr><td colspan="15" style="color:#5E6A64;padding:14px 10px">None.</td></tr>';
    h += '<tr style="background:#EEF3F0;font-weight:700"><td colspan="' + (sh ? 7 : 6) + '">Total · ' + L.length + ' projects</td>' + T5.map(function (v) { return '<td class="num">' + full(v) + '</td>'; }).join('') + '<td colspan="3"></td></tr></tbody></table>';
    return h + '<div style="padding:8px 20px;font-size:12px;color:#5E6A64">Balance to recover = paid to the supplier (else the supplier\'s bill, else the issued value) − recovered from the contractor\'s bills.</div>';
  }
  function detail(p) {
    var facts = [['Project ID', '#' + p.id], ['School / Campus', p.n], ['School ID', p.sch || '—'], ['Unit ID', p.u || '—'], ['Region', p.rg || '—'], ['Project type', p.cat || '—'], ['Budget group', p.g || '—']];
    if (!D.mgmt) facts.push(['Contractor', p.c || '—']); facts.push(['LOA No.', p.loa || '—'], ['Status', STL[p.st] || p.st], ['OFM', p.ofm ? 'Yes — OFM (paint) bill / deduction' : 'No']);
    var money = [['Awarded', p.aw], ['Latest Estimate (L.E)', p.le], ['Bills received', p.rec], ['Paid', p.paid], ['Outstanding bills', p.out], ['Not yet billed', p.unb]];
    var over = p.over > 0, box = over || p.ag === 'late' ? 'background:#FBECE9;border:1px solid #E5B2AA' : p.ag === 'due7' ? 'background:#FEF4E6;border:1px solid #F3CE9A' : 'background:#EAF5EE;border:1px solid #BFE0CC';
    var h = '<div style="padding:18px 20px;display:flex;flex-direction:column;gap:16px"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">' + facts.map(function (f) { return '<div class="rc-fact"><div>' + esc(f[0]) + '</div><div>' + esc(f[1]) + '</div></div>'; }).join('') + '</div>' +
      (p.ds ? '<div class="rc-fact"><div>Description / remarks</div><div style="font-weight:400">' + esc(p.ds) + '</div></div>' : '') +
      '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(340px,100%),1fr));gap:14px"><div style="border-radius:12px;padding:14px 16px;' + box + '"><div style="font-size:13px;font-weight:600;color:#4F5B55">Completion (calendar days)</div>' +
      '<div style="font-size:20px;font-weight:700;margin:4px 0;color:' + (over || p.ag === 'late' ? '#B0281A' : p.ag === 'due7' ? '#B05E05' : '#0B6B37') + '">' + esc(agText(p)) + '</div>' +
      '<div style="font-size:13px;line-height:1.8">LOA date: <b>' + dmy(p.ldn) + '</b><br>Committed completion: <b>' + dmy(p.cdn) + '</b> ' + (p.cds === 'letter' ? '(typed on the LOA letter)' : p.cds === 'auto' ? '(LOA date + 3 months, as printed on the letter)' : '') +
      '<br>Actual completion: <b>' + (p.finn !== null ? dmy(p.finn) + '</b> (final bill invoice date)' : '—</b> (no final bill yet)') + '</div></div>' +
      '<div class="rc-fact" style="padding:12px 14px"><div style="font-size:13px;font-weight:600;color:#4F5B55;margin-bottom:6px">Money</div>' + money.map(function (m) { return '<div style="display:flex;justify-content:space-between;font-size:13px;padding:3px 0;border-bottom:1px solid #EEF1EF"><span>' + m[0] + '</span><b>Rs ' + full(m[1]) + '</b></div>'; }).join('') + '</div></div>' +
      (p.of ? '<div style="border-radius:12px;padding:12px 14px;background:' + OST[p.of.st][1] + '"><div style="font-weight:700;color:' + OST[p.of.st][2] + '">OFM material: ' + esc(p.of.lb) + ' — ' + OST[p.of.st][0] + '</div><div style="font-size:13px;margin-top:4px">Issued Rs ' + full(p.of.is) + ' · Supplier billed Rs ' + full(p.of.sb) + ' · Paid to supplier Rs ' + full(p.of.sp) + ' · Recovered from contractor Rs ' + full(p.of.rc) + ' · <b>Balance Rs ' + full(p.of.bl) + '</b> <span style="color:#5E6A64">(to recover = ' + esc(p.of.src) + ')</span></div></div>' : '') +
      '<div><div style="font-size:15px;font-weight:600;color:#1D6D52;margin-bottom:8px">Bills of this project (' + p.b.length + ')</div>' + (p.b.length ? '<table class="rc-l"><thead><tr><th>ERP No.</th><th>Bill</th><th class="num">Amount</th><th class="num">OFM deducted</th><th>Invoice No.</th><th>Invoice</th><th>HO received</th><th>To Finance</th><th>Stage</th><th>Paid on</th><th></th></tr></thead><tbody>' +
        p.b.map(function (b) { return '<tr><td style="font-family:monospace">' + esc(b.e) + '</td><td>' + esc(b.t) + '</td><td class="num">' + full(b.a) + '</td><td class="num">' + (b.od ? full(b.od) : '') + '</td><td>' + esc(b.r || '—') + '</td><td>' + dmy(dn(b.i)) + '</td><td>' + dmy(dn(b.h)) + '</td><td>' + dmy(dn(b.s)) + '</td><td>' + STG[b.st] + '</td><td>' + dmy(dn(b.p)) + '</td><td>' + (b.l ? '<a href="' + esc(b.l) + '">open bill</a>' : '') + '</td></tr>'; }).join('') + '</tbody></table>' : '<div style="color:#5E6A64;font-size:13px">No bill received yet.</div>') + '</div>' +
      '<div style="font-size:12px;color:#5E6A64">Read-only view. ' + (p.l ? 'To change anything, open the project in the ERP — the normal access rules apply there.' : '') + '</div></div>';
    return h;
  }
  function renderDrill() {
    if (st.r === null) { dr.classList.remove('open'); dr.innerHTML = ''; document.body.style.overflow = ''; return; }
    document.body.style.overflow = 'hidden';
    var R = REG[st.r], p = st.proj !== null ? ALL[st.proj] : null;
    var isB = R.kind === 'b', isO = R.kind === 'o', isC = R.kind === 'c', cntN = p ? 1 : R.L.length, amt = p ? p.aw : isB ? R.L.reduce(function (t, x) { return t + x.b.net; }, 0) : isO ? R.L.reduce(function (t, q) { return t + (R.amt ? R.amt(q) : q.of.bl); }, 0) : S(R.L, 'aw');
    var h = '<button type="button" aria-label="Close" data-act="close" style="flex:1 1 30px;background:transparent;border:0;cursor:pointer"></button><div class="rc-side"><div class="rc-dh"><div>' +
      (p && R.kind !== '_one' ? '<button type="button" class="rc-back" data-act="back">← Back to the list</button>' : '') +
      '<div style="font-size:12px;color:#5E6A64">' + esc(p ? R.title + ' › project' : isC ? 'Contractor · FY ' + F.fy : 'FY ' + F.fy + ' · R&M') + '</div><h2 style="margin:2px 0 0;font-size:19px;font-weight:600">' + esc(p ? p.n + ' — #' + p.id : R.title) + '</h2>' +
      '<div style="font-size:14px;margin-top:4px"><b>' + cntN.toLocaleString('en-US') + (p ? ' project' : isB ? (cntN === 1 ? ' bill' : ' bills') : (cntN === 1 ? ' project' : ' projects')) + '</b> · <b>' + big(amt) + '</b> <span style="color:#5E6A64">' + (p ? 'awarded' : isC ? 'awarded to this contractor' : isB ? 'bill amount — same as the number you clicked' : isO ? (R.what || 'OFM') + ' — same as the number you clicked' : 'awarded — the list behind the number you clicked') + '</span></div></div>' +
      '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' + (!p && D.admin ? '<button type="button" class="rc-btn" data-act="csv">Download list (Excel CSV)</button>' : '') + (p && p.l ? '<a class="rc-btn" href="' + esc(p.l) + '">Open project in ERP</a>' : '') +
      '<button type="button" class="rc-btn pri" data-act="close">Close</button></div></div><div class="rc-db">';
    if (p) h += detail(p);
    else if (isC) h += contractorDetail(R);
    else h += '<div style="padding:10px 20px;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><input id="rc-q" type="search" placeholder="Search project, Unit ID, contractor, LOA…" value="' + esc(st.q) + '" style="flex:1 1 280px;max-width:420px;border:1px solid #D5DDD8;border-radius:8px;padding:8px 10px">' +
      '<span style="font-size:12.5px;color:#5E6A64">Click any row to open the project.</span></div><div id="rc-list">' + (isB ? listB(R.L) : isO ? listO(R.L) : listP(R.L)) + '</div>';
    h += '</div></div>';
    dr.innerHTML = h; dr.classList.add('open');
    var q = document.getElementById('rc-q');
    if (q) q.addEventListener('input', function () { st.q = q.value; document.getElementById('rc-list').innerHTML = isB ? listB(R.L) : isO ? listO(R.L) : listP(R.L); });
  }
  function csv() {
    var R = REG[st.r]; if (!R) return; var c = function (v) { v = String(v === null || v === undefined ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }, out;
    if (R.kind === 'o') { out = [['Project ID', 'School / Campus', 'Unit ID', 'Region', 'Contractor', 'OFM material', 'Issued value', 'Supplier billed', 'Paid to supplier', 'Recovered from contractor', 'Balance to recover', 'Supplier', 'Recovery status', 'Project status'].join(',')];
      rowsP(R.L).forEach(function (p) { var o = p.of; out.push([p.id, p.n, p.u, p.rg, p.c, o.lb, o.is, o.sb, o.sp, o.rc, o.bl, SUPS[o.ss], OST[o.st][0], STL[p.st] || p.st].map(c).join(',')); }); }
    else if (R.kind === 'b') { out = [['ERP No.', 'School / Campus', 'Unit ID', 'Contractor / supplier', 'Bill', 'Amount', 'Invoice No.', 'Invoice', 'HO received', 'To Finance', 'Stage', 'Paid on'].join(',')];
      rowsB(R.L).forEach(function (x) { var b = x.b; out.push([b.e, x.p.n, x.p.u, b.c || x.p.c, b.t, b.a, b.r, b.i, b.h, b.s, STG[b.st], b.p].map(c).join(',')); }); }
    else { out = [['Project ID', 'School / Campus', 'School ID', 'Unit ID', 'Region', 'Project type', 'Remarks', 'Contractor', 'LOA No.', 'LOA date', 'Committed completion', 'Completion date source', 'Status', 'Completion', 'Awarded', 'L.E', 'Bill received', 'Paid', 'Outstanding', 'OFM'].join(',')];
      rowsP(R.L).forEach(function (p) { out.push([p.id, p.n, p.sch, p.u, p.rg, p.cat, p.ds, p.c, p.loa, p.ld, p.cd, p.cds === 'auto' ? 'LOA + 3 months' : p.cds === 'letter' ? 'LOA letter' : '', STL[p.st] || p.st, agText(p), p.aw, p.le, p.rec, p.paid, p.out, p.ofm ? 'Yes' : 'No'].map(c).join(',')); }); }
    var blob = new Blob(['﻿' + out.join('\r\n')], { type: 'text/csv;charset=utf-8' }), a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = 'rm-' + R.title.replace(/[^a-z0-9]+/gi, '-').toLowerCase().slice(0, 50) + '-' + D.today + '.csv'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  /* ---------- events ---------- */
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-act]'); if (!t) return;
    var a = t.getAttribute('data-act');
    if (a === 'open') { st.r = +t.getAttribute('data-r'); st.proj = null; st.q = ''; renderDrill(); }
    else if (a === 'proj') { var i = +t.getAttribute('data-v'); if (st.r === null) { REG.push({ kind: '_one', L: [ALL[i]], title: 'Project' }); st.r = REG.length - 1; } st.proj = i; renderDrill(); }
    else if (a === 'back') { st.proj = null; renderDrill(); }
    else if (a === 'close') { st.r = null; st.proj = null; renderDrill(); }
    else if (a === 'csv') csv();
    else if (a === 'csort') { st.csort = t.getAttribute('data-v'); render(); }
    else if (a === 'more') { st.more = !st.more; renderFilters(); }
    else if (a === 'reset') { F = { fy: F.fy, rg: '', g: '', cat: '', c: '', st: '', ofm: '', ld0: '', ld1: '', cd0: '', cd1: '' }; renderFilters(); render(); }
  });
  fEl.addEventListener('change', function (e) { var k = e.target.getAttribute('data-f'); if (!k) return; F[k] = e.target.value; if (k === 'fy') renderFilters(); render(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && st.r !== null) { if (st.proj !== null && REG[st.r].kind !== '_one') st.proj = null; else { st.r = null; st.proj = null; } renderDrill(); } });
  renderFilters();
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();   // Chart.js loads at the end of the page
})();
