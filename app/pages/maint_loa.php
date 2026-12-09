<?php
/**
 * School Building R&M - Letter of Award (LOA) of one project.
 * Filled from the project; every box can be changed here; downloaded as PDF. Editing: Section D (R&M project details) + Admin. Others can read it.
 */
require_once APP_DIR . '/lib/Loa.php';
$id = (int)get('id', 0);
$P = $id ? row('SELECT * FROM v_maint_projects WHERE id = ?', [$id]) : null;
if (!$P) { flash('R&M project not found.', 'err'); redirect('maint_projects'); }
if (!empty($P['is_fund'])) { flash('A head-only project has no Letter of Award.', 'warn'); redirect('maint_project', ['id' => $id]); }
$from = $id;                       // the project the user came from
$GRP = loa_group($P); $P = $GRP[0]; $id = (int)$P['id'];   // one letter for every project with this LOA No.: it is kept on the first of them
$can = loa_can_edit();
$A = loa_auto($P);

if (is_post() && $can && post('action') === 'save') {
    $d = [];
    foreach (LOA_FIELDS as $k => [$lab, $t]) {
        if (!array_key_exists($k, $_POST)) continue;
        $v = trim(str_replace("\r", '', (string)post($k)));
        if ($t === 'date') { $ts = $v === '' ? false : strtotime($v); $v = $ts ? date('Y-m-d', $ts) : ''; }
        elseif ($t === 'text' || $t === 'select') $v = substr($v, 0, 400);
        else $v = substr($v, 0, 8000);
        $auto = trim(str_replace("\r", '', (string)$A[$k]));
        if ($v !== $auto) $d[$k] = $v;   // only what was changed is kept; the rest keeps following the project
    }
    $rowsO = [];
    foreach ((array)($_POST['rw'] ?? []) as $i => $r) { if (!is_array($r) || !isset($A['rows'][(int)$i])) continue;
        foreach (['region', 'area', 'location', 'campus', 'category', 'school', 'unit'] as $c) { if (!array_key_exists($c, $r)) continue;
            $v = trim(str_replace("\r", '', (string)$r[$c])); if ($v !== trim((string)$A['rows'][(int)$i][$c])) $rowsO[(int)$i][$c] = substr($v, 0, 400); } }
    if ($rowsO) $d['rows'] = $rowsO;
    $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    if (val("SELECT id FROM bill_docs WHERE entity = 'rm_loa' AND ref_id = ?", [$id])) q("UPDATE bill_docs SET data = ?, updated_by = ?, updated_at = NOW() WHERE entity = 'rm_loa' AND ref_id = ?", [$j, uid(), $id]);
    else q("INSERT INTO bill_docs (entity, ref_id, data, updated_by, updated_at) VALUES ('rm_loa', ?, ?, ?, NOW())", [$id, $j, uid()]);
    audit('maint_project', $id, 'update', 'loa_letter', null, count($d) . ' own change(s)');
    if (post('as_standard') === '1') {   // this wording becomes the standard of every new LOA
        $S0 = loa_spec($P); $t = [];
        foreach (LOA_TPL_KEYS as $k) $t[$k] = (string)$S0['v'][$k];
        $tj = json_encode($t, JSON_UNESCAPED_UNICODE);
        if (val("SELECT id FROM bill_docs WHERE entity = 'rm_loa_tpl' AND ref_id = 0")) q("UPDATE bill_docs SET data = ?, updated_by = ?, updated_at = NOW() WHERE entity = 'rm_loa_tpl' AND ref_id = 0", [$tj, uid()]);
        else q("INSERT INTO bill_docs (entity, ref_id, data, updated_by, updated_at) VALUES ('rm_loa_tpl', 0, ?, ?, NOW())", [$tj, uid()]);
        q("UPDATE bill_docs SET data = ? WHERE entity = 'rm_loa' AND ref_id = ?", [json_encode(array_diff_key($d, array_flip(LOA_TPL_KEYS)), JSON_UNESCAPED_UNICODE), $id]);
        flash('LOA saved. Its wording, SME / APM names and signatories are now the standard for every new LOA.');
    } else flash('LOA saved.');
    redirect('maint_loa', ['id' => $id]);
}
if (is_post() && $can && post('action') === 'reset') {
    q("DELETE FROM bill_docs WHERE entity = 'rm_loa' AND ref_id = ?", [$id]); audit('maint_project', $id, 'update', 'loa_letter', null, 'back to automatic');
    flash('Your own changes are removed — the LOA is filled from the project again.'); redirect('maint_loa', ['id' => $id]);
}
$S = loa_spec($P);
if (get('pdf')) { audit('maint_project', $id, 'update', 'loa_pdf', null, (string)$S['v']['loa_ref']); pdf_loa($S); }

