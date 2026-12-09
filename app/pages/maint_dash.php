<?php
/** R&M Dashboard (v2.66.0; replaces the earlier R&M dashboard) — School Building R&M from a cost-management view: budget, L.E, awarded, billed, paid, outstanding;
 *  project status; LOA completion aging in CALENDAR days; contractor-wise monitoring; drill-down to every project and bill.
 *  READ-ONLY: reads the existing R&M projects, LOA letters, bills and budget. Nothing is changed or deleted. Same formulas as the L.E pages:
 *  L.E = PR amount, or the actual cost of all bills once the project is Closed. Remaining budget = Budget − L.E.
 *  Committed completion date = the date on the project's LOA letter (typed on the letter, else LOA date + 3 months — as printed).
 *  On time = final bill received in Engineering (HO receiving date) within 14 days after the committed completion date (or earlier). */
$fyNow = cur_fy();
$mgmt = role() === 'management'; $admin = is_admin();
$PJ = rows('SELECT * FROM v_maint_projects ORDER BY id');   // merged (old Special Projects) entries are already left out by the view
/* LOA letter values: one letter per LOA No. (and year), kept on the first project of that LOA No. */
$DOC = []; foreach (rows("SELECT ref_id, data FROM bill_docs WHERE entity = 'rm_loa'") as $d) $DOC[(int)$d['ref_id']] = json_decode((string)$d['data'], true) ?: [];
$FIRST = [];
foreach ($PJ as $p) { if ((int)$p['is_fund']) continue; $k = strtolower(trim((string)$p['loa_no'])); if ($k === '') continue; $g = $k . '|' . $p['financial_year']; if (!isset($FIRST[$g])) $FIRST[$g] = $p; }
/* bills (entered ones only) */
$BL = [];
$TL = ['running' => 'Running Bill', 'final' => 'Final Bill', 'material' => 'Material Bill', 'ofm' => 'OFM Bill', 'consultancy' => 'Consultancy Bill', 'solar_maint' => 'Solar Maintenance Bill', 'escalation' => 'Escalation Bill', 'retention' => 'Retention Bill'];
$SC = ['Invoice Received' => 'S', 'In Queue at HO' => 'H', 'With Accounts' => 'A', 'In Process with Finance' => 'F', 'Paid' => 'P'];
$OFL = ofm_ledgers();   // OFM material: issued, paid to supplier, recovered from contractor bills
foreach (rows('SELECT id, maint_project_id, bill_type, bill_ref, erp_no, invoice_ref, invoice_date, ho_receiving_date, submission_date, payment_date, stage, total_amount, supplier_name, ' . ofm_col() . ' od FROM maint_bills WHERE stage IS NOT NULL ORDER BY id') as $b)
    $BL[(int)$b['maint_project_id']][] = ['id' => (int)$b['id'], 'e' => (string)($b['erp_no'] ?: $b['bill_ref']), 't' => $TL[$b['bill_type']] ?? ucfirst((string)$b['bill_type']), 'k' => (string)$b['bill_type'],
        'a' => round((float)$b['total_amount'], 2), 'st' => $SC[$b['stage']] ?? 'S', 'i' => $b['invoice_date'], 'h' => $b['ho_receiving_date'], 's' => $b['submission_date'], 'p' => $b['payment_date'],
        'r' => (string)$b['invoice_ref'], 'c' => $mgmt ? '' : (string)$b['supplier_name'], 'l' => $mgmt ? '' : url('maint_bill', ['id' => $b['id']]), 'od' => round((float)$b['od'], 2)];
