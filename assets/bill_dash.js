/* Billing Dashboard (v2.65.8, urgent / holidays v2.65.9, Scan ID tracker v2.74.0) — read-only for bills; same rules as app/lib/BillSla.php. Builds every number from the bill list the page sends,
 * so each number and the list behind it always agree. Nothing here writes to the ERP. */
(function () {
  'use strict';
  var el = document.getElementById('bd-data'); if (!el) return;
  var D = JSON.parse(el.textContent);
  var root = document.getElementById('bd'), main = document.getElementById('bd-main'), tabsEl = document.getElementById('bd-tabs'), dr = document.getElementById('bd-dr');

  /* ---------- dates and working days ---------- */
  var dn = function (s) { return s ? Math.round(Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5) : null; };
  var iso = function (n) { return new Date(n * 864e5).toISOString().slice(0, 10); };
  var WK = {}; D.wk.forEach(function (w) { WK[w] = 1; });
  var perWeek = 7 - Object.keys(WK).length;
  var dow = function (n) { return ((n % 7) + 7 + 4) % 7; };            // day 0 (1 Jan 1970) was a Thursday
  var HOL = D.hol.map(dn).filter(function (n) { return !WK[dow(n)]; }).sort(function (a, b) { return a - b; });
  var HS = {}; HOL.forEach(function (n) { HS[n] = 1; });
  var upto = function (n) { var m = n + 1, f = Math.floor(m / 7), c = f * perWeek; for (var i = f * 7; i < m; i++) if (!WK[dow(i)]) c++; return c; };
  /* working days after day a, up to and including day b (a = day 0) */
  var wdb = function (a, b) { if (b <= a) return 0; var h = 0; for (var i = 0; i < HOL.length; i++) if (HOL[i] > a && HOL[i] <= b) h++; return upto(b) - upto(a) - h; };
  var isWD = function (n) { return !WK[dow(n)] && !HS[n]; };
  var addWD = function (a, k) { var c = a, i = 0; while (i < k) { c++; if (isWD(c)) i++; } return c; };
  var T = dn(D.today), F0 = dn(D.f0), N = D.N || 7, UW = D.U || 3;

  /* ---------- formatting ---------- */
  var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var big = function (v) { var a = Math.abs(v); return 'Rs ' + (a >= 1e9 ? (v / 1e9).toFixed(2) + 'bn' : a >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : Math.round(v).toLocaleString('en-US')); };
  var full = function (v) { return Math.round(v).toLocaleString('en-US'); };
  var MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var dmy = function (n) { if (n === null || n === undefined) return '—'; var s = iso(n); return s.slice(8) + '-' + MN[+s.slice(5, 7) - 1] + '-' + s.slice(2, 4); };
  var wdTxt = function (n) { return n + (n === 1 ? ' working day' : ' working days'); };
  var sum = function (L) { var t = 0; for (var i = 0; i < L.length; i++) t += L[i].amt; return t; };
  var avg = function (L, k) { var t = 0, c = 0; L.forEach(function (b) { if (b[k] !== null && b[k] !== undefined) { t += b[k]; c++; } }); return c ? t / c : null; };
  var mx = function (L, k) { var m = null; L.forEach(function (b) { if (b[k] !== null && b[k] !== undefined && (m === null || b[k] > m)) m = b[k]; }); return m; };
  var f1 = function (v) { return v === null ? '—' : v.toFixed(1); };

  var SECN = { all: 'All sections', np: 'New Construction', solar: 'Solar', rm: 'School Building R&M', opex: 'Departmental OPEX' };
  var SHORT = { np: 'New Construction', solar: 'Solar', rm: 'R&M', opex: 'OPEX' };
  var SECS = ['np', 'solar', 'rm', 'opex'];
  var STN = { S: 'At site', H: 'At HO', A: 'With Accounts', F: 'In Finance', P: 'Paid' };
  var ACC = { np: 'Irfan (Section B)', solar: 'Irfan (Section B)', rm: 'Ammad (Section E)', opex: 'Ammad (Section E)' };

  /* ---------- the bills ---------- */
  var ALL = D.bills.map(function (x, i) {
    var d = x.d.map(dn), inv = d[0], ho = d[1], ha = d[2], sub = d[3], pay = d[4], lr = dn(x.lr);
    var nz = function () { for (var j = 0; j < arguments.length; j++) if (arguments[j] !== null) return arguments[j]; return null; };
    var b = { i: i, k: x.k, id: x.id, sec: x.s, erp: x.e, unit: x.u || '—', name: x.n || '—', party: x.c || '', nature: x.t || '', amt: +x.a || 0, ref: x.r || '', link: x.l || '', rc: x.rc || 0, lr: lr, sc: x.sc || '', oldSc: (D.rh && D.rh[x.k + ':' + x.id]) || [],
      inv: inv, ho: ho, ha: ha, sub: sub, pay: pay, st: x.st, stage: STN[x.st], urgent: !!x.m, mark: x.m || null, mh: x.mh || [], mk: x.m ? dn(x.m.d) : null };
    b.recv = nz(ho, ha, sub, pay); b.proc = nz(ha, sub, pay); b.subm = nz(sub, pay);
    var start = x.st === 'S' ? inv : x.st === 'H' ? ho : x.st === 'A' ? (lr !== null && (ha === null || lr > ha) ? lr : ha) : x.st === 'F' ? sub : null;
    b.dStage = start === null ? null : wdb(start, T);
    b.fin = sub !== null ? wdb(sub, pay !== null ? pay : T) : null;
    b.siteDays = inv !== null && ho !== null && ho >= inv ? ho - inv : null;
    b.engDays = (x.st === 'H' || x.st === 'A') && ho !== null ? wdb(ho, T) : null;
    b.gHA = ho !== null && ha !== null && ha >= ho ? wdb(ho, ha) : null;
    b.gSub = ha !== null && sub !== null && sub >= ha ? wdb(ha, sub) : null;
    b.gPay = sub !== null && pay !== null ? wdb(sub, pay) : null;
    if (sub !== null) {
      var at = pay !== null ? pay : T, nDue = addWD(sub, N);
      if (b.urgent) {   // urgent: U working days from the mark (or from submission if marked earlier), never later than the normal date
        var start = Math.max(b.mk, sub), uDue = addWD(start, UW);
        b.uStart = start; b.capped = uDue >= nDue;   // the normal date comes first: the bill keeps the normal clock (it is never given more time)
        if (b.capped) { b.due = nDue; b.limit = N; b.uAge = wdb(sub, at); } else { b.due = uDue; b.limit = UW; b.uAge = wdb(start, at); }
        if (x.st === 'F') { b.band = b.uAge > b.limit ? 3 : b.uAge === b.limit ? 2 : b.uAge === b.limit - 1 ? 1 : 0; b.over = Math.max(0, b.uAge - b.limit); }
        if (pay !== null) b.onTime = b.uAge <= b.limit;
      } else {
        b.due = nDue;
        if (x.st === 'F') { b.band = b.fin > N ? 3 : b.fin === N ? 2 : b.fin >= N - 3 ? 1 : 0; b.over = Math.max(0, b.fin - N); }
        if (pay !== null) b.onTime = b.fin <= N;
      }
    }
    return b;
  });

  /* ---------- months of this financial year up to today ---------- */
  var MONTHS = []; (function () { var y = +D.f0.slice(0, 4), m = 7, last = D.today.slice(0, 7);
    while (true) { var ym = y + '-' + (m < 10 ? '0' : '') + m; if (ym > last || ym > D.f1.slice(0, 7)) break; MONTHS.push(ym); m++; if (m > 12) { m = 1; y++; } } })();
  var ymOf = function (n) { return n === null ? '' : iso(n).slice(0, 7); };
  var monthEnd = function (ym) { var y = +ym.slice(0, 4), m = +ym.slice(5, 7); var e = Math.round(Date.UTC(y, m, 0) / 864e5); return Math.min(e, T); };

  /* ---------- every named list of bills (the same list feeds a number and its drill-down) ---------- */
  var cache = {};
  function sets(sec) {
    if (cache[sec]) return cache[sec];
    var L = ALL.filter(function (b) { return sec === 'all' || b.sec === sec; });
    var inFY = function (n) { return n !== null && n >= F0 && n <= T; };
    var f = function (fn) { return L.filter(fn); };
    var S = {};
    S.recv = f(function (b) { return inFY(b.recv); });
    S.proc = f(function (b) { return inFY(b.proc); });
    S.sub = f(function (b) { return inFY(b.subm); });
    S.paid = f(function (b) { return inFY(b.pay); });
    S.unpaid = f(function (b) { return b.st !== 'P'; });
    S.site = f(function (b) { return b.st === 'S'; });
    S.ho = f(function (b) { return b.st === 'H'; });
    S.acc = f(function (b) { return b.st === 'A'; });
    S.fin = f(function (b) { return b.st === 'F'; });
    S.ret = S.unpaid.filter(function (b) { return b.rc > 0 && b.sub === null; });
    S.eng = S.ho.concat(S.acc);
    S.nFin = S.fin.filter(function (b) { return !b.urgent; });
    S.uFin = S.fin.filter(function (b) { return b.urgent; });
    [0, 1, 2, 3].forEach(function (k) { S['nb' + k] = S.nFin.filter(function (b) { return b.band === k; }); S['ub' + k] = S.uFin.filter(function (b) { return b.band === k; }); });
    S.nOver = S.nb3; S.uOver = S.ub3;
    S.noScan = S.fin.filter(function (b) { return !b.sc; });   // v2.74.0
    S.siteRecv = S.recv.filter(function (b) { return b.siteDays !== null; });
    S.late = S.paid.filter(function (b) { return b.onTime === false; });
    S.urgAll = L.filter(function (b) { return b.urgent && b.st !== 'P'; });
    L.forEach(function (b) { var s = b.st === 'P' ? (inFY(b.pay) ? 'P' : null) : b.st; if (s) { (S['ty|' + b.nature + '|' + s] = S['ty|' + b.nature + '|' + s] || []).push(b); if (s !== 'P') (S['ty|' + b.nature + '|U'] = S['ty|' + b.nature + '|U'] || []).push(b); } });   // v2.66.0 bills by type and stage (from the Combined Bill Tracker)
    MONTHS.forEach(function (ym) { S['m' + ym] = L.filter(function (b) { return ymOf(b.recv) === ym; }); });
    SECS.forEach(function (k) { var X = ALL.filter(function (b) { return b.sec === k; });
      S['x' + k + 'u'] = X.filter(function (b) { return b.st !== 'P'; }); S['x' + k + 'f'] = X.filter(function (b) { return b.st === 'F'; });
      S['x' + k + 'n'] = X.filter(function (b) { return b.st === 'F' && !b.urgent && b.band === 3; }); S['x' + k + 'r'] = X.filter(function (b) { return b.st !== 'P' && b.rc > 0 && b.sub === null; });
      S['x' + k + 'g'] = X.filter(function (b) { return b.st === 'F' && b.urgent && b.band === 3; }); });
    ['u', 'f', 'n', 'r', 'g'].forEach(function (c) { S['xall' + c] = [].concat(S['xnp' + c], S['xsolar' + c], S['xrm' + c], S['xopex' + c]); });
    cache[sec] = S; return S;
  }

  var st = { sec: 'all', drill: null };
  var open = function (key, title) { return ' data-act="open" data-k="' + esc(key) + '" data-t="' + esc(title) + '"'; };

  /* ---------- main page ---------- */
  function renderTabs() {
    tabsEl.innerHTML = Object.keys(SECN).map(function (k) {
      return '<button type="button" class="bd-tab' + (k === st.sec ? ' on' : '') + '" data-act="tab" data-v="' + k + '">' + esc(SECN[k]) + '</button>'; }).join('');
  }
  function aggFor(sec) { var n = 0, a = 0; SECS.forEach(function (k) { if (sec === 'all' || sec === k) { n += D.agg[k].n; a += D.agg[k].a; } }); return { n: n, a: a }; }
  function card(key, label, L, note, tone) {
    var n = L ? L.length : aggFor(st.sec).n, a = L ? sum(L) : aggFor(st.sec).a;
    return '<button type="button" class="bd-card bd-click' + (tone ? ' ' + tone : '') + '"' + open(key, label) + '><span class="l">' + esc(label) + '</span><span class="n">' + n.toLocaleString('en-US') +
      '</span><span class="a">' + big(a) + '</span><span class="f">' + esc(note) + '</span></button>';
  }
  function renderMain() {
    var S = sets(st.sec), fy = D.fy;
    var h = '';
    h += '<div class="bd-h">Billing flow <small>this financial year (FY ' + esc(fy) + ')</small></div><div class="bd-grid">' +
      card('all', 'Total Group Billings', null, 'All bills in the ERP, all years') +
      card('recv', 'Bills Received', S.recv, 'Received at HO this FY') +
      card('proc', 'Bills Processed', S.proc, 'Handed over to Accounts this FY') +
      card('sub', 'Submitted to Finance', S.sub, 'Submitted this FY') +
      card('paid', 'Paid Bills', S.paid, 'Paid this FY · ' + S.late.length + ' paid late', 'grn') + '</div>';
    h += '<div class="bd-h">Position today</div><div class="bd-grid">' +
      card('unpaid', 'Unpaid Bills', S.unpaid, 'All stages, all years') +
      card('acc', 'With Accounts', S.acc, 'Waiting for Finance submission · ' + S.ret.length + ' returned by Finance') +
      card('fin', 'Pending in Finance', S.fin, S.nFin.length + ' normal · ' + S.uFin.length + ' urgent') +
      card('nOver', 'Normal overdue > ' + N + ' WD', S.nOver, S.nOver.length ? 'Oldest ' + mx(S.nOver, 'fin') + ' WD in Finance' : 'None overdue', S.nOver.length ? 'red' : '') +
      card('uOver', 'URGENT overdue > ' + UW + ' WD', S.uOver, S.urgAll.length + ' unpaid bills marked urgent', S.uOver.length ? 'red' : '') +
      card('ret', 'Returned by Finance', S.ret, 'Sent back, not yet resubmitted', S.ret.length ? 'red' : '') + '</div>';

    // where is the delay
    var dl = function (key, title, label, who, bigv, bigLabel, line, bg, col) {
      return '<button type="button" class="bd-dl bd-click"' + open(key, title) + ' style="background:' + bg + '"><span style="display:flex;justify-content:space-between;gap:8px;align-items:baseline"><span style="font-size:15px;font-weight:600">' + esc(label) +
        '</span><span style="font-size:12px;color:#5E6A64">' + esc(who) + '</span></span><span style="display:flex;gap:14px;align-items:baseline;flex-wrap:wrap"><span style="font-size:28px;font-weight:700;color:' + col + '">' + esc(bigv) +
        '</span><span style="font-size:12.5px;color:#4F5B55">' + esc(bigLabel) + '</span></span><span style="font-size:13px">' + esc(line) + '</span></button>'; };
    h += '<div class="bd-panel" style="margin-top:16px"><div class="bd-h" style="margin-top:0">Where is the delay?</div><div style="font-size:12.5px;color:#5E6A64;margin:-4px 0 10px">Site = invoice date to HO receiving (calendar days). Engineering / Cost = HO receiving to Finance submission (working days). Finance = from the submission date only (working days).</div>' +
      '<div class="bd-grid" style="grid-template-columns:repeat(auto-fit,minmax(min(250px,100%),1fr))">' +
      dl('siteRecv', 'Site time — bills received at HO this FY', 'Site', 'invoice → HO receiving', f1(avg(S.siteRecv, 'siteDays')), 'calendar days on average · ' + S.siteRecv.length + ' bills received this FY', S.site.length + ' bills invoiced, not yet at HO', '#F7F9F8', '#4F5B55') +
      dl('eng', 'Pending with Engineering / Cost', 'Engineering / Cost', 'HO receiving → Finance', String(S.eng.length), 'bills now at HO desk or with Accounts', 'Average ' + f1(avg(S.eng, 'engDays')) + ' working days so far · oldest ' + (mx(S.eng, 'engDays') || 0), '#EEF5F9', '#2E6F9E') +
      dl('fin', 'Pending in Finance', 'Finance', 'from submission only', String(S.fin.length), 'bills in Finance', (S.nOver.length + S.uOver.length) + ' overdue · average ' + f1(avg(S.fin, 'fin')) + ' working days', '#FDF3EC', '#C26A0A') + '</div></div>';

    // SLA panels — Normal (N working days) and URGENT (U working days)
    var BC = ['#2E9E5B', '#F2C14E', '#F6921E', '#C0392B'], NAMES = ['Within timeline', 'Approaching', 'Due today', 'Overdue'];
    var panel = function (p, urg) {
      var L = S[p + 'Fin'], RNG = urg ? ['0–' + Math.max(0, UW - 2) + ' WD', (UW - 1) + ' WD', UW + ' WD', (UW + 1) + '+ WD'] : ['0–' + (N - 4) + ' WD', (N - 3) + '–' + (N - 1) + ' WD', N + ' WD', (N + 1) + '+ WD'];
      var ttl = urg ? 'URGENT payments' : 'Normal payments', bands = [0, 1, 2, 3].map(function (k) { return S[p + 'b' + k]; }), over = S[p + 'Over'];
      var rep = urg ? 'Urgent Payments Pending in Finance – Exceeding ' + UW + ' Working Days' : 'Finance Pending Bills – Exceeding ' + N + ' Working Days';
      return '<div class="bd-panel"' + (urg ? ' style="border:2px solid #C0392B;background:#FFF8F6"' : '') + '><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start"><div><div style="font-size:16px;font-weight:600' + (urg ? ';color:#B0281A' : '') + '">' + ttl + ' · ' + (urg ? UW : N) + ' working days</div>' +
        '<div style="font-size:12.5px;color:#4F5B55;margin-top:2px">' + L.length + ' bills in Finance · ' + big(sum(L)) + ' · day 0 = ' + (urg ? 'urgent mark (or submission, if later)' : 'Finance submission day') + '</div></div>' +
        '<button type="button" class="bd-pill bd-click"' + (urg ? ' style="background:#C0392B;color:#FFFFFF;border-color:#C0392B"' : '') + open(p + 'Over', rep) + '>Overdue report (' + over.length + ')</button></div>' +
        '<div class="bd-bar">' + bands.map(function (B2, k) { return '<button type="button" class="bd-seg" title="' + esc(NAMES[k] + ': ' + B2.length + ' bills') + '" aria-label="' + esc(NAMES[k] + ': ' + B2.length + ' bills') + '"' + open(p + 'b' + k, ttl + ': ' + NAMES[k] + ' (' + RNG[k] + ')') +
          ' style="background:' + BC[k] + ';flex:' + B2.length + ' 1 0;min-width:' + (B2.length ? 6 : 0) + 'px"></button>'; }).join('') + '</div>' +
        '<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px">' + bands.map(function (B2, k) {
          return '<button type="button" class="bd-band bd-click"' + open(p + 'b' + k, ttl + ': ' + NAMES[k] + ' (' + RNG[k] + ')') + '><span class="bd-dot" style="background:' + BC[k] + '"></span><span style="flex:1"><span style="display:block;font-size:13px;font-weight:600">' + NAMES[k] +
            '</span><span style="display:block;font-size:12px;color:#5E6A64">' + RNG[k] + '</span></span><span style="text-align:right"><span style="display:block;font-size:18px;font-weight:700">' + B2.length + '</span><span style="display:block;font-size:12px;color:#5E6A64">' + big(sum(B2)) + '</span></span></button>'; }).join('') + '</div>' +
        '<div style="display:flex;gap:18px;flex-wrap:wrap;margin-top:10px;font-size:12.5px;color:#4F5B55"><span>Oldest: <b style="color:#26302B">' + (mx(L, urg ? 'uAge' : 'fin') || 0) + ' WD</b></span><span>Average: <b style="color:#26302B">' + f1(avg(L, urg ? 'uAge' : 'fin')) + ' WD</b></span>' +
        (urg ? '<span>Marked urgent, not yet in Finance: <b style="color:#26302B">' + (S.urgAll.length - L.length) + '</b></span>' : '<span>Paid late this FY: <b style="color:#26302B">' + S.late.length + '</b></span>') + '</div>' +
        (urg && !D.ready ? '<div style="font-size:12px;color:#B0281A;margin-top:8px">Admin: run the database update (Settings) to switch on urgent marking.</div>' : urg && !S.urgAll.length ? '<div style="font-size:12px;color:#5E6A64;margin-top:8px">No bill is marked urgent. Irfan, Ammad, Abbas or Admin can mark one: open the bill here and press "Mark as URGENT".</div>' : '') + '</div>';
    };
    h += '<div class="bd-two">' + panel('n', false) + panel('u', true) + '</div>';

    // month trend
    var mr = MONTHS.map(function (ym) { var e = monthEnd(ym), L = sets(st.sec);
      var all = ALL.filter(function (b) { return st.sec === 'all' || b.sec === st.sec; });
      var c = { r: 0, p: 0, s: 0, d: 0 }, pend = 0;
      all.forEach(function (b) { if (ymOf(b.recv) === ym) c.r++; if (ymOf(b.proc) === ym) c.p++; if (ymOf(b.subm) === ym) c.s++; if (ymOf(b.pay) === ym) c.d++;
        if (b.recv !== null && b.recv <= e && !(b.pay !== null && b.pay <= e)) pend++; });
      return { ym: ym, c: c, pend: pend, n: L['m' + ym].length }; });
    var top = 1, ptop = 1; mr.forEach(function (m) { top = Math.max(top, m.c.r, m.c.p, m.c.s, m.c.d); ptop = Math.max(ptop, m.pend); });
    var COL = [['#1D6D52', 'r', 'Received at HO'], ['#6FB98F', 'p', 'Processed'], ['#F6921E', 's', 'Submitted to Finance'], ['#2E6F9E', 'd', 'Paid']];
    h += '<div class="bd-panel" style="margin-top:14px"><div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center"><div><div class="bd-h" style="margin:0">Month-wise billing trend</div><div style="font-size:12.5px;color:#5E6A64">Click a month for the bills received at HO in it</div></div>' +
      '<div class="bd-legend">' + COL.map(function (c) { return '<span><i style="background:' + c[0] + '"></i>' + c[2] + '</span>'; }).join('') + '<span><i style="background:#C0392B;border-radius:6px"></i>Unpaid at month end</span></div></div><div class="bd-months">' +
      mr.map(function (m) { var lab = MN[+m.ym.slice(5) - 1] + ' ' + m.ym.slice(0, 4);
        return '<button type="button" class="bd-mth bd-click"' + open('m' + m.ym, 'Bills received at HO in ' + lab + ' (where they are now)') + ' title="' + esc(lab + ': received ' + m.c.r + ', processed ' + m.c.p + ', submitted ' + m.c.s + ', paid ' + m.c.d + ', unpaid at month end ' + m.pend) + '">' +
          '<span style="font-size:12px;font-weight:700;color:#C0392B">' + m.pend + ' unpaid</span>' +
          '<span style="height:36px;display:flex;align-items:flex-end;box-sizing:border-box;padding-bottom:' + Math.round(m.pend / ptop * 26) + 'px"><span style="width:10px;height:10px;border-radius:5px;background:#C0392B;display:block"></span></span>' +
          '<span style="display:flex;gap:3px;align-items:flex-end;height:150px;border-bottom:1px solid #D5DDD8;padding:0 3px">' + COL.map(function (c) { var v = m.c[c[1]];
            return '<span title="' + esc(c[2] + ': ' + v) + '" style="display:block;width:15px;border-radius:4px 4px 0 0;background:' + c[0] + ';height:' + Math.max(2, Math.round(v / top * 140)) + 'px"></span>'; }).join('') + '</span>' +
          '<span style="font-size:13px;font-weight:600">' + lab + '</span><span style="font-size:11.5px;color:#5E6A64">' + m.c.r + ' in · ' + m.c.d + ' paid</span></button>'; }).join('') + '</div></div>';

    // pipeline + section table
    var pipe = [['site', 'Invoice only', 'site / courier'], ['ho', 'At HO desk', 'Abbas (Section C)'], ['acc', 'With Accounts', 'Irfan (B) · Ammad (E)'], ['fin', 'In Finance', 'Finance Department']];
    h += '<div class="bd-two"><div class="bd-panel"><div class="bd-h" style="margin-top:0">Where unpaid bills are now</div><div style="font-size:12.5px;color:#5E6A64;margin-bottom:10px">' +
      S.site.length + ' + ' + S.ho.length + ' + ' + S.acc.length + ' + ' + S.fin.length + ' = ' + S.unpaid.length + ' unpaid bills (matches the Unpaid card)</div><div style="display:flex;gap:6px;flex-wrap:wrap">' +
      pipe.map(function (p) { var L = S[p[0]]; return '<button type="button" class="bd-pipe bd-click"' + open(p[0], p[1]) + '><span style="font-size:24px;font-weight:700">' + L.length + '</span><span style="font-size:12.5px;font-weight:600">' + p[1] +
        '</span><span style="font-size:12px;color:#5E6A64">' + big(sum(L)) + '</span><span style="font-size:11.5px;color:#5E6A64">' + p[2] + '</span></button>'; }).join('') + '</div></div>';
    var cols = [['u', 'Unpaid', 0], ['f', 'In Finance', 0], ['n', 'Normal overdue > ' + N + ' WD', 1], ['g', 'Urgent overdue > ' + UW + ' WD', 1], ['r', 'Returned by Finance', 1]];
    h += '<div class="bd-panel"><div class="bd-h" style="margin-top:0">By section</div><div style="overflow-x:auto"><table class="bd-t"><thead><tr><th>Section</th>' + cols.map(function (c) { return '<th>' + c[1] + '</th>'; }).join('') + '</tr></thead><tbody>' +
      SECS.concat(['all']).map(function (k) { return '<tr' + (k === 'all' ? ' class="tot"' : '') + '><td style="padding:7px 4px">' + esc(SECN[k]) + '</td>' + cols.map(function (c) { var L = S['x' + k + c[0]];
        return '<td><button type="button" class="bd-cell bd-click' + (c[2] && L.length ? ' red' : '') + '"' + open('x' + k + c[0], SECN[k] + ' · ' + c[1]) + '>' + L.length + '</button></td>'; }).join('') + '</tr>'; }).join('') +
      '</tbody></table></div><div style="font-size:11.5px;color:#5E6A64;margin-top:8px">This table always shows all sections. The sections add up to the All row.</div></div></div>';
    // bills by type and stage (was on the Combined Bill Tracker)
    var NT = {}; Object.keys(S).forEach(function (k) { if (k.indexOf('ty|') === 0) { var n = k.split('|')[1]; NT[n] = (NT[n] || 0) + S[k].length; } });
    var nts = Object.keys(NT).sort(function (a, b) { return NT[b] - NT[a]; }), TS = [['S', 'At site'], ['H', 'At HO'], ['A', 'With Accounts'], ['F', 'In Finance'], ['U', 'Unpaid total'], ['P', 'Paid this FY']];
    h += '<div class="bd-panel" style="margin-top:14px"><div class="bd-h" style="margin-top:0">Bills by type and stage <small>' + esc(SECN[st.sec]) + ' · number of bills (amount below) · click for the list</small></div><div style="overflow-x:auto"><table class="bd-t"><thead><tr><th>Bill type</th>' + TS.map(function (t) { return '<th>' + t[1] + '</th>'; }).join('') + '</tr></thead><tbody>' +
      nts.map(function (n) { return '<tr><td style="padding:7px 4px">' + esc(n) + '</td>' + TS.map(function (t) { var X = S['ty|' + n + '|' + t[0]] || [];
        return '<td>' + (X.length ? '<button type="button" class="bd-cell bd-click"' + open('ty|' + n + '|' + t[0], n + ' · ' + t[1]) + '>' + X.length + '<span style="display:block;font-size:10.5px;font-weight:400;color:#5E6A64">' + big(sum(X)) + '</span></button>' : '<span style="color:#B9C2BD">—</span>') + '</td>'; }).join('') + '</tr>'; }).join('') +
      (nts.length ? '' : '<tr><td colspan="7" style="color:#5E6A64;padding:10px 4px">No bills.</td></tr>') + '</tbody></table></div></div>';
    h += '<div class="bd-foot">Working days skip ' + (D.wk.length ? D.wk.map(function (w) { return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][w]; }).join(' and ') : 'no days') + ' and the ' + D.hol.length + ' public holidays on the ERP holiday list' +
      (D.setup ? ' (<a href="' + esc(D.setup) + '">edit holidays and alert emails</a>)' : '') + '. Finance age = working days after the submission date (submission day = day 0). ' +
      'Urgent bills: ' + UW + ' working days from the urgent mark, never later than the normal ' + N + '-day date. If Finance returns a bill, its clock starts again when it is resubmitted. OPEX Jul–Sep opening entries are not counted.</div>';
    main.innerHTML = h;
  }

  /* ---------- drill-down window ---------- */
  function listFor(key) { if (key === '_one') return st.drill && st.drill.bill !== null ? [ALL[st.drill.bill]] : []; var S = sets(st.sec); return key === 'all' ? null : (S[key] || []); }
  function renderDrill() {
    var d = st.drill;
    if (!d) { dr.classList.remove('open'); dr.innerHTML = ''; document.body.style.overflow = ''; return; }
    document.body.style.overflow = 'hidden';
    var BASE = listFor(d.key), isAgg = BASE === null;
    var present = isAgg ? SECS.filter(function (k) { return (st.sec === 'all' || st.sec === k) && D.agg[k].n; }) : SECS.filter(function (k) { return BASE.some(function (b) { return b.sec === k; }); });
    var multi = present.length > 1;
    var bill = d.bill !== null && d.bill !== undefined ? ALL[d.bill] : null;
    var lv = bill ? 3 : isAgg ? 1 : (!d.s && multi) ? 1 : 2;
    var DL = isAgg ? null : (d.s && d.s !== '*' ? BASE.filter(function (b) { return b.sec === d.s; }) : BASE);
    var cnt = lv === 3 ? 1 : isAgg ? aggFor(st.sec).n : DL.length, amt = lv === 3 ? bill.amt : isAgg ? aggFor(st.sec).a : sum(DL);
    var sub1 = d.s && d.s !== '*';
    var path = lv === 3 && d.key === '_one' ? SECN[bill.sec] + ' › bill detail' : lv === 3 ? d.title + (sub1 ? ' › ' + SHORT[d.s] : '') + ' › bill detail' : lv === 2 && sub1 ? d.title + ' › ' + SECN[d.s] : SECN[st.sec];
    var head = lv === 3 ? bill.erp + ' · ' + bill.name : lv === 2 && sub1 ? SHORT[d.s] + ' · ' + d.title : d.title;
    var note = lv === 3 ? '' : lv === 2 && sub1 && multi ? '— ' + SECN[d.s] + ' part of ' + BASE.length + ' bills' : '— same as the number you clicked';
    var hasBack = (lv === 3 && d.key !== '_one') || (lv === 2 && !!d.s && multi);
    var h = '<button type="button" aria-label="Close" data-act="close" style="flex:1 1 30px;background:transparent;border:0;cursor:pointer"></button><div class="bd-side"><div class="bd-dh"><div>' +
      (hasBack ? '<button type="button" class="bd-back" data-act="back">← ' + (lv === 3 ? 'Back to bill list' : 'Back to sections') + '</button>' : '') +
      '<div style="font-size:12px;color:#5E6A64">' + esc(path) + '</div><h2 style="margin:2px 0 0;font-size:19px;font-weight:600">' + esc(head) + '</h2>' +
      '<div style="font-size:14px;margin-top:4px"><b>' + cnt.toLocaleString('en-US') + (cnt === 1 ? ' bill' : ' bills') + '</b> · <b>' + (lv === 3 ? 'Rs ' + full(amt) : big(amt)) + '</b> <span style="color:#5E6A64">' + esc(note) + '</span></div></div>' +
      '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' + (lv === 2 && D.admin ? '<button type="button" class="bd-btn" data-act="csv">Download list (Excel CSV)</button>' : '') +
      (lv === 3 && bill.link ? '<a class="bd-btn" href="' + esc(bill.link) + '">Open bill page in ERP</a>' : '') +
      '<button type="button" class="bd-btn pri" data-act="close">Close</button></div></div><div class="bd-db">';
    if (lv === 1) h += level1(isAgg, BASE);
    else if (lv === 2) h += '<div style="padding:10px 20px;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><input id="bd-q" type="search" placeholder="Search ERP No., Scan ID, unit, school, contractor, invoice…" value="' + esc(d.q || '') + '" style="flex:1 1 280px;max-width:420px;border:1px solid #D5DDD8;border-radius:8px;padding:8px 10px">' +
      '<span style="font-size:12.5px;color:#5E6A64">Click any bill to see its full journey.</span></div><div id="bd-list">' + level2(DL) + '</div>';
    else h += level3(bill);
    h += '</div></div>';
    dr.innerHTML = h; dr.classList.add('open');
    var q = document.getElementById('bd-q');
    if (q) q.addEventListener('input', function () { st.drill.q = q.value; document.getElementById('bd-list').innerHTML = level2(DL); });
  }
  function level1(isAgg, BASE) {
    var tot = 0; SECS.forEach(function (k) { tot += isAgg ? D.agg[k].a : sum(BASE.filter(function (b) { return b.sec === k; })); }); tot = tot || 1;
    var show = isAgg ? SECS.filter(function (k) { return st.sec === 'all' || st.sec === k; }) : SECS;
    var h = '<div style="padding:18px 20px;display:flex;flex-direction:column;gap:14px"><div style="font-size:14px">' + (isAgg ? 'All bills in the ERP, by section.' : 'Which section do you want to see? Click a box to open its bills.') + '</div>' +
      '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">';
    show.forEach(function (k) {
      var n, a, cn = {}, ov = 0, old = null;
      if (isAgg) { n = D.agg[k].n; a = D.agg[k].a; Object.keys(D.agg[k].st).forEach(function (s) { cn[STN[s]] = D.agg[k].st[s]; }); }
      else { var L = BASE.filter(function (b) { return b.sec === k; }); n = L.length; a = sum(L); L.forEach(function (b) { cn[b.stage] = (cn[b.stage] || 0) + 1; if (b.st === 'F' && b.band === 3) ov++; });
        old = mx(L, 'dStage'); }
      var mix = ['At site', 'At HO', 'With Accounts', 'In Finance', 'Paid'].filter(function (t) { return cn[t]; }).map(function (t) { return cn[t].toLocaleString('en-US') + ' ' + t.toLowerCase(); }).join(' · ') || 'No bills';
      var pc = Math.round(a / tot * 100);
      var link = isAgg && D.lists[k] ? '<a href="' + esc(D.lists[k]) + '" style="font-size:13px;font-weight:600;color:#088C45">Open ' + esc(SHORT[k]) + ' bill list in ERP →</a>' : '';
      var inner = '<span style="font-size:15px;font-weight:600">' + esc(SECN[k]) + '</span><span style="display:flex;gap:8px;align-items:baseline"><span style="font-size:30px;font-weight:700;color:#1D6D52">' + n.toLocaleString('en-US') + '</span><span style="font-size:13px;color:#4F5B55">bills</span></span>' +
        '<span style="font-size:14px;font-weight:600">' + big(a) + ' <span style="font-weight:400;color:#5E6A64">· ' + pc + '% of amount</span></span>' +
        '<span style="display:block;height:7px;border-radius:4px;background:#E6ECE8;overflow:hidden"><span style="display:block;height:100%;background:#1D6D52;width:' + pc + '%"></span></span>' +
        '<span style="font-size:12.5px;color:#4F5B55">' + esc(mix) + '</span>' +
        (isAgg ? link : '<span style="font-size:12.5px;color:#4F5B55">Oldest: <b style="color:#26302B">' + (old === null ? '—' : old + ' WD in stage') + '</b> · Overdue: <b style="color:' + (ov ? '#B0281A' : '#26302B') + '">' + ov + '</b></span>' +
          '<span style="font-size:13px;font-weight:600;color:#088C45;margin-top:4px">' + (n ? 'Open ' + n + (n === 1 ? ' bill →' : ' bills →') : 'Nothing here') + '</span>');
      var box = 'display:flex;flex-direction:column;gap:5px;text-align:left;border-radius:14px;padding:15px 16px;background:#FFFFFF;border:1px solid #D5DDD8;' + (n || isAgg ? '' : 'opacity:.5;');
      h += isAgg || !n ? '<div style="' + box + '">' + inner + '</div>' : '<button type="button" class="bd-click" data-act="sec" data-v="' + k + '" style="' + box + '">' + inner + '</button>';
    });
    h += '</div>';
    if (!isAgg) h += '<button type="button" class="bd-btn bd-click" data-act="sec" data-v="*" style="align-self:flex-start;border-radius:999px;font-weight:600">Or view all ' + BASE.length + ' in one list</button>';
    else h += '<div style="font-size:12.5px;color:#5E6A64">This card counts every bill in the ERP (all years), so it opens the section totals. The other cards open the bill lists.</div>';
    return h + '</div>';
  }
  var CHIP = { 'Paid': ['#E3F2EA', '#0B6B37'], 'In Finance': ['#FDEFDD', '#8A4B06'], 'With Accounts': ['#E4EEF6', '#245A80'], 'At HO': ['#EEF1EF', '#3E4A44'], 'At site': ['#F3F0E6', '#5C5233'] };
  function rowsOf(DL) {
    var q = (st.drill.q || '').toLowerCase().trim();
    var L = DL.slice().sort(function (a, b) { return ((b.fin === null ? -1 : b.fin) - (a.fin === null ? -1 : a.fin)) || ((b.dStage === null ? -1 : b.dStage) - (a.dStage === null ? -1 : a.dStage)) || (b.amt - a.amt); });
    if (q) L = L.filter(function (b) { return [b.erp, b.sc, b.oldSc.map(function (o) { return o.sc; }).join(' '), b.unit, b.name, b.party, b.nature, b.ref, b.stage].join(' ').toLowerCase().indexOf(q) >= 0; });
    return L;
  }
  function statusOf(b) {
    if (b.st === 'F' && b.band === 3) return ['Overdue ' + b.over + ' WD', ['#FBECE9', '#B0281A']];
    if (b.st === 'F' && b.band === 2) return ['Due today', ['#FDEFDD', '#8A4B06']];
    if (b.st === 'P') return [b.onTime === false ? 'Paid (late)' : 'Paid', CHIP['Paid']];
    return [b.stage, CHIP[b.stage]];
  }
  function level2(DL) {
    var L = rowsOf(DL), shown = L.slice(0, 500), showParty = !D.mgmt;
    var h = '<table class="bd-l"><thead><tr><th>#</th><th>ERP No.</th><th>Unit ID</th><th>School / project / person</th>' + (showParty ? '<th>Contractor / supplier</th>' : '') + '<th>Bill nature</th><th class="num">Amount (Rs)</th><th>Invoice No.</th><th>Invoice</th><th>HO received</th><th>To Finance</th><th>Scan ID</th><th>Status</th><th class="num">Days in stage</th><th class="num">Finance age</th><th>Type</th><th>Paid on</th></tr></thead><tbody>';
    shown.forEach(function (b, i) { var s = statusOf(b);
      h += '<tr class="bd-row" data-act="bill" data-v="' + b.i + '"><td style="color:#5E6A64">' + (i + 1) + '</td><td><button type="button" class="bd-erp" data-act="bill" data-v="' + b.i + '">' + esc(b.erp) + '</button></td><td>' + esc(b.unit) + '</td><td>' + esc(b.name) + '</td>' +
        (showParty ? '<td>' + esc(b.party) + '</td>' : '') + '<td>' + esc(b.nature) + '</td><td class="num" style="font-weight:600">' + full(b.amt) + '</td><td>' + esc(b.ref) + '</td><td>' + dmy(b.inv) + '</td><td>' + dmy(b.ho) + '</td><td>' + dmy(b.sub) + '</td>' +
        '<td style="font-family:\'IBM Plex Mono\',monospace;font-size:12px">' + (b.sc ? esc(b.sc) : b.sub !== null && b.st !== 'P' ? '<span style="color:#B0281A;font-family:inherit">not entered</span>' : b.oldSc.length ? '<span style="color:#5E6A64" title="Scan ID before Finance returned the bill">old ' + esc(b.oldSc[b.oldSc.length - 1].sc) + '</span>' : '—') + '</td>' +
        '<td><span class="bd-chip" style="background:' + s[1][0] + ';color:' + s[1][1] + '">' + esc(s[0]) + '</span>' + (b.rc > 0 && b.sub === null && b.st !== 'P' ? ' <span class="bd-chip" style="background:#FBECE9;color:#B0281A">returned</span>' : '') + '</td>' +
        '<td class="num">' + (b.dStage === null ? '—' : b.dStage + ' WD') + '</td><td class="num" style="font-weight:600">' + (b.fin === null ? '—' : b.fin + ' WD') + '</td>' +
        '<td>' + (b.urgent ? '<span class="bd-chip" style="background:#C0392B;color:#FFFFFF;border-radius:6px">URGENT</span>' : '<span style="color:#5E6A64">Normal</span>') + '</td><td>' + dmy(b.pay) + '</td></tr>'; });
    if (!L.length) h += '<tr><td colspan="17" style="color:#5E6A64;padding:16px 10px">No bills' + ((st.drill.q || '') ? ' match the search.' : '.') + '</td></tr>';
    h += '<tr style="background:#EEF3F0;font-weight:700"><td colspan="' + (showParty ? 6 : 5) + '">Total · ' + L.length + (L.length === 1 ? ' bill' : ' bills') + (st.drill.q ? ' (search)' : '') + '</td><td class="num">' + full(sum(L)) + '</td><td colspan="10"></td></tr></tbody></table>';
    if (L.length > shown.length) h += '<div style="padding:10px 20px;font-size:12.5px;color:#5E6A64">Showing the first 500 bills (oldest first). The total above is for all ' + L.length + '. Use the search box to narrow down.</div>';
    return h;
  }
  function level3(b) {
    var facts = [['ERP No.', b.erp], ['Bill Scan ID', b.sc || (b.sub !== null ? 'Not entered yet' : '—')], ['Section', SECN[b.sec]], ['Unit ID', b.unit], [b.sec === 'opex' ? 'Person' : 'School / project', b.name]];
    if (!D.mgmt && b.sec !== 'opex') facts.push(['Contractor / supplier', b.party || '—']);
    facts.push([b.sec === 'opex' ? 'Claim head' : 'Bill nature', b.nature], ['Amount', 'Rs ' + full(b.amt)], [b.sec === 'opex' ? 'Claim' : 'Invoice No.', b.ref || '—'], ['Payment type', b.urgent ? 'URGENT' : 'Normal']);
    var P = [[b.sec === 'opex' ? 'Claim date' : 'Invoice raised', b.sec === 'opex' ? 'Staff member' : 'Contractor / site', b.inv, null, ''],
      ['Received at Head Office', 'Abbas (Section C)', b.ho, b.siteDays, ' at site'],
      ['Handed over to Accounts', 'Abbas (Section C)', b.ha, b.gHA, ' at HO desk'],
      ['Submitted to Finance', ACC[b.sec], b.sub, b.gSub, ' with Accounts'],
      ['Paid', 'Finance Department', b.pay, b.gPay, ' in Finance']];
    var cur = -1; for (var i = 0; i < P.length; i++) if (P[i][2] === null && i >= 1 && P.slice(i).every(function (x) { return x[2] === null; })) { cur = i; break; }
    if (b.st === 'P') cur = -1;
    var steps = P.map(function (x, i) {
      var done = x[2] !== null, now = i === cur, last = i === P.length - 1, col = done ? '#088C45' : now ? '#F6921E' : '#C9D2CD';
      var gap = i === 0 ? (done ? 'Date on the ' + (b.sec === 'opex' ? 'claim' : 'invoice') : 'No date entered') : done ? (x[3] === null ? 'Date entered' : (i === 1 ? x[3] + (x[3] === 1 ? ' calendar day' : ' calendar days') : wdTxt(x[3])) + x[4]) : now ? 'Waiting · ' + (b.dStage === null ? '—' : wdTxt(b.dStage)) + ' so far' : 'Not reached yet';
      var nextDone = !last && (P[i + 1][2] !== null || i + 1 === cur);
      return '<div style="display:flex;gap:14px"><div style="display:flex;flex-direction:column;align-items:center;width:22px;flex:none"><span style="width:16px;height:16px;border-radius:8px;box-sizing:border-box;' + (done ? 'background:' + col : 'background:#FFFFFF;border:3px solid ' + col) + '"></span>' +
        (last ? '' : '<span style="flex:1;width:3px;min-height:26px;background:' + (done && nextDone ? '#9FD0B3' : '#E6ECE8') + '"></span>') + '</div><div style="padding-bottom:14px;flex:1"><div style="display:flex;gap:10px;flex-wrap:wrap;align-items:baseline"><span style="font-size:14.5px;font-weight:600">' + esc(x[0]) +
        '</span><span style="font-size:13px;font-weight:600;color:' + (done ? '#26302B' : now ? '#C26A0A' : '#8A958F') + '">' + (done ? dmy(x[2]) : now ? 'Pending' : '—') + '</span></div><div style="font-size:12.5px;color:#5E6A64">' + esc(x[1]) + '</div>' +
        '<div style="font-size:12.5px;margin-top:2px;' + (now ? 'color:#C26A0A;font-weight:600' : 'color:#4F5B55') + '">' + esc(gap) + '</div></div></div>'; }).join('');
    var over = b.st === 'F' && b.band === 3, bad = over || b.onTime === false, headT, lines = [];
    if (b.sub === null) { headT = b.st === 'P' ? 'Paid' : 'Not started'; lines.push(b.st === 'P' ? 'Paid on ' + dmy(b.pay) + ' (no Finance submission date was entered).' : 'The Finance clock starts on the day the bill is submitted to Finance.'); }
    else { headT = b.pay !== null ? (b.onTime ? 'Paid on time' : 'Paid late') : over ? 'Overdue by ' + wdTxt(b.over) : b.band === 2 ? 'Due today' : 'Within timeline';
      lines.push('Submitted to Finance: ' + dmy(b.sub) + ' (day 0)');
      if (b.urgent) lines.push('Marked URGENT: ' + dmy(b.mk) + (b.capped ? ' · the normal ' + N + '-day date comes first, so that date applies' : ' · due ' + UW + ' working days later' + (b.uStart > b.mk ? ', counted from the submission day' : '')));
      lines.push('Due date: ' + dmy(b.due) + (b.urgent ? '' : ' (' + N + ' working days)'), (b.pay !== null ? 'Paid on ' + dmy(b.pay) + ' after ' : 'In Finance so far: ') + wdTxt(b.fin)); }
    if (b.sub === null && b.urgent) lines.push('Marked URGENT on ' + dmy(b.mk) + '. The ' + UW + '-day clock starts when the bill is submitted to Finance.');
    if (b.oldSc.length) lines.push('Earlier Scan ID' + (b.oldSc.length > 1 ? 's' : '') + ': ' + b.oldSc.map(function (o) { return o.sc + ' (returned ' + dmy(dn(o.ret)) + ')'; }).join(', '));
    if (b.rc > 0) lines.push('Returned by Finance ' + b.rc + (b.rc === 1 ? ' time' : ' times') + (b.lr !== null ? ', last on ' + dmy(b.lr) : '') + (b.sub === null && b.st !== 'P' ? ' — waiting to be resubmitted' : ''));
    var h = '<div style="padding:18px 20px;display:flex;flex-direction:column;gap:16px"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px">' +
      facts.map(function (f) { return '<div class="bd-fact"><div>' + esc(f[0]) + '</div><div>' + esc(f[1]) + '</div></div>'; }).join('') + '</div>' +
      '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(330px,100%),1fr));gap:18px;align-items:start"><div><h3 style="margin:0 0 12px;font-size:15px;color:#1D6D52">Bill journey</h3>' + steps + '</div>' +
      '<div style="display:flex;flex-direction:column;gap:12px"><div style="display:flex;flex-direction:column;gap:5px;border-radius:12px;padding:14px 16px;' + (bad ? 'background:#FBECE9;border:1px solid #E5B2AA' : 'background:#EAF5EE;border:1px solid #BFE0CC') + '">' +
      '<div style="font-size:13px;font-weight:600;color:#4F5B55">Finance timeline (SLA)</div><div style="font-size:20px;font-weight:700;color:' + (bad ? '#B0281A' : b.sub !== null ? '#0B6B37' : '#4F5B55') + '">' + esc(headT) + '</div>' +
      lines.map(function (l) { return '<div style="font-size:13px">' + esc(l) + '</div>'; }).join('') + '</div>' + urgentBox(b) +
      '<div style="background:#F7F9F8;border:1px solid #E6ECE8;border-radius:12px;padding:12px 14px;font-size:12.5px;color:#4F5B55">' + (b.link ? 'Open bill page in ERP opens this bill in its normal page. Changes there follow the usual ERP rights.' : 'Read-only view.') + ' Nothing can be changed or deleted from the dashboard.</div></div></div></div>';
    return h;
  }
  function urgentForm(b, act, label, ph, col) {
    return '<form method="post" action="' + esc(D.post) + '" style="display:flex;flex-direction:column;gap:6px;margin-top:8px"><input type="hidden" name="_csrf" value="' + esc(D.csrf) + '">' +
      '<input type="hidden" name="action" value="' + act + '"><input type="hidden" name="entity" value="' + esc(b.k) + '"><input type="hidden" name="id" value="' + b.id + '">' +
      '<input name="reason" required minlength="3" maxlength="300" placeholder="' + esc(ph) + '" style="border:1px solid #D5DDD8;border-radius:8px;padding:8px 10px;font:inherit">' +
      '<button type="submit" class="bd-btn" style="align-self:flex-start;background:' + col + ';border-color:' + col + ';color:#FFFFFF;font-weight:600">' + esc(label) + '</button></form>';
  }
  function urgentBox(b) {
    var h = '';
    if (b.urgent) {
      h += '<div style="border:2px solid #C0392B;border-radius:12px;padding:12px 14px;background:#FFF8F6"><div style="font-weight:700;color:#B0281A;font-size:15px">URGENT payment</div>' +
        '<div style="font-size:13px;margin-top:4px">Marked on ' + dmy(b.mk) + (b.mark.by ? ' by ' + esc(b.mark.by) : '') + '</div><div style="font-size:13px">Reason: ' + esc(b.mark.r) + '</div>' +
        (D.canMark && b.st !== 'P' ? urgentForm(b, 'urgent_clear', 'Remove urgent mark', 'Reason for removing (e.g. no longer urgent)', '#4F5B55') : '') + '</div>';
    } else if (D.canMark && b.st !== 'P') {
      h += '<div style="border:1px solid #E5B2AA;border-radius:12px;padding:12px 14px;background:#FFFFFF"><div style="font-weight:600;font-size:14px">Make this an URGENT payment?</div>' +
        '<div style="font-size:12.5px;color:#4F5B55;margin-top:2px">Finance then has ' + UW + ' working days from today (from submission, if not yet submitted), never more than the normal ' + N + '. It goes on the daily overdue email if late.</div>' +
        urgentForm(b, 'urgent_mark', 'Mark as URGENT', 'Reason (required), e.g. contractor stopping work, management instruction', '#C0392B') + '</div>';
    }
    if (b.mh.length) h += '<div style="background:#F7F9F8;border:1px solid #E6ECE8;border-radius:12px;padding:10px 14px;font-size:12.5px"><div style="font-weight:600;margin-bottom:4px">Urgent history</div>' +
      b.mh.map(function (m) { return '<div>• Marked ' + esc(m.at) + (m.by ? ' by ' + esc(m.by) : '') + ' — ' + esc(m.r) + (m.cat ? '<br>&nbsp;&nbsp;Removed ' + esc(m.cat) + (m.cby ? ' by ' + esc(m.cby) : '') + ' — ' + esc(m.cr) : '') + '</div>'; }).join('') + '</div>';
    return h;
  }
  function csv() {
    var d = st.drill, BASE = listFor(d.key); if (!BASE) return;
    var DL = rowsOf(d.s && d.s !== '*' ? BASE.filter(function (b) { return b.sec === d.s; }) : BASE);
    var c = function (v) { v = String(v === null || v === undefined ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    var out = [['ERP No.', 'Bill Scan ID', 'Section', 'Unit ID', 'School / project / person', 'Contractor / supplier', 'Bill nature', 'Amount', 'Invoice No.', 'Invoice date', 'HO received', 'To Accounts', 'To Finance', 'Status', 'Days in stage (WD)', 'Finance age (WD)', 'Type', 'Due date', 'Paid on'].join(',')];
    DL.forEach(function (b) { out.push([b.erp, b.sc, SECN[b.sec], b.unit, b.name, b.party, b.nature, b.amt, b.ref, dmy(b.inv), dmy(b.ho), dmy(b.ha), dmy(b.sub), statusOf(b)[0], b.dStage === null ? '' : b.dStage, b.fin === null ? '' : b.fin, b.urgent ? 'URGENT' : 'Normal', b.due ? dmy(b.due) : '', dmy(b.pay)].map(c).join(',')); });
    var blob = new Blob(['﻿' + out.join('\r\n')], { type: 'text/csv;charset=utf-8' }), a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = 'billing-' + d.key + '-' + D.today + '.csv'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  /* ---------- clicks ---------- */
  function onClick(e) {
    var t = e.target.closest('[data-act]'); if (!t) return;
    var a = t.getAttribute('data-act'), v = t.getAttribute('data-v');
    if (a === 'tab') { st.sec = v; st.drill = null; renderTabs(); renderMain(); renderDrill(); scanPills(); }
    else if (a === 'scanbill') { st.drill = { key: '_one', title: 'Bill', s: null, bill: +v, q: '' }; renderDrill(); }
    else if (a === 'open') { st.drill = { key: t.getAttribute('data-k'), title: t.getAttribute('data-t'), s: null, bill: null, q: '' }; renderDrill(); }
    else if (a === 'sec' && st.drill) { st.drill.s = v; st.drill.q = ''; renderDrill(); }
    else if (a === 'bill' && st.drill) { e.stopPropagation(); st.drill.bill = +v; renderDrill(); }
    else if (a === 'back' && st.drill) { if (st.drill.bill !== null) st.drill.bill = null; else st.drill.s = null; renderDrill(); }
    else if (a === 'close') { st.drill = null; renderDrill(); }
    else if (a === 'csv') csv();
  }

  /* ---------- Scan ID tracker (v2.74.0): type a Bill Scan ID, see where the bill is now ---------- */
  var scQ = document.getElementById('bd-scan-q'), scRes = document.getElementById('bd-scan-res'), scPills = document.getElementById('bd-scan-pills');
  var norm = function (s) { return String(s || '').toLowerCase().replace(/[\s\-\/_.#]/g, ''); };
  var hiSc = function (sc, q) {   // highlight the typed part when it appears as typed
    var i = String(sc).toLowerCase().indexOf(String(q).toLowerCase().trim()), L = String(q).trim().length;
    return i < 0 || !L ? esc(sc) : esc(sc.slice(0, i)) + '<mark>' + esc(sc.slice(i, i + L)) + '</mark>' + esc(sc.slice(i + L)); };
  function scanFind(q) {
    var n = norm(q), out = []; if (!n) return out;
    ALL.forEach(function (b) {
      var hit = null;
      if (b.sc && norm(b.sc).indexOf(n) >= 0) hit = { sc: b.sc, cur: true, exact: norm(b.sc) === n };
      else b.oldSc.forEach(function (o) { if (!hit && norm(o.sc).indexOf(n) >= 0) hit = { sc: o.sc, cur: false, exact: norm(o.sc) === n, o: o }; });
      if (hit) { hit.b = b; out.push(hit); }
    });
    out.sort(function (x, y) { return (y.exact - x.exact) || (y.cur - x.cur) || ((y.b.sub || 0) - (x.b.sub || 0)); });
    return out;
  }
  function scanRender() {
    if (!scQ || !scRes) return;
    var q = scQ.value, n = norm(q);
    if (!n) { scRes.innerHTML = ''; return; }
    var R = scanFind(q), shown = R.slice(0, 50);
    if (!R.length) { scRes.innerHTML = '<div style="padding:8px 2px;font-size:13px;color:#B0281A">No bill with a Scan ID matching “' + esc(q.trim()) + '”. Check the number, or the bill may have been paid before this financial year.</div>'; return; }
    var h = '<div style="font-size:12.5px;color:#4F5B55;margin-bottom:6px"><b>' + R.length + (R.length === 1 ? ' bill' : ' bills') + '</b> found' + (R.length > 50 ? ' — showing the first 50, type more of the number' : '') + ' · click a bill to see its full journey' + (R.length === 1 ? ' (or press Enter)' : '') + '</div>' +
      '<table><thead><tr><th>Scan ID</th><th>ERP No.</th><th>Section</th><th>Unit ID</th><th>' + (D.mgmt ? 'School / project' : 'School / project / person') + '</th><th class="num">Amount (Rs)</th><th>Status now</th><th>To Finance</th><th class="num">Finance age</th><th>Due date</th><th>Paid on</th></tr></thead><tbody>';
    shown.forEach(function (r) {
      var b = r.b, s = statusOf(b), c = s[1] || ['#EEF1EF', '#3E4A44'];
      var scCell = '<span style="font-family:\'IBM Plex Mono\',monospace;font-weight:600">' + hiSc(r.sc, q) + '</span>' +
        (r.cur ? '' : '<div style="font-size:11.5px;color:#B0281A">old Scan ID · returned ' + dmy(dn(r.o.ret)) + ' · now ' + (b.sc ? esc(b.sc) : 'not resubmitted yet') + '</div>');
      h += '<tr class="bd-row" data-act="scanbill" data-v="' + b.i + '" tabindex="0"><td>' + scCell + '</td><td style="font-family:\'IBM Plex Mono\',monospace">' + esc(b.erp) + '</td><td>' + esc(SHORT[b.sec]) + '</td><td>' + esc(b.unit) + '</td><td>' + esc(b.name) + '</td>' +
        '<td class="num" style="font-weight:600">' + full(b.amt) + '</td><td><span class="bd-chip" style="background:' + c[0] + ';color:' + c[1] + '">' + esc(s[0]) + '</span>' + (b.urgent && b.st !== 'P' ? ' <span class="bd-chip" style="background:#C0392B;color:#FFFFFF;border-radius:6px">URGENT</span>' : '') + '</td>' +
        '<td>' + dmy(b.sub) + '</td><td class="num">' + (b.fin === null ? '—' : b.fin + ' WD') + '</td><td>' + (b.due ? dmy(b.due) : '—') + '</td><td>' + dmy(b.pay) + '</td></tr>';
    });
    scRes.innerHTML = h + '</tbody></table>';
  }
  function scanPills() {
    if (!scPills) return;
    var k = sets(st.sec).noScan.length;
    scPills.innerHTML = '<button type="button" class="bd-pill bd-click"' + open('noScan', 'In Finance without a Scan ID') + (k ? ' style="color:#B0281A;border-color:#E5B2AA;background:#FBECE9"' : '') + '>In Finance without Scan ID: ' + k + '</button>';
  }
  if (scQ) {
    scQ.addEventListener('input', scanRender);
    scQ.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); var R = scanFind(scQ.value);
      if (R.length === 1 || (R.length && R[0].exact && !(R[1] && R[1].exact))) { st.drill = { key: '_one', title: 'Bill', s: null, bill: R[0].b.i, q: '' }; renderDrill(); } });
    if (scRes) scRes.addEventListener('keydown', function (e) { var t = e.target.closest('tr[data-act="scanbill"]'); if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); t.click(); } });
    if (D.scan) { scQ.value = D.scan; scanRender(); }
  }
  root.addEventListener('click', onClick);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && st.drill) { st.drill = null; renderDrill(); } });
  renderTabs(); renderMain(); scanPills();
  if (D.open) { var pr = D.open.split(':'), f = ALL.filter(function (b) { return b.k === pr[0] && String(b.id) === pr[1]; })[0];
    if (f) { st.drill = { key: '_one', title: 'Bill', s: null, bill: f.i, q: '' }; renderDrill(); }
    if (window.history && history.replaceState) history.replaceState(null, '', location.href.replace(/([?&])open=[^&]*(&|$)/, '$1').replace(/[?&]$/, '')); }
})();
