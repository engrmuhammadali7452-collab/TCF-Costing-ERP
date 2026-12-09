// TCF Cost & Accounts Control — small helpers (no framework)
document.addEventListener('click', function (e) {
  var t = e.target.closest('[data-confirm]');
  if (t && !confirm(t.getAttribute('data-confirm'))) { e.preventDefault(); }
});
// Format amount inputs with thousands separators when leaving the field
document.addEventListener('blur', function (e) {
  var el = e.target;
  if (el.matches && el.matches('input.mono[inputmode="decimal"]') && !el.readOnly && el.value.trim() !== '') {
    var n = Number(el.value.replace(/,/g, ''));
    if (!isNaN(n)) el.value = n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  }
}, true);
// Charts: <canvas data-chart='{...chart.js config...}'>
window.addEventListener('load', function () {
  if (!window.Chart) {
    // Chart library unavailable (offline / blocked CDN): draw simple bars instead
    document.querySelectorAll('canvas[data-chart]').forEach(function (c) {
      try {
        var cfg = JSON.parse(c.getAttribute('data-chart')), labels = cfg.data.labels, vals = cfg.data.datasets[0].data;
        var max = Math.max.apply(null, vals.concat([1])), html = '';
        labels.forEach(function (l, i) {
          html += '<div style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:12px"><span style="width:90px">' + l + '</span>' +
            '<span style="flex:1;background:#EFEBE0;height:12px"><span style="display:block;height:12px;background:#1F3864;width:' + (vals[i] / max * 100) + '%"></span></span>' +
            '<span class="mono" style="width:40px;text-align:right">' + vals[i] + '</span></div>';
        });
        var d = document.createElement('div'); d.innerHTML = html; c.replaceWith(d);
      } catch (err) { console.error(err); }
    });
    return;
  }
  Chart.defaults.font.family = "'IBM Plex Sans', system-ui, sans-serif";
  Chart.defaults.color = '#5B6472';
  document.querySelectorAll('canvas[data-chart]').forEach(function (c) {
    try { new Chart(c, JSON.parse(c.getAttribute('data-chart'))); } catch (err) { console.error(err); }
  });
});

