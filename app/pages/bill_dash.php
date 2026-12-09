<?php
/** Billing Dashboard (v2.65.8; holidays, urgent payments and alerts v2.65.9) — all four sections in one view, made for management.
 *  READ-ONLY for bills: it never changes, cancels or deletes a bill. The only thing it saves is an URGENT mark (own table, with history).
 *  Click any number → split by section → the list of bills → one bill's full journey.
 *  Finance timeline (SLA): 7 working days after the Finance submission date (submission day = day 0).
 *  Working days skip the weekend days in Settings and the Holidays list. Shared rules: app/lib/BillSla.php. */
$fy = (string)setting('current_fy', '2026-27'); [$f0, $f1] = fy_range($fy);
$today = date('Y-m-d');
$mgmt = role() === 'management'; $admin = is_admin();

/* Mark / remove URGENT (v2.65.9) — Irfan, Ammad, Abbas, Admin. Writes only to urgent_marks (with history); the bill itself is not touched. */
if (is_post() && in_array((string)post('action'), ['urgent_mark', 'urgent_clear'], true)) {
    $ent = (string)post('entity'); $id = (int)post('id'); $reason = trim((string)post('reason'));
    $back = fn() => redirect('bill_dash', ['open' => $ent . ':' . $id]);
    if (!sla_can_mark()) { flash('Only Irfan, Ammad, Abbas or Admin can mark a payment urgent.', 'err'); $back(); }
    $T = ['bill' => 'bills', 'solar_bill' => 'solar_project_bills', 'maint_bill' => 'maint_bills', 'opex_claim' => 'opex_claims'];
    if (!isset($T[$ent])) { flash('Unknown bill.', 'err'); redirect('bill_dash'); }
    $b = row('SELECT id, payment_date FROM ' . $T[$ent] . ' WHERE id = ?', [$id]);
    if (!$b) { flash('Bill not found.', 'err'); redirect('bill_dash'); }
    $open = row('SELECT id FROM urgent_marks WHERE entity = ? AND bill_id = ? AND cleared_at IS NULL ORDER BY id DESC LIMIT 1', [$ent, $id]);
    if (mb_strlen($reason) < 3) { flash('Please write a short reason.', 'err'); $back(); }
    $reason = mb_substr($reason, 0, 300);
    if (post('action') === 'urgent_mark') {
        if ($b['payment_date']) flash('This bill is already paid.', 'warn');
        elseif ($open) flash('This bill is already marked urgent.', 'warn');
        else { q('INSERT INTO urgent_marks (entity, bill_id, mark_date, reason, marked_by) VALUES (?,?,?,?,?)', [$ent, $id, $today, $reason, uid()]);
               audit($ent, $id, 'update', 'urgent', null, 'URGENT: ' . $reason); flash('Marked URGENT. The ' . sla_u() . '-working-day clock starts today (or on the Finance submission day, if later).'); }
    } else {
        if (!$open) flash('This bill is not marked urgent.', 'warn');
        else { q('UPDATE urgent_marks SET cleared_at = NOW(), cleared_by = ?, clear_reason = ? WHERE id = ? AND cleared_at IS NULL', [uid(), $reason, $open['id']]);
               audit($ent, $id, 'update', 'urgent', 'URGENT', 'removed: ' . $reason); flash('Urgent mark removed. The bill follows the normal ' . sla_n() . '-working-day timeline again (history kept).'); }
    }
    $back();
}

$AGG = [];
$B = sla_bills($f0, $mgmt, $AGG);
/* v2.74.0: Scan ID tracker — old Scan IDs of bills Returned by Finance, so an old number still finds its bill. Key = entity:bill id (same as the bill list). */
$RH = [];
foreach (rows("SELECT entity, bill_id, round_no, submission_date, scan_id, returned_date FROM bill_returns WHERE scan_id IS NOT NULL AND scan_id <> '' ORDER BY round_no") as $r)
    $RH[$r['entity'] . ':' . $r['bill_id']][] = ['sc' => trim((string)$r['scan_id']), 'n' => (int)$r['round_no'], 'sub' => $r['submission_date'] ? substr((string)$r['submission_date'], 0, 10) : null, 'ret' => substr((string)$r['returned_date'], 0, 10)];