$UNITS = []; foreach (maint_split($PJ) as $r) $UNITS[(int)$r['id']] = ($UNITS[(int)$r['id']] ?? 0) + (int)($r['_n'] ?? 1);   // Unit IDs, same rule as the R&M Dashboard / L.E
$OUT = [];
foreach ($PJ as $p) {
    $id = (int)$p['id']; $k = strtolower(trim((string)$p['loa_no'])); $f = $k !== '' && !(int)$p['is_fund'] ? ($FIRST[$k . '|' . $p['financial_year']] ?? $p) : null;
    $d = $f ? ($DOC[(int)$f['id']] ?? []) : [];
    $ld = !empty($d['loa_date']) ? (string)$d['loa_date'] : ($p['loa_date'] ? (string)$p['loa_date'] : null);
    $cd = null; $cds = '';
    if (!empty($d['completion_date'])) { $cd = (string)$d['completion_date']; $cds = 'letter'; }
    elseif ($f && $f['loa_date']) { $cd = date('Y-m-d', strtotime($f['loa_date'] . ' +3 months')); $cds = 'auto'; }
    $bills = $BL[$id] ?? [];
    $fin = null; foreach ($bills as $b) if ($b['k'] === 'final') { $x = $b['h'] ?: ($b['s'] ?: ($b['p'] ?: $b['i'])); if ($x && ($fin === null || $x < $fin)) $fin = $x; }   // final bill received in Engineering (HO receiving date)
    $ox = $OFL[$id] ?? null; $ofm = $ox !== null || (bool)array_filter($bills, fn($b) => $b['k'] === 'ofm');
    $of = $ox ? ['st' => $ox['st'], 'is' => round($ox['issued'], 2), 'sb' => round($ox['sup_billed'], 2), 'sp' => round($ox['sup_paid'], 2), 'rc' => round($ox['rec'], 2), 'bl' => $ox['bal'], 'ss' => $ox['sup_state'],
                 'lb' => $ox['label'], 'src' => $ox['basis_src'], 'n' => count(array_filter($ox['issues'], fn($o) => $o['status'] === 'active'))] : null;
    $OUT[] = ['id' => $id, 'sn' => (int)$p['serial_no'], 'fy' => (string)$p['financial_year'], 'n' => trim((string)($p['campus'] ?: $p['manual_campus'])) ?: '—', 'sch' => (string)$p['school_ids'], 'u' => (string)$p['unit_ids'],
        'rg' => trim((string)($p['region'] ?: $p['manual_region'])), 'cat' => (string)$p['budget_category'], 'g' => (string)$p['budget_group'], 'ds' => (string)$p['remarks'], 'c' => $mgmt ? '' : trim((string)$p['contractor_name']),
        'loa' => (string)$p['loa_no'], 'ld' => $ld, 'cd' => $cd, 'cds' => $cds, 'st' => (string)$p['status'], 'fd' => (int)$p['is_fund'], 'aw' => round((float)$p['award_total'], 2), 'le' => round((float)$p['le_amount'], 2),
        'pr' => round((float)$p['pr_amount'], 2), 'un' => (int)($UNITS[$id] ?? 1), 'fin' => $fin, 'ofm' => $ofm, 'of' => $of, 'b' => $bills, 'l' => $mgmt ? '' : url('maint_project', ['id' => $id])];
}
/* budget per year (Engineering / Regional, same split as the L.E pages) */
$BUD = [];
foreach (rows("SELECT financial_year, subgroup, amount, orig_amount FROM budget_heads WHERE grp = 'maintenance'") as $h) {
    $y = (string)$h['financial_year']; $BUD[$y] ??= ['eng' => 0.0, 'reg' => 0.0, 'orig' => 0.0, 'rev' => false];
    $BUD[$y][stripos((string)$h['subgroup'], 'regional') !== false ? 'reg' : 'eng'] += (float)$h['amount'];
    if ($h['orig_amount'] !== null) { $BUD[$y]['orig'] += (float)$h['orig_amount']; $BUD[$y]['rev'] = true; }
}
$DATA = ['today' => date('Y-m-d'), 'fy' => $fyNow, 'fys' => fy_list(), 'p' => $OUT, 'bud' => $BUD, 'mgmt' => $mgmt, 'admin' => $admin,
         'le' => url('maint_le', ['fy' => $fyNow]), 'list' => $mgmt ? '' : url('maint_projects'), 'ofmlog' => $mgmt || !ofm_ready() ? '' : url('ofm_log'), 'ofmReady' => ofm_ready()];