// v2.16 — multi-select filters: one open at a time, close when clicking outside, Clear button
document.addEventListener('click', function (e) {
  var c = e.target.closest('.mclear');
  if (c) { e.preventDefault(); var d = c.closest('details'); d.querySelectorAll('input[type=checkbox]').forEach(function (x) { x.checked = false; }); d.closest('form').submit(); return; }
  document.querySelectorAll('.msel details[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
// v2.16 — Back: come back to the same place on the page (same filters are in the address), not the top
(function () {
  var key = 'tcf-scroll:' + location.pathname + location.search;
  try { if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; } catch (e) {}
  function save() { try { sessionStorage.setItem(key, String(window.scrollY || document.documentElement.scrollTop || 0)); } catch (e) {} }
  window.addEventListener('pagehide', save); window.addEventListener('beforeunload', save);
  document.addEventListener('click', function (e) { if (e.target.closest('a,button')) save(); }, true);
  function restore() {
    var nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || null;
    var type = nav ? nav.type : '';
    if (type !== 'back_forward' && type !== 'reload') return;
    var y = 0; try { y = parseInt(sessionStorage.getItem(key) || '0', 10) || 0; } catch (e) {}
    if (y > 0) { window.scrollTo(0, y); setTimeout(function () { window.scrollTo(0, y); }, 150); setTimeout(function () { window.scrollTo(0, y); }, 500); }
  }
  window.addEventListener('pageshow', restore);
})();

/* ---------- Calculator in every amount box: type 2400000+360000, 1250000*5%, (800000-50000)/2 or start with = ; the answer is filled in when you leave the box ---------- */
(function () {
  var SEL = 'input[inputmode="decimal"], input.mono:not(.search), input[data-calc]';
  function calc(src) {
    var s = String(src).replace(/^\s*=/, '').replace(/[,\s]/g, '').replace(/[x×]/gi, '*').replace(/÷/g, '/'), i = 0;
    if (s === '' || !/^[0-9+\-*\/().%]+$/.test(s)) return null;
    function num() {
      var m = /^(\d+\.?\d*|\.\d+)/.exec(s.slice(i)); if (!m) throw 0;
      i += m[0].length; var v = parseFloat(m[0]), p = false;
      if (s.charAt(i) === '%') { i++; v = v / 100; p = true; }
      return {v: v, p: p};
    }
    function factor() {
      var c = s.charAt(i);
      if (c === '-') { i++; var f = factor(); return {v: -f.v, p: f.p}; }
      if (c === '+') { i++; return factor(); }
      if (c === '(') { i++; var e = expr(); if (s.charAt(i) !== ')') throw 0; i++; if (s.charAt(i) === '%') { i++; return {v: e / 100, p: true}; } return {v: e, p: false}; }
      return num();
    }
    function term() {
      var l = factor(), single = true;
      while (i < s.length && (s.charAt(i) === '*' || s.charAt(i) === '/')) {
        var op = s.charAt(i++), r = factor(); single = false;
        if (op === '/' && r.v === 0) throw 0;
        l = {v: op === '*' ? l.v * r.v : l.v / r.v, p: false};
      }
      return {v: l.v, p: single && l.p};
    }
    function expr() {
      var l = term().v;
      while (i < s.length && (s.charAt(i) === '+' || s.charAt(i) === '-')) {
        var op = s.charAt(i++), r = term(), x = r.p ? l * r.v : r.v;   // 1000+5% = 1050, like a calculator
        l = op === '+' ? l + x : l - x;
      }
      return l;
    }
    try { var v = expr(); if (i !== s.length || !isFinite(v)) return null; return Math.round(v * 100) / 100; } catch (e) { return null; }
  }
  function isPlain(v) { return /^\s*-?[\d,]*\.?\d*\s*%?\s*$/.test(v); }
  function fmt(n) { return n.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2}); }
  function run(el) {
    if (!el || !el.matches || !el.matches(SEL) || el.readOnly || el.disabled) return true;
    var v = el.value;
    if (v.trim() === '' || (isPlain(v) && v.trim().charAt(0) !== '=')) { el.style.outline = ''; return true; }
    var r = calc(v);
    if (r === null) { el.style.outline = '2px solid #b3261e'; el.title = 'This cannot be calculated — check the sum. Use + - * / ( ) and %.'; return false; }
    el.setAttribute('data-expr', v.trim()); el.setAttribute('data-res', fmt(r));
    el.value = fmt(r); el.style.outline = '2px solid #1D6D52'; el.title = 'Calculated from: ' + v.trim().replace(/^=/, '');
    setTimeout(function () { el.style.outline = ''; }, 1200);
    el.dispatchEvent(new Event('input', {bubbles: true}));
    return true;
  }
  document.addEventListener('change', function (e) { run(e.target); }, true);
  document.addEventListener('focusout', function (e) { run(e.target); }, true);
  document.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches && e.target.matches(SEL)) run(e.target); }, true);
  document.addEventListener('focusin', function (e) {   // like Excel: going back into the box shows the sum that was typed
    var el = e.target; if (!el.matches || !el.matches(SEL) || el.readOnly) return;
    if (el.getAttribute('data-expr') && parseFloat(el.value.replace(/,/g, '')) === parseFloat(String(el.getAttribute('data-res')).replace(/,/g, ''))) { el.value = el.getAttribute('data-expr'); try { el.select(); } catch (x) {} }
  });
  document.addEventListener('submit', function (e) {
    var bad = null;
    e.target.querySelectorAll(SEL).forEach(function (el) { if (!run(el) && !bad) bad = el; });
    if (bad) { e.preventDefault(); e.stopPropagation(); bad.focus(); }
  }, true);
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll(SEL).forEach(function (el) { if (!el.readOnly && !el.disabled && !el.title) el.title = 'You can calculate here: 2400000+360000  ·  1250000*5%  ·  (800000-50000)/2'; });
  });
})();

/* ---------- Full screen for dashboards, trackers and L.E ---------- */
(function () {
  var b = document.getElementById('fsBtn'); if (!b) return;
  var K = 'tcf-fs';
  function on() { return document.body.classList.contains('fs'); }
  function set(v, real) {
    document.body.classList.toggle('fs', v); b.innerHTML = v ? '&#x2715; Exit full screen' : '&#x26F6; Full screen';
    try { sessionStorage.setItem(K, v ? '1' : ''); } catch (e) {}
    var el = document.getElementById('shell') || document.documentElement;
    try {
      if (real && v && !document.fullscreenElement && el.requestFullscreen) el.requestFullscreen().catch(function () {});
      if (real && !v && document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
    } catch (e) {}
    window.dispatchEvent(new Event('resize'));   // charts take the new width
  }
  b.addEventListener('click', function () { set(!on(), true); });
  document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && on()) set(false, false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && on()) set(false, true); });
  try { if (sessionStorage.getItem(K) === '1') set(true, false); } catch (e) {}   // stays wide when a filter is applied or the page changes
})();

/* ---------- Contractor names are typed without "M/S" ---------- */
document.addEventListener('change', function (e) {
  var el = e.target; if (!el.matches || !el.matches('input[list^="dl_"]')) return;
  var v = el.value.replace(/^\s*M\s*\/\s*S\b\.?\s*/i, ''); if (v !== el.value) el.value = v;
}, true);