$wkMap = ['Sun' => 0, 'Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6]; $wk = [];
foreach (explode(',', (string)setting('weekend_days', 'Sat,Sun')) as $w) { $w = ucfirst(strtolower(trim($w))); if (isset($wkMap[$w])) $wk[] = $wkMap[$w]; }
$DATA = ['today' => $today, 'f0' => $f0, 'f1' => $f1, 'fy' => $fy, 'wk' => $wk, 'hol' => array_keys(sla_holidays()), 'bills' => $B, 'agg' => $AGG, 'mgmt' => $mgmt, 'admin' => $admin,
         'N' => sla_n(), 'U' => sla_u(), 'ready' => sla_ready(), 'canMark' => sla_can_mark(), 'csrf' => sla_can_mark() ? csrf_token() : '', 'post' => url('bill_dash'), 'open' => (string)get('open', ''), 'rh' => (object)$RH, 'scan' => (string)get('scan', ''),
         'setup' => $admin ? url('sla_settings') : '',
         'lists' => $mgmt ? [] : ['np' => url('bills'), 'solar' => url('solar_list'), 'rm' => url('maint_projects'), 'opex' => url('opex_claims')]];
$json = json_encode($DATA, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
ob_start(); ?>
<?php if (role() !== 'management' && erp_docs_ready()) { $poR_ = array_filter(po_register_rows(), fn($d) => $d['pos']['open'] > 0.5); if ($poR_) echo '<div class="flash" style="margin-bottom:10px">Open POs: <b>' . count($poR_) . '</b> · still to be billed <b>' . big(array_sum(array_map(fn($d) => $d['pos']['open'], $poR_))) . '</b> — <a href="' . h(url('po_register')) . '">open the PO Register</a> to link supplier bills to their POs.</div>'; }   // v2.68.0 ?>
<?php if (!$mgmt) { $of_ = row("SELECT COUNT(*) n, IFNULL(SUM(IFNULL(total_amount, workdone_amount)),0) a, SUM(stage IN ('Invoice Received','In Queue at HO')) q, SUM(stage = 'With Accounts') w, SUM(stage = 'In Process with Finance') f,
        SUM(po_no IS NOT NULL AND po_no <> '') wp FROM bills WHERE bill_type = 'ofm' AND payment_date IS NULL AND stage IS NOT NULL");
    $op_ = row("SELECT COUNT(*) n, IFNULL(SUM(IFNULL(total_amount, workdone_amount)),0) a FROM bills WHERE bill_type = 'ofm' AND payment_date BETWEEN ? AND ?", [$f0, $f1]);
    if ((int)$of_['n'] || (int)$op_['n']) echo '<div class="flash" style="margin-bottom:10px">OFM bills (New Construction): <b>' . (int)$of_['n'] . '</b> not yet paid · <b>' . big((float)$of_['a']) . '</b> — at HO ' . (int)$of_['q'] . ' · with Accounts ' . (int)$of_['w'] . ' · in Finance ' . (int)$of_['f'] . ($of_['wp'] ? ' · ' . (int)$of_['wp'] . ' made from an ERP PO' : '') . ' · paid this year <b>' . (int)$op_['n'] . '</b> (' . big((float)$op_['a']) . '). They are counted in the New Construction section; in the bill lists the PO No. is shown after the invoice no.</div>'; }   // v2.69.0 ?>
<?php if (role() !== 'management' && function_exists('po_det_ready') && po_det_ready()) { $sw_ = row('SELECT COUNT(*) n, COALESCE(SUM(amount),0) a FROM po_bill_wait WHERE bill_id IS NULL');
    $sd_ = row("SELECT COUNT(*) n, COALESCE(SUM(b.workdone_amount),0) a FROM po_links l JOIN solar_project_bills b ON b.id = l.bill_id WHERE l.bill_src = 'sp' AND l.det_state IN ('pending','returned') AND b.payment_date IS NULL");
    if ((int)$sw_['n'] || (int)$sd_['n']) echo '<div class="flash warn" style="margin-bottom:10px">Solar bills received by Abbas, not yet with Accounts: <b>' . (int)$sw_['n'] . '</b> without a PO in the ERP (' . big((float)$sw_['a']) . ') · <b>' . (int)$sd_['n'] . '</b> tagged to a PO, items not ticked yet (' . big((float)$sd_['a']) . '). Both are in the Solar lists below as received at HO. <a href="' . h(url('po_receive')) . '">Solar PO Bills</a></div>'; }   // v2.73.0 ?>
<style>
#bd{--g:#1D6D52;--g2:#088C45;--o:#F6921E;--r:#C0392B;--ink:#26302B;--soft:#4F5B55;--line:#D5DDD8;--line2:#E6ECE8;color:var(--ink)}
#bd button{font:inherit;color:inherit}
#bd .bd-note{background:#FFFFFF;border:1px solid var(--line);border-left:4px solid var(--o);border-radius:10px;padding:8px 12px;font-size:12.5px;color:var(--soft);margin-bottom:12px}
#bd .bd-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 6px}
#bd .bd-tab{cursor:pointer;border:1px solid var(--line);background:#FFFFFF;border-radius:999px;padding:7px 15px;font-weight:600;font-size:13px}
#bd .bd-tab.on{background:var(--g);color:#FFFFFF;border-color:var(--g)}
#bd .bd-h{margin:18px 0 8px;font-size:14.5px;font-weight:600;color:var(--g)}
#bd .bd-h small{font-weight:400;color:var(--soft);font-size:12px;margin-left:6px}
#bd .bd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px}
#bd .bd-click{cursor:pointer;transition:box-shadow .15s,border-color .15s}
#bd .bd-click:hover{border-color:var(--g2)!important;box-shadow:0 3px 12px rgba(8,140,69,.16)}
#bd .bd-click:focus-visible{outline:3px solid var(--o);outline-offset:2px}
#bd .bd-card{display:flex;flex-direction:column;gap:2px;text-align:left;background:#FFFFFF;border:1px solid var(--line);border-radius:12px;padding:13px 14px;min-height:112px}
#bd .bd-card .l{font-size:12.5px;font-weight:500;color:var(--soft)}
#bd .bd-card .n{font-size:30px;font-weight:700;line-height:1.15;color:var(--g)}
#bd .bd-card .a{font-size:13px;color:var(--soft)}
#bd .bd-card .f{font-size:11.5px;color:#5E6A64}
#bd .bd-card.red{background:#FBECE9;border-color:#E5B2AA}
#bd .bd-card.red .n{color:#B0281A}
#bd .bd-card.grn .n{color:var(--g2)}
#bd .bd-panel{background:#FFFFFF;border:1px solid var(--line);border-radius:12px;padding:14px 16px}
#bd .bd-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(400px,100%),1fr));gap:14px;margin-top:14px}
#bd .bd-dl{display:flex;flex-direction:column;gap:6px;text-align:left;border-radius:12px;padding:13px 15px;border:1px solid var(--line)}
#bd .bd-bar{display:flex;height:28px;border-radius:8px;overflow:hidden;margin:14px 0 10px;background:var(--line2)}
#bd .bd-seg{border:0;padding:0;cursor:pointer}
#bd .bd-seg:hover{filter:brightness(.9)}
#bd .bd-band{display:flex;align-items:center;gap:10px;background:#FFFFFF;border:1px solid var(--line2);border-radius:10px;padding:8px 10px;text-align:left}
#bd .bd-dot{width:12px;height:12px;border-radius:6px;flex:none}
#bd .bd-pill{border-radius:999px;padding:8px 13px;font-size:12.5px;font-weight:600;background:#FFFFFF;color:var(--g);border:1px solid var(--g)}
#bd .bd-months{display:flex;gap:8px;margin-top:12px;overflow-x:auto}
#bd .bd-mth{flex:1 1 0;min-width:96px;display:flex;flex-direction:column;align-items:center;gap:5px;background:#FFFFFF;border:1px solid transparent;border-radius:10px;padding:8px 4px}
#bd .bd-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:12px}
#bd .bd-legend span{display:inline-flex;gap:6px;align-items:center}
#bd .bd-legend i{width:12px;height:12px;border-radius:3px;display:inline-block}
#bd .bd-pipe{flex:1 1 100px;display:flex;flex-direction:column;gap:2px;text-align:left;border-radius:12px;padding:12px;background:#F7F9F8;border:1px solid var(--line)}
#bd table.bd-t{width:100%;border-collapse:collapse;font-size:13px}
#bd table.bd-t th{font-size:12px;color:#5E6A64;font-weight:600;padding:6px 4px;text-align:right}
#bd table.bd-t th:first-child,#bd table.bd-t td:first-child{text-align:left}
#bd table.bd-t td{padding:3px 2px;text-align:right;border-top:1px solid #EEF1EF}
#bd table.bd-t tr.tot td{font-weight:700;border-top:2px solid var(--line)}
#bd .bd-cell{min-width:52px;border:1px solid var(--line2);background:#FFFFFF;border-radius:8px;padding:5px 9px;font-weight:600}
#bd .bd-cell.red{border-color:#E5B2AA;background:#FBECE9;color:#B0281A}
#bd .bd-foot{font-size:11.5px;color:var(--soft);margin-top:14px}
#bd .bd-scan{background:#FFFFFF;border:1px solid var(--line);border-left:4px solid var(--g);border-radius:12px;padding:12px 14px;margin-bottom:12px}
#bd .bd-scan-top{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
#bd .bd-scan-top label{font-weight:600;color:var(--g);font-size:14px}
#bd .bd-scan-top input{flex:1 1 260px;max-width:380px;border:1px solid var(--line);border-radius:8px;padding:8px 10px;font:inherit;font-family:'IBM Plex Mono',monospace}
#bd .bd-scan-top input:focus{outline:3px solid var(--o);outline-offset:1px;border-color:var(--g)}
#bd .bd-scan-res{margin-top:10px;overflow-x:auto}
#bd .bd-scan-res table{width:100%;border-collapse:collapse;font-size:12.5px;white-space:nowrap}
#bd .bd-scan-res th{background:#EEF3F0;text-align:left;padding:7px 9px;font-size:12px;color:#4F5B55}
#bd .bd-scan-res td{padding:7px 9px;border-bottom:1px solid #EEF1EF}
#bd .bd-scan-res tr.bd-row{cursor:pointer}
#bd .bd-scan-res tr.bd-row:hover td{background:#F2F7F4}
#bd .bd-scan-res .num{text-align:right}
#bd .bd-scan-res mark{background:#FDEFDD;color:inherit;border-radius:3px;padding:0 1px}
#bd .bd-chip{display:inline-block;border-radius:999px;padding:2px 9px;font-weight:600}
#bd-dr{position:fixed;top:0;right:0;bottom:0;left:0;z-index:200;display:none;background:rgba(18,32,25,.42)}
#bd-dr.open{display:flex}
#bd-dr .bd-side{width:min(1200px,100%);background:#FFFFFF;display:flex;flex-direction:column;box-shadow:-8px 0 30px rgba(0,0,0,.18);margin-left:auto}
#bd-dr .bd-dh{padding:14px 20px;border-bottom:1px solid var(--line);display:flex;gap:12px;justify-content:space-between;align-items:flex-start;flex-wrap:wrap}
#bd-dr .bd-db{overflow:auto;flex:1}
#bd-dr .bd-btn{border:1px solid var(--line);background:#F5F7F5;border-radius:8px;padding:7px 12px;font-size:13px;cursor:pointer;text-decoration:none;color:var(--ink);display:inline-block}
#bd-dr .bd-btn.pri{background:var(--g);border-color:var(--g);color:#FFFFFF;font-weight:600}
#bd-dr .bd-back{border:1px solid var(--g);background:#FFFFFF;color:var(--g);border-radius:999px;padding:4px 12px;font-size:12.5px;font-weight:600;cursor:pointer;margin-bottom:6px}
#bd-dr table.bd-l{width:100%;border-collapse:collapse;font-size:12.5px;white-space:nowrap}
#bd-dr table.bd-l thead th{position:sticky;top:0;background:#EEF3F0;z-index:1;text-align:left;padding:8px 10px}
#bd-dr table.bd-l td{padding:7px 10px;border-bottom:1px solid #EEF1EF}
#bd-dr table.bd-l tbody tr.bd-row{cursor:pointer}
#bd-dr table.bd-l tbody tr.bd-row:hover td{background:#F2F7F4}
#bd-dr .num{text-align:right}
#bd-dr .bd-chip{display:inline-block;border-radius:999px;padding:2px 9px;font-weight:600}
#bd-dr .bd-erp{border:0;background:transparent;padding:0;cursor:pointer;color:var(--g);text-decoration:underline;font-family:'IBM Plex Mono',monospace;font-size:12px}
#bd-dr .bd-fact{background:#F7F9F8;border:1px solid var(--line2);border-radius:10px;padding:9px 12px}
#bd-dr .bd-fact div:first-child{font-size:12px;color:#5E6A64}
#bd-dr .bd-fact div:last-child{font-size:14px;font-weight:600;margin-top:2px;white-space:normal}
@media print{#bd-dr{display:none!important}}
</style>
<div id="bd">
  <div class="bd-scan" id="bd-scan">
    <div class="bd-scan-top">
      <label for="bd-scan-q">Track a bill by Scan ID</label>
      <input id="bd-scan-q" type="search" autocomplete="off" spellcheck="false" placeholder="Type the Bill Scan ID from Finance…" aria-describedby="bd-scan-hint">
      <span id="bd-scan-pills" style="display:flex;gap:8px;flex-wrap:wrap"></span>
    </div>
    <div id="bd-scan-hint" style="font-size:12px;color:#5E6A64;margin-top:6px">Finds the bill even by part of the number, or by an old Scan ID from before it was returned by Finance. Bills paid before FY <?= h($fy) ?> are not in this dashboard.</div>
    <div class="bd-scan-res" id="bd-scan-res" aria-live="polite"></div>
  </div>
  <div class="bd-note">This dashboard only shows bills — no bill can be changed or deleted here. <b>Click any number, bar or band</b> to see the bills behind it.</div>
  <div class="bd-tabs" id="bd-tabs"></div>
  <div id="bd-main"></div>
  <div id="bd-dr" role="dialog" aria-modal="true" aria-label="Bills"></div>
</div>
<script type="application/json" id="bd-data"><?= $json ?></script>
<script src="assets/bill_dash.js?v=<?= APP_VERSION ?>"></script>
<?php render_page('Billing Dashboard', ob_get_clean(), 'All sections · FY ' . $fy . ' · position on ' . date('D d M Y') . ' · working days skip weekends and public holidays');