$own = $S['own']; $v = $S['v'];
$box = function (string $k) use ($v, $own, $can, $A) {
    [$lab, $t] = LOA_FIELDS[$k]; $mine = array_key_exists($k, $own); $ro = $can ? '' : ' readonly';
    $l = h($lab) . ($mine ? ' <span style="color:#b3261e">· changed here</span>' : '');
    if ($t === 'select') { $opts = LOA_MQI; if ($v[$k] !== '' && !in_array($v[$k], $opts, true)) $opts[] = $v[$k]; $o = '<option value="">— choose —</option>';
        foreach ($opts as $x) $o .= '<option' . ($x === $v[$k] ? ' selected' : '') . '>' . h($x) . '</option>';
        return '<div class="fld' . ($can ? ' sd' : '') . '"><label>' . $l . '</label><select name="' . $k . '"' . ($can ? '' : ' disabled') . '>' . $o . '</select></div>'; }
    if ($t === 'area') return '<div class="fld' . ($can ? ' sd' : '') . '" style="grid-column:1/-1"><label>' . $l . '</label><textarea name="' . $k . '" rows="' . max(2, min(14, substr_count($v[$k], "\n") + 1 + (int)(strlen($v[$k]) / 180))) . '" style="width:100%;font-family:inherit;font-size:12.5px"' . $ro . '>' . h($v[$k]) . '</textarea></div>';
    return '<div class="fld' . ($can ? ' sd' : '') . '"><label>' . $l . '</label><input type="' . ($t === 'date' ? 'date' : 'text') . '" name="' . $k . '" value="' . h($v[$k]) . '" maxlength="400"' . $ro . '></div>';
};
ob_start(); ?>
<div class="actions no-print" style="margin-bottom:10px"><a class="btn sm ghost" href="<?= h(url('maint_project', ['id' => $from])) ?>">← Back to the R&amp;M project</a>
  <a class="btn sm" href="<?= h(url('maint_loa', ['id' => $id, 'pdf' => 1])) ?>">Download LOA (PDF)</a></div>
