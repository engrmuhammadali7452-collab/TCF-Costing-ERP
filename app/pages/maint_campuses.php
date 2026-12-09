<?php
/** Campus list (from the Structural Condition Assessment file) used to fill maintenance project details. */
/* ---------- upload a newer Maintenance Status sheet (Admin) ---------- */
if (is_post() && is_admin() && post('action') === 'upload_history') {
    $f = $_FILES['file'] ?? null;
    try {
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'xlsx') throw new RuntimeException('Choose an Excel .xlsx file.');
        @set_time_limit(180);
        $x = new XlsxReader($f['tmp_name']); $sheet = $x->sheetNames()[0];
        $map = ['units' => 'Morning Unit IDs', 'school_ids' => 'School IDs', 'campus' => 'Campus Name', 'region' => 'Region', 'area' => 'Area', 'local_name' => 'Local Name', 'contractor' => 'Contractor', 'fiscal_year' => 'Fiscal Year',
                'job_category' => 'Job Category', 'job_trigger' => 'Job Trigger', 'status' => 'Status', 'awarding_date' => 'Awarding Date', 'completion_date' => 'Work Completion Date', 'estimated_cost' => 'Estimated Cost',
                'amount_paid' => 'Amount Paid', 'built_year' => 'Built Year', 'rm_code' => 'R&M Code'];
        $col = []; $out = []; $job = 0;
        $cv = fn(array $cells, $i) => $i === null ? '' : trim((string)preg_replace('/\s+/', ' ', (string)($cells[$i]['v'] ?? '')));
        $dt = function (string $v) { if ($v === '') return null; if (is_numeric($v)) return (float)$v > 20000 ? substr(XlsxReader::serialToDate((float)$v), 0, 10) : null; $t = strtotime($v); return $t ? date('Y-m-d', $t) : null; };
        $x->eachRow($sheet, function ($r, $cells) use (&$col, &$out, &$job, $map, $cv, $dt) {
            if (!$col) { foreach ($cells as $i => $c) { $k = array_search(trim((string)$c['v']), $map, true); if ($k !== false) $col[$k] = $i; }
                if (!isset($col['units'], $col['contractor'], $col['fiscal_year'], $col['status'])) throw new RuntimeException('This does not look like the Maintenance Status sheet: the columns "Morning Unit IDs", "Contractor", "Fiscal Year" and "Status" were not found in the first row.');
                return true; }
            preg_match_all('/\d+/', $cv($cells, $col['units']), $m); if (!$m[0]) return true;
            $job++; $g = fn($k, $n) => ($t = substr($cv($cells, $col[$k] ?? null), 0, $n)) === '' ? null : $t;
            $num = function ($k) use ($cells, $col, $cv) { $t = str_replace(',', '', $cv($cells, $col[$k] ?? null)); return is_numeric($t) ? round((float)$t, 2) : null; };
            preg_match_all('/\d+/', $cv($cells, $col['school_ids'] ?? null), $sm);
            foreach (array_unique($m[0]) as $u) $out[] = [$job, (int)$u, implode(' & ', $sm[0]) ?: null, $g('campus', 255), $g('region', 80), $g('area', 120), $g('local_name', 255), $g('contractor', 160), $g('fiscal_year', 9), $g('job_category', 40), $g('job_trigger', 60), $g('status', 40),
                $dt($cv($cells, $col['awarding_date'] ?? null)), $dt($cv($cells, $col['completion_date'] ?? null)), $num('estimated_cost'), $num('amount_paid'), $g('built_year', 10), $g('rm_code', 60)];
            return true;
        });
        if (count($out) < 50) throw new RuntimeException('Only ' . count($out) . ' lines with a Unit ID were found — the list was not changed.');
        db()->beginTransaction();
        q('DELETE FROM maint_history');
        foreach (array_chunk($out, 150) as $ch) q('INSERT INTO maint_history (job_no, unit_id, school_ids, campus, region, area, local_name, contractor, fiscal_year, job_category, job_trigger, status, awarding_date, completion_date, estimated_cost, amount_paid, built_year, rm_code) VALUES '
            . rtrim(str_repeat('(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?),', count($ch)), ','), array_merge(...$ch));
        db()->commit();
        audit('maint_campus', 0, 'update', 'maintenance_history', null, $job . ' jobs / ' . count($out) . ' unit lines from ' . (string)$f['name']);
        flash('Maintenance history replaced: ' . number_format($job) . ' jobs, ' . number_format(count($out)) . ' unit lines. New LOAs use it at once.');
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); flash('Not uploaded: ' . $e->getMessage(), 'err'); }
    redirect('maint_campuses');
}
$qq = trim((string)get('q', '')); $pg = max(1, (int)get('pg', 1)); $per = 50;
$w = '1=1'; $pp = [];
if ($qq !== '') { $w = '(campus LIKE ? OR e_compound LIKE ? OR region LIKE ? OR unit_id = ? OR school_id = ?)'; $pp = ["%$qq%", "%$qq%", "%$qq%", (int)$qq, (int)$qq]; }
$total = (int)val("SELECT COUNT(*) FROM maint_campuses WHERE $w", $pp);
$C = rows("SELECT * FROM maint_campuses WHERE $w ORDER BY region, campus LIMIT $per OFFSET " . (($pg - 1) * $per), $pp);
ob_start(); ?>
<form class="rep-form no-print" method="get"><input type="hidden" name="p" value="maint_campuses"><div><label>Search campus, region, Unit ID or School ID</label><input type="text" name="q" value="<?= h($qq) ?>" style="width:320px"></div><div><button class="btn sm">Search</button></div></form>
<?= ledger([['Region', 'region'], ['E-Compound', 'e_compound'], ['Campus', 'campus'], ['Unit ID', 'unit_id'], ['School ID', 'school_id'], ['Last Maintained Year', 'last_maintained_year'], ['School Est. Year', 'school_est_year']], $C, 'No campus found.', false) ?>
<?= paginate($total, $per, $pg, ['q' => $qq]) ?>
<p class="muted" style="font-size:11.5px">Updated by importing the master Excel (sheet "School Building R&M Backend").</p>
<?php try { $hn = row('SELECT COUNT(DISTINCT job_no) j, COUNT(*) n, MAX(fiscal_year) fy FROM maint_history'); } catch (Throwable $e) { $hn = null; }
$HQ = []; if ($hn && $qq !== '') { try { $HQ = rows('SELECT * FROM maint_history WHERE campus LIKE ? OR unit_id = ? ORDER BY campus, fiscal_year DESC, id DESC LIMIT 200', ["%$qq%", (int)$qq]); } catch (Throwable $e) {} } ?>
<div class="section-title">Maintenance history <span class="muted" style="font-weight:400;font-size:11px">from the Maintenance Status sheet · <?= $hn ? number_format((int)$hn['j']) . ' jobs, ' . number_format((int)$hn['n']) . ' unit lines, up to ' . h((string)$hn['fy']) : 'not loaded yet' ?> · used for "Previous History" on the Letter of Award</span></div>
<?php if ($qq !== ''): ?><?= ledger([['Campus', 'campus'], ['Unit ID', 'unit_id'], ['FY', 'fiscal_year'], ['Job', 'job_category'], ['Trigger', 'job_trigger'], ['Status', 'status'], ['Contractor', 'contractor'], ['Completed', 'completion_date', 'date'], ['Estimated', 'estimated_cost', 'money'], ['Paid', 'amount_paid', 'money'], ['Area', 'area'], ['Local name', 'local_name']], $HQ, 'No maintenance job on record for this search.', false) ?>
<?php else: ?><p class="muted" style="font-size:12px">Search a campus or Unit ID above to see its past maintenance jobs.</p><?php endif; ?>
<?php if (is_admin()): ?><form method="post" enctype="multipart/form-data" class="rep-form no-print" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="upload_history">
<div><label>Upload a newer Maintenance Status sheet (.xlsx) — replaces the history</label><input type="file" name="file" accept=".xlsx" required></div><div><button class="btn sm" data-confirm="Replace the maintenance history with this sheet?">Upload</button></div></form><?php endif; ?>
<?php render_page('Campus List', ob_get_clean(), number_format($total) . ' units');
