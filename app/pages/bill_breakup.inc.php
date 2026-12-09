<?php
/** Bills of one section — breakup by bill category and by a second grouping (build year / budget category / new-existing / person),
 *  stage by stage (where the bill is now). Click a number for the list of bills behind it.
 *  Used on the Combined Bill Tracker (all four sections) and on each section's own tracker. */
function bill_breakup_rows(string $sec): array
{
    $TL = ['running' => 'Running Bill', 'escalation' => 'Escalation Bill', 'final' => 'Final Bill', 'material' => 'Material Bill', 'ofm' => 'OFM Bill', 'consultancy' => 'Consultancy Bill',
           'retention' => 'Retention Bill', 'solar' => 'Solar Bill', 'solar_final' => 'Solar Final Bill', 'solar_maint' => 'Solar Maintenance Bill'];
    $norm = ['Claim entered' => 'Invoice Received', 'At HO' => 'In Queue at HO', 'In Finance' => 'In Process with Finance', 'In Queue' => 'In Queue at HO', 'In Process' => 'In Process with Finance'];
    $base = 'b.id, b.bill_ref, b.stage, b.payment_date, b.submission_date, b.return_count, COALESCE(b.invoice_date, b.ho_receiving_date) d0';
    $R = [];
    if ($sec === 'np' || $sec === 'solar') {
        $L = rows("SELECT $base, b.bill_type, IFNULL(b.total_amount, b.workdone_amount) v, p.id pid, p.unit_id, p.name, fy.value fy, b.pr_no, p.loa_no_services loa,
                          COALESCE(NULLIF(b.supplier_name, ''), " . ($sec === 'solar' ? 'p.solar_contractor_name' : "CASE b.bill_type WHEN 'consultancy' THEN p.consultant_name WHEN 'material' THEN p.supplier_name WHEN 'ofm' THEN p.ofm_supplier_name ELSE p.contractor_name END") . ") party
                   FROM bills b JOIN projects p ON p.id = b.project_id LEFT JOIN lookups fy ON fy.id = p.build_year_id
                   WHERE b.stage IS NOT NULL AND b.bill_type " . ($sec === 'solar' ? '' : 'NOT ') . "IN ('solar','solar_final') ORDER BY b.id");
        foreach ($L as $b) $R[] = $b + ['k1' => $TL[$b['bill_type']] ?? ucfirst($b['bill_type']), 'k2' => $sec === 'solar' ? 'New project (with building)' : ($b['fy'] ? 'FY ' . $b['fy'] : '— (no build year)'),
            'nm' => trim(($b['unit_id'] ? $b['unit_id'] . ' · ' : '') . $b['name']), 'rf' => trim(($b['pr_no'] ? 'PR ' . $b['pr_no'] : '') . ($b['loa'] ? ' · LOA ' . $b['loa'] : ''), ' ·'),
            'bl' => url('bill', ['id' => $b['id']]), 'pl' => url('project', $sec === 'solar' ? ['id' => $b['pid'], 'sec' => 'solar'] : ['id' => $b['pid']])];
        if ($sec === 'solar') foreach (rows("SELECT $base, b.bill_type, b.workdone_amount v, s.id pid, s.unit_id, s.name, s.contractor_name party FROM solar_project_bills b JOIN solar_projects s ON s.id = b.solar_project_id WHERE b.stage IS NOT NULL ORDER BY b.id") as $b)
            $R[] = $b + ['k1' => $TL[$b['bill_type']] ?? ucfirst($b['bill_type']), 'k2' => 'Existing school', 'nm' => trim(($b['unit_id'] ? $b['unit_id'] . ' · ' : '') . $b['name']), 'rf' => '',
                'bl' => url('sp_bill', ['id' => $b['id']]), 'pl' => url('sp_project', ['id' => $b['pid']])];
    } elseif ($sec === 'rm') {
        foreach (rows("SELECT $base, b.bill_type, IFNULL(b.total_amount, b.workdone_amount) v, mp.id pid, IFNULL(NULLIF(mp.budget_category, ''), '— (no budget category)') cat, IFNULL(NULLIF(b.bill_campus, ''), mp.campus) campus, mp.pr_no, mp.loa_no,
                              COALESCE(NULLIF(b.supplier_name, ''), NULLIF(mp.contractor_name, ''), mp.consultant_name) party
                       FROM maint_bills b JOIN maint_projects mp ON mp.id = b.maint_project_id WHERE b.stage IS NOT NULL AND mp.merged_into IS NULL ORDER BY b.id") as $b)
            $R[] = $b + ['k1' => $TL[$b['bill_type']] ?? ucfirst($b['bill_type']), 'k2' => $b['cat'], 'nm' => (string)$b['campus'], 'rf' => trim(($b['pr_no'] ? 'PR ' . $b['pr_no'] : '') . ($b['loa_no'] ? ' · LOA ' . $b['loa_no'] : ''), ' ·'),
                'bl' => url('maint_bill', ['id' => $b['id']]), 'pl' => url('maint_project', ['id' => $b['pid']])];
    } else {   // opex claims (not the Jul–Sep opening lump entries)
        foreach (rows("SELECT b.id, DATE_FORMAT(b.period_month, '%b-%y') bill_ref, b.stage, b.payment_date, b.submission_date, b.return_count, b.ho_receiving_date d0, b.amount v, b.head_name, IFNULL(NULLIF(b.staff_name, ''), '— (no name)') staff, b.pr_no
                       FROM opex_claims b WHERE b.stage IS NOT NULL AND b.is_lump = 0 ORDER BY b.id") as $b)
            $R[] = $b + ['k1' => (string)$b['head_name'], 'k2' => $b['staff'], 'nm' => $b['staff'], 'rf' => $b['pr_no'] ? 'PR ' . $b['pr_no'] : '', 'party' => '',
                'bl' => url('opex_claim', ['id' => $b['id']]), 'pl' => url('opex_claim', ['id' => $b['id']])];
    }
    foreach ($R as &$b) $b['stage'] = $norm[$b['stage']] ?? $b['stage'];
    return $R;
}

function bill_breakup(string $sec, string $page, string $f0, string $f1, bool $collapsible = true): string
{
    $CF = ['np' => ['New Projects', 'Build year'], 'solar' => ['Solar', 'Project type'], 'rm' => ['School Building R&M', 'Budget category'], 'opex' => ['Departmental Opex', 'Person']];
    [$title, $g2lab] = $CF[$sec]; $g1lab = $sec === 'opex' ? 'Claim head' : 'Bill category'; $word = $sec === 'opex' ? 'claims' : 'bills';
    $STG = ['Invoice Received' => ['Received', $sec === 'opex' ? 'claim entered' : 'invoice in, not yet at HO'],
            'In Queue at HO' => ['In Queue at HO', $sec === 'rm' ? 'Section C - received at HO' : 'received at HO'],
            'With Accounts' => ['With Accounts', $sec === 'rm' ? 'Section E - IPC / checking' : 'checking / IPC'],
            'In Process with Finance' => ['In Finance', 'submitted to Finance']];
    $B = bill_breakup_rows($sec);
    $col = function (array $b) use ($STG, $f0, $f1): ?string {   // which column a bill falls in (paid only if paid in this financial year)
        if ($b['stage'] === 'Paid') return ($b['payment_date'] >= $f0 && $b['payment_date'] <= $f1) ? 'paid' : null;
        return isset($STG[$b['stage']]) ? $b['stage'] : null; };
    $isRet = fn(array $b) => $b['stage'] !== 'Paid' && (int)$b['return_count'] > 0 && !$b['submission_date'];
    $GR = ['k1' => $g1lab, 'k2' => $g2lab];
    $dg = (string)get('rg', ''); $dv = (string)get('rv', ''); $ds = (string)get('rs', '');
    $sum = fn(array $L) => array_sum(array_map(fn($b) => (float)$b['v'], $L));
    $cell = function (array $L, string $g, string $v, string $s) use ($page, $sec, $sum): string {
        $n = count($L); if (!$n) return '<td class="num muted">0</td>';
        return '<td class="num"><a href="' . h(url($page, ['d' => $sec, 'rg' => $g, 'rv' => $v, 'rs' => $s])) . '#bkd" title="' . h($n . ' · Rs ' . rs($sum($L))) . '"><b>' . $n . '</b></a><br><span style="font-size:10.5px;color:#5C6660">' . rs($sum($L)) . '</span></td>'; };
    $o = $collapsible ? '<details id="bkd" style="margin:16px 0" open><summary class="section-title" style="cursor:pointer;display:list-item">' . h($title) . ' — ' . $word . ' by category and stage</summary>'
                      : '<div id="bkd" style="margin:16px 0"><div class="section-title">' . h($title) . ' — ' . $word . ' by category and stage</div>';
    $o .= '<p class="muted" style="font-size:11.5px;margin:4px 0 8px">Each number = ' . $word . ' now at that stage (value below). <b>Click a number</b> for the list. Paid = paid in this financial year. Returned = sent back by Finance, not yet submitted again (also counted in its stage).</p>';
    /* the list behind a number */
    if (isset($GR[$dg]) && ($ds === 'all' || $ds === 'ret' || $ds === 'paid' || isset($STG[$ds]))) {
        $L = array_values(array_filter($B, function ($b) use ($dg, $dv, $ds, $col, $isRet) { if ($dv !== 'All' && (string)$b[$dg] !== $dv) return false; $c = $col($b);
            return $ds === 'all' ? ($c !== null && $c !== 'paid') : ($ds === 'ret' ? $isRet($b) : $c === $ds); }));
        $sl = $ds === 'all' ? 'all in hand' : ($ds === 'ret' ? 'returned by Finance, waiting' : ($ds === 'paid' ? 'paid this FY' : $STG[$ds][0]));
        $o .= '<div class="panel" style="border-left:4px solid #0F7A4A;margin-bottom:12px"><div style="display:flex;justify-content:space-between;align-items:center;gap:10px"><b>' . h(($dv === 'All' ? 'All ' . $title . ' ' . $word : $dv) . ' — ' . $sl) . ' · ' . count($L) . ' ' . $word . ' · Rs ' . rs($sum($L))
            . '</b><a class="btn sm ghost" href="' . h(url($page, ['d' => $sec])) . '#bkd">Close list</a></div>';
        $o .= '<div class="scrollx"><table class="ledger" style="margin-top:6px"><thead><tr><th>#</th><th>' . ($sec === 'opex' ? 'Month' : 'Bill') . '</th><th>' . h($g1lab) . '</th><th>' . h($g2lab) . '</th>' . ($sec === 'opex' ? '' : '<th>Project / campus</th><th>PR / LOA</th><th>Contractor / supplier</th>') . '<th>Stage</th><th class="num">Amount</th><th class="num">Days (WD)</th></tr></thead><tbody>';
        foreach ($L as $i => $b) { $age = $b['stage'] === 'Paid' ? null : workdays($b['d0']);
            $o .= '<tr><td>' . ($i + 1) . '</td><td style="white-space:nowrap"><a href="' . h($b['bl']) . '">' . h($b['bill_ref']) . '</a></td><td>' . h($b['k1']) . '</td><td style="white-space:nowrap">' . h($b['k2']) . '</td>'
                . ($sec === 'opex' ? '' : '<td><a href="' . h($b['pl']) . '">' . h(mb_strimwidth((string)$b['nm'], 0, 70, '…')) . '</a></td><td>' . h($b['rf']) . '</td><td>' . h($b['party']) . '</td>')
                . '<td>' . h($b['stage'] === 'Paid' ? 'Paid ' . dmy($b['payment_date']) : $b['stage']) . ($isRet($b) ? ' <span style="background:#FDECEA;color:#B3261E;padding:1px 6px;border-radius:8px;font-size:10.5px">returned</span>' : '') . '</td><td class="num">' . rs($b['v']) . '</td><td class="num">' . ($age ?? '—') . '</td></tr>'; }
        if (!$L) $o .= '<tr><td colspan="10" class="muted">Nothing.</td></tr>';
        $o .= '</tbody></table></div></div>';
    }
    $IN = array_values(array_filter($B, fn($b) => $col($b) !== null));
    if (!$IN) return $o . '<div class="empty">No ' . $word . ' in hand and none paid this year.</div>' . ($collapsible ? '</details>' : '</div>');
    foreach ($GR as $g => $glab) {
        $grp = []; foreach ($IN as $b) $grp[(string)$b[$g]][] = $b;
        if ($g === 'k1' && $sec !== 'opex') { $ord = []; foreach (['Running Bill', 'Escalation Bill', 'Final Bill', 'Material Bill', 'OFM Bill', 'Consultancy Bill', 'Retention Bill', 'Solar Bill', 'Solar Final Bill', 'Solar Maintenance Bill'] as $t) if (isset($grp[$t])) $ord[$t] = $grp[$t]; $grp = $ord + $grp; } else ksort($grp);
        $grp['All'] = $IN;
        $o .= '<div class="section-title" style="font-size:13px">By ' . strtolower($glab) . '</div><div class="panel scrollx"><table class="ledger"><thead><tr><th>' . h($glab) . '</th>';
        foreach ($STG as [$l, $who]) $o .= '<th class="num">' . h($l) . '<br><span style="font-weight:400;font-size:10px">' . h($who) . '</span></th>';
        $o .= '<th class="num">Total in hand</th><th class="num">Returned by Finance</th><th class="num">Paid this FY</th></tr></thead><tbody>';
        foreach ($grp as $v => $L) { $tot = $v === 'All' && $L === $IN;
            $o .= '<tr' . ($tot ? ' class="total"' : '') . '><td>' . h($tot ? 'All ' . $word : $v) . '</td>';
            foreach ($STG as $s => $_) $o .= $cell(array_filter($L, fn($b) => $col($b) === $s), $g, (string)$v, $s);
            $o .= $cell(array_filter($L, fn($b) => $col($b) !== 'paid'), $g, (string)$v, 'all') . $cell(array_filter($L, $isRet), $g, (string)$v, 'ret') . $cell(array_filter($L, fn($b) => $col($b) === 'paid'), $g, (string)$v, 'paid') . '</tr>'; }
        $o .= '</tbody></table></div>';
    }
    return $o . ($collapsible ? '</details>' : '</div>');
}