<?php if (count($GRP) > 1): $cons = array_unique(array_filter(array_map(fn($g) => strtolower(trim((string)$g['contractor_name'])), $GRP))); ?>
<div class="flash">LOA No. <b><?= h((string)$P['loa_no']) ?></b> is on <b><?= count($GRP) ?> projects</b>, so this is <b>one letter for all of them</b> — the Award Summary lists every campus and the total:
<?php foreach ($GRP as $g) echo ' <a href="' . h(url('maint_project', ['id' => $g['id']])) . '">' . h($g['campus'] ?: 'project ' . $g['id']) . '</a> (' . rs($g['award_total']) . ') ·'; ?> total <b><?= rs(array_sum(array_column($GRP, 'award_total'))) ?></b>.</div>
<?php if (count($cons) > 1): ?><div class="flash warn">These projects do not all have the same contractor. The letter prints the contractor of the first project — check the LOA No. or the contractor names.</div><?php endif; endif; ?>
<?php if ((float)array_sum(array_column($GRP, 'award_total')) <= 0): ?><div class="flash warn">No awarded amount yet — type the Amount without tax and the Tax on the project first, so the Award Summary shows the figures.</div><?php endif; ?>
<?php if (trim((string)$v['contractor']) === ''): ?><div class="flash warn">No contractor is typed on the project yet.</div>
<?php elseif (trim((string)$v['contractor_email']) === ''): ?><div class="flash warn">No email for <b><?= h($v['contractor']) ?></b> in the Contractor list yet, so Contractor E-Mail is blank. <?php if ($can): ?><a href="<?= h(url('contractors', ['q' => $v['contractor']])) ?>">Add it in the Contractor list</a> and it comes here by itself.<?php else: ?>Once Admin or Section D adds it in the Contractor list it comes here by itself.<?php endif; ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<fieldset><legend>Letter of Award <span class="muted" style="font-weight:400">— filled from the project; change any box<?= $can ? '' : ' (Section D and Admin can change it)' ?></span></legend>
<p class="muted" style="font-size:12px;margin:0 0 10px">LOA / PR numbers and dates, contractor, campuses and amounts come from the R&amp;M project. A box you change here is kept as you typed it and is marked "changed here"; everything else keeps following the project. Save first, then download: the PDF shows the saved letter.</p>
<div class="section-title" style="margin-top:0;font-size:12px">Top of the letter</div>
<div class="form-grid g4"><?php foreach (['loa_ref', 'loa_date', 'pr_ref', 'pr_date', 'budget', 'budget_category', 'mqi_category', 'mqi_note', 'sme_name', 'apm_name', 'region_title', 'title', 'title2', 'subtitle', 'contractor', 'contractor_status', 'contractor_email', 'completion_date'] as $k) echo $box($k); ?></div>
<p class="muted" style="font-size:12px;margin:6px 0 0">MQI Category: choose Good, Poor, Excellent or Average. It starts with the campus's MQI in the Campus List, when there is one.</p>
<div class="section-title" style="font-size:12px">Award Summary <span class="muted" style="font-weight:400">— one row per campus of the award; School Category comes from the school list; the amount is Amount without tax + Tax of the campus, from the project</span></div>
<div class="scrollx"><table class="ledger"><thead><tr><th>#</th><th>Region</th><th>Area</th><th>Location</th><th>Campus Name</th><th>School Category</th><th>School ID</th><th>Unit ID</th><th class="num">Awarded Amount</th></tr></thead><tbody>
<?php foreach ($S['rows'] as $i => $r): ?><tr><td><?= $i + 1 ?></td>
<?php foreach (['region' => 110, 'area' => 110, 'location' => 220, 'campus' => 200, 'category' => 100, 'school' => 70, 'unit' => 70] as $c => $w): ?><td><div class="fld<?= $can ? ' sd' : '' ?>" style="margin:0"><textarea name="rw[<?= $i ?>][<?= $c ?>]" rows="2" style="width:<?= $w ?>px;font-family:inherit;font-size:12px"<?= $can ? '' : ' readonly' ?>><?= h($r[$c]) ?></textarea></div></td><?php endforeach; ?>
<td class="num mono"><?= number_format($r['amount']) ?></td></tr><?php endforeach; ?>
<?php if (count($S['rows']) > 1): ?><tr class="total"><td colspan="8">Total</td><td class="num mono"><?= number_format($S['total']) ?></td></tr><?php endif; ?>
</tbody></table></div>
<div class="section-title" style="font-size:12px">Wording</div>
<div class="form-grid g4"><?php foreach (['intro', 'terms_a', 'amount_note', 'terms_b', 'pay_intro', 'pay', 'closing', 'signs'] as $k) echo $box($k); echo '<p class="muted" style="grid-column:1/-1;font-size:12px;margin:-4px 0 0">Signatories follow the LOA amount (' . number_format($S['total']) . '): up to 800,000 the VP is the last; 800,001 to 5,000,000 the COO is added; above 5,000,000 the CEO is added too. Change the box to set them by hand.</p>'; echo $box('accept'); echo $box('sign_line'); ?></div>
<div class="section-title" style="font-size:12px">Previous History <span class="muted" style="font-weight:400">— from the Maintenance Status sheet: the latest finished Regular job of this campus before this year</span></div>
<div class="form-grid g4"><?php foreach (['hist_year', 'hist_last', 'hist_contractor', 'hist_cost', 'hist_remarks'] as $k) echo $box($k); ?></div>
<?php if ($can): ?><div class="actions" style="margin-top:14px"><button class="btn">Save LOA</button></div><?php endif; ?>
</fieldset></form>
<?php if ($can && $own): ?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><button class="btn sm ghost" data-confirm="Remove your own changes on this LOA and fill it from the project again?">Remove my changes — fill from the project again</button></form><?php endif; ?>
<div class="section-title" style="margin-top:18px">Letter of Award — preview</div>
<?= loa_html($S) ?>
<?php render_page('Letter of Award — ' . ($P['campus'] ?: 'R&M project'), ob_get_clean(), 'School Building R&M · LOA ' . $v['loa_ref'] . ' · PDF only');