$json = json_encode($DATA, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
ob_start(); ?>
<style>
#rc{--g:#1D6D52;--g2:#088C45;--o:#F6921E;--r:#C0392B;--ink:#26302B;--soft:#4F5B55;--line:#D5DDD8;--line2:#E6ECE8;color:var(--ink)}
#rc button{font:inherit;color:inherit}
#rc .rc-note{background:#FFFFFF;border:1px solid var(--line);border-left:4px solid var(--o);border-radius:10px;padding:8px 12px;font-size:12.5px;color:var(--soft);margin-bottom:12px}
#rc .rc-filters{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;background:#FFFFFF;border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin-bottom:6px}
#rc .rc-filters label{display:flex;flex-direction:column;gap:3px;font-size:11.5px;font-weight:600;color:var(--soft)}
#rc .rc-filters select,#rc .rc-filters input{border:1px solid var(--line);border-radius:8px;padding:6px 8px;font:inherit;font-size:13px;background:#FFFFFF;min-width:120px;max-width:210px}
#rc .rc-h{margin:20px 0 8px;font-size:15px;font-weight:600;color:var(--g);display:flex;gap:10px;align-items:baseline;flex-wrap:wrap}
#rc .rc-h small{font-weight:400;color:var(--soft);font-size:12px}
#rc .rc-h .num{display:inline-flex;width:22px;height:22px;border-radius:11px;background:var(--g);color:#FFFFFF;font-size:12px;align-items:center;justify-content:center}
#rc .rc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:12px}
#rc .rc-g4{grid-template-columns:repeat(4,minmax(0,1fr))} #rc .rc-g3{grid-template-columns:repeat(3,minmax(0,1fr))}
@media (max-width:900px){#rc .rc-g4,#rc .rc-g3{grid-template-columns:repeat(2,minmax(0,1fr))}}
#rc .rc-click{cursor:pointer;transition:box-shadow .15s,border-color .15s}
#rc .rc-click:hover{border-color:var(--g2)!important;box-shadow:0 3px 12px rgba(8,140,69,.16)}
#rc .rc-click:focus-visible{outline:3px solid var(--o);outline-offset:2px}
#rc .rc-card{display:flex;flex-direction:column;gap:2px;text-align:left;background:#FFFFFF;border:1px solid var(--line);border-radius:12px;padding:12px 14px;min-height:104px}
#rc .rc-card .l{font-size:12.5px;font-weight:500;color:var(--soft)}
#rc .rc-card .n{font-size:26px;font-weight:700;line-height:1.2;color:var(--g)}
#rc .rc-card .a{font-size:12.5px;color:var(--soft)}
#rc .rc-card .f{font-size:11.5px;color:#5E6A64}
#rc .rc-card.red{background:#FBECE9;border-color:#E5B2AA} #rc .rc-card.red .n{color:#B0281A}
#rc .rc-card.amb{background:#FEF4E6;border-color:#F3CE9A} #rc .rc-card.amb .n{color:#B05E05}
#rc .rc-card.grn .n{color:var(--g2)} #rc .rc-card.blu .n{color:#2E6F9E} #rc .rc-card.gry .n{color:#4F5B55}
#rc .rc-panel{background:#FFFFFF;border:1px solid var(--line);border-radius:12px;padding:14px 16px}
#rc .rc-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(440px,100%),1fr));gap:14px}
#rc .rc-bar{display:flex;height:30px;border-radius:8px;overflow:hidden;background:var(--line2)}
#rc .rc-seg{border:0;padding:0;cursor:pointer;min-width:0}
#rc .rc-seg:hover{filter:brightness(.9)}
#rc .rc-leg{display:flex;align-items:center;gap:9px;background:#FFFFFF;border:1px solid var(--line2);border-radius:10px;padding:7px 10px;text-align:left}
#rc .rc-dot{width:12px;height:12px;border-radius:6px;flex:none}
#rc table.rc-t{width:100%;border-collapse:collapse;font-size:12.5px}
#rc table.rc-t th{font-size:11.5px;color:#5E6A64;font-weight:600;padding:7px 6px;text-align:left;background:#F2F6F3;white-space:nowrap}
#rc table.rc-t td{padding:6px 6px;border-top:1px solid #EEF1EF;vertical-align:top}
#rc table.rc-t .num{text-align:right;white-space:nowrap}
#rc table.rc-t tr.rc-row{cursor:pointer} #rc table.rc-t tr.rc-row:hover td{background:#F2F7F4}
#rc .rc-cell{border:1px solid var(--line2);background:#FFFFFF;border-radius:7px;padding:3px 8px;font-weight:600;min-width:34px;cursor:pointer}
#rc .rc-cell.red{border-color:#E5B2AA;background:#FBECE9;color:#B0281A} #rc .rc-cell.amb{border-color:#F3CE9A;background:#FEF4E6;color:#B05E05}
#rc .rc-cell:disabled{opacity:.45;cursor:default}
#rc .rc-chip{display:inline-block;border-radius:999px;padding:2px 9px;font-weight:600;font-size:11.5px;white-space:nowrap}
#rc .rc-hbar{display:flex;align-items:center;gap:8px;font-size:12.5px;padding:4px 0;background:none;border:0;width:100%;text-align:left}
#rc .rc-hbar .t{width:170px;flex:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
#rc .rc-hbar .b{flex:1;display:flex;height:16px;border-radius:4px;overflow:hidden;background:#EEF1EF}
#rc .rc-hbar .v{width:92px;flex:none;text-align:right;font-weight:600}
#rc .rc-donut{width:150px;height:150px;border-radius:50%;flex:none;position:relative}
#rc .rc-donut::after{content:'';position:absolute;inset:26px;background:#FFFFFF;border-radius:50%}
#rc .rc-donut span{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;z-index:1;font-size:12px;color:#5E6A64;text-align:center}
#rc .rc-donut b{font-size:19px;color:var(--ink)}
#rc .rc-fbtn{border:1px solid var(--line);background:#F5F7F5;border-radius:8px;padding:7px 12px;cursor:pointer;font-size:13px}
#rc .rc-hero{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin:12px 0 4px}
@media (max-width:1100px){#rc .rc-hero{grid-template-columns:repeat(3,minmax(0,1fr))}}
#rc .rc-kpi{display:flex;flex-direction:column;gap:2px;text-align:left;background:#FFFFFF;border:1px solid var(--line);border-left:4px solid var(--g);border-radius:0;padding:10px 12px;min-height:84px}
#rc .rc-kpi .l{font-size:12px;color:var(--soft);font-weight:500} #rc .rc-kpi .n{font-size:23px;font-weight:700;line-height:1.2;color:var(--ink)} #rc .rc-kpi .s{font-size:11.5px;color:#5E6A64}
#rc .rc-kpi.blu{border-left-color:#2E6F9E} #rc .rc-kpi.grn{border-left-color:#088C45} #rc .rc-kpi.amb{border-left-color:#E59B2B;background:#FFFBF4} #rc .rc-kpi.red{border-left-color:#C0392B;background:#FFF7F6} #rc .rc-kpi.red .n{color:#B0281A}
#rc .rc-hint{font-size:11.5px;color:#5E6A64;margin:2px 0 0}
#rc .rc-row2{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin-top:14px}
#rc .rc-row2 > .w3{grid-column:span 3} #rc .rc-row2 > .w2{grid-column:span 2}
@media (max-width:1100px){#rc .rc-row2{grid-template-columns:1fr} #rc .rc-row2 > .w3,#rc .rc-row2 > .w2{grid-column:auto}}
#rc .rc-box{background:#FFFFFF;border:1px solid var(--line);border-radius:12px;padding:14px 16px;min-width:0;margin-top:14px} #rc .rc-row2 > .rc-box{margin-top:0}
#rc .rc-bh{display:flex;flex-direction:column;gap:2px;margin-bottom:10px} #rc .rc-bh > span{font-size:15px;font-weight:600;color:var(--g)} #rc .rc-bh small{font-size:11.5px;color:#5E6A64}
#rc .rc-cv{position:relative;width:100%}
#rc .rc-donut-wrap{position:relative} #rc .rc-dc{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none} #rc .rc-dc b{font-size:24px} #rc .rc-dc span{font-size:12px;color:#5E6A64}
#rc .rc-legend{display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:10px;font-size:12.5px} #rc .rc-legend span,#rc .rc-lg{display:inline-flex;align-items:center;gap:6px} #rc .rc-legend i,#rc .rc-lg i{width:11px;height:11px;border-radius:3px;display:inline-block;flex:none}
#rc .rc-lg{border:1px solid var(--line2);background:#FFFFFF;border-radius:8px;padding:5px 9px;font-size:12.5px} #rc .rc-lg b{margin-left:2px}
#rc .rc-strip{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px} #rc .rc-strip .rc-lg{flex-direction:row;flex-wrap:wrap}
#rc .rc-meter{height:6px;border-radius:3px;background:#E6ECE8;overflow:hidden;margin:4px 0 2px;max-width:220px} #rc .rc-meter i{display:block;height:100%}
#rc .rc-mini{display:block;font-size:11px;color:#5E6A64;font-weight:400}
#rc .rc-scroll{overflow:auto;max-height:340px}
#rc .rc-z{color:#B9C2BD}
#rc .rc-tag{display:inline-block;border-radius:999px;padding:1px 8px;font-size:11.5px;font-weight:600;white-space:nowrap} #rc .rc-tag.red{background:#FBECE9;color:#B0281A} #rc .rc-tag.amb{background:#FEF4E6;color:#B05E05} #rc .rc-tag.grn{background:#E3F2EA;color:#0B6B37}
#rc .rc-alerts{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px} #rc .rc-alerts .rc-kpi{min-height:72px} #rc .rc-alerts .rc-kpi .n{font-size:20px}
#rc .rc-two-mini{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px} @media (max-width:700px){#rc .rc-two-mini{grid-template-columns:1fr}}
#rc .rc-sub{font-size:12.5px;font-weight:600;color:var(--soft);margin-bottom:4px;display:flex;gap:8px;align-items:baseline}
#rc .rc-li{display:flex;justify-content:space-between;gap:8px;align-items:center;padding:6px 4px;border-top:1px solid #EEF1EF;font-size:12.5px;cursor:pointer} #rc .rc-li:hover{background:#F2F7F4}
#rc .rc-link{border:0;background:none;padding:0;color:var(--g);font-weight:600;font-size:12px;cursor:pointer;text-decoration:underline}
#rc .rc-search{width:100%;max-width:340px;border:1px solid var(--line);border-radius:8px;padding:7px 10px;margin-bottom:8px;font:inherit;font-size:13px}
#rc .rc-sort{border:0;background:none;padding:0;font:inherit;font-weight:600;color:#5E6A64;cursor:pointer} #rc .rc-sort.on{color:var(--g)}
#rc .rc-a{color:var(--g);text-decoration:underline}
#rc table.rc-t tr.tot td{font-weight:700;background:#F2F6F3}
#rc table.rc-t thead th{position:sticky;top:0;z-index:1}
#rc-dr .rc-hero{display:grid;gap:10px} #rc-dr .rc-kpi{display:flex;flex-direction:column;gap:2px;background:#FFFFFF;border:1px solid var(--line);border-left:4px solid var(--g);padding:10px 12px}
#rc-dr .rc-kpi .l{font-size:12px;color:var(--soft)} #rc-dr .rc-kpi .n{font-size:21px;font-weight:700} #rc-dr .rc-kpi .s{font-size:11.5px;color:#5E6A64}
#rc-dr .rc-kpi.grn{border-left-color:#088C45} #rc-dr .rc-kpi.amb{border-left-color:#E59B2B} #rc-dr .rc-kpi.red{border-left-color:#C0392B} #rc-dr .rc-kpi.red .n{color:#B0281A} #rc-dr .rc-kpi.blu{border-left-color:#2E6F9E}
#rc-dr .rc-sub{font-size:13px;font-weight:600;color:var(--soft)} #rc-dr .rc-chip{display:inline-block;border-radius:999px;padding:2px 9px;font-weight:600;font-size:11.5px;white-space:nowrap}
#rc .rc-foot{font-size:11.5px;color:var(--soft);margin-top:16px;line-height:1.55}
#rc-dr{position:fixed;top:0;right:0;bottom:0;left:0;z-index:200;display:none;background:rgba(18,32,25,.42)}
#rc-dr.open{display:flex}
#rc-dr .rc-side{width:min(1280px,100%);background:#FFFFFF;display:flex;flex-direction:column;box-shadow:-8px 0 30px rgba(0,0,0,.18);margin-left:auto}
#rc-dr .rc-dh{padding:14px 20px;border-bottom:1px solid var(--line);display:flex;gap:12px;justify-content:space-between;align-items:flex-start;flex-wrap:wrap}
#rc-dr .rc-db{overflow:auto;flex:1}
#rc-dr .rc-btn{border:1px solid var(--line);background:#F5F7F5;border-radius:8px;padding:7px 12px;font-size:13px;cursor:pointer;text-decoration:none;color:var(--ink);display:inline-block}
#rc-dr .rc-btn.pri{background:var(--g);border-color:var(--g);color:#FFFFFF;font-weight:600}
#rc-dr .rc-back{border:1px solid var(--g);background:#FFFFFF;color:var(--g);border-radius:999px;padding:4px 12px;font-size:12.5px;font-weight:600;cursor:pointer;margin-bottom:6px}
#rc-dr table.rc-l{width:100%;border-collapse:collapse;font-size:12.5px;white-space:nowrap}
#rc-dr table.rc-l thead th{position:sticky;top:0;background:#EEF3F0;z-index:1;text-align:left;padding:8px 9px}
#rc-dr table.rc-l td{padding:7px 9px;border-bottom:1px solid #EEF1EF}
#rc-dr table.rc-l tr.rc-row{cursor:pointer} #rc-dr table.rc-l tr.rc-row:hover td{background:#F2F7F4}
#rc-dr .num{text-align:right}
#rc-dr .rc-fact{background:#F7F9F8;border:1px solid var(--line2);border-radius:10px;padding:9px 12px}
#rc-dr .rc-fact div:first-child{font-size:12px;color:#5E6A64} #rc-dr .rc-fact div:last-child{font-size:14px;font-weight:600;margin-top:2px;white-space:normal}
@media print{#rc-dr{display:none!important}}
</style>
<div id="rc">
  <div class="rc-note">This dashboard only shows R&amp;M projects and bills — nothing can be changed or deleted here. <b>Click any number, bar or row</b> to see the projects or bills behind it. Filters change every number on the page.</div>
  <div class="rc-filters" id="rc-f"></div>
  <div id="rc-main"></div>
  <div id="rc-dr" role="dialog" aria-modal="true" aria-label="Projects"></div>
</div>
<script type="application/json" id="rc-data"><?= $json ?></script>
<script src="assets/maint_dash.js?v=<?= APP_VERSION ?>"></script>
<?php render_page('School Building R&M Dashboard', ob_get_clean(), 'School Building R&M · budget, cost, completion and contractors · position on ' . date('D d M Y'));
