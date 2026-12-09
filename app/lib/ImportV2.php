<?php
/**
 * v2 sheets of the master workbook:
 *   Budget 2026-27, Maintenance Backend (campus list), Maintenance Data,
 *   Opex Staff, Departmental Opex, Opex Advances.
 * Parsed together with the Data sheet; committed in the same transaction, audited (undo works).
 */
declare(strict_types=1);

trait ImportV2
{
    // (constants MAINT_MASTER / MAINT_BILL live in WorkbookImporter — traits cannot hold constants before PHP 8.2)
    public array $v2 = [];

    /* ------------------------------------------------------------------ helpers */
    private function v2cell(array $cells, int $c)
    {
        if (!isset($cells[$c])) return null;
        $v = $cells[$c]['v'];
        if (is_array($v)) return null;
        if (is_string($v)) { $v = self::clean($v); if ($v === '') return null; }
        return $v;
    }
    private function v2conv(array $cells, int $c, string $type, string $addr, string $label)
    {
        if (!isset($cells[$c])) return null;
        $cell = $cells[$c];
        if ($cell['f'] !== null && ($cell['v'] === null || $cell['v'] === '')) return null;   // formula template cell
        [$ok, $v] = $this->convert(['v' => $cell['v'], 'f' => null], $type, $addr, $label);
        return $ok ? $v : null;
    }
    private function v2rows(XlsxReader $x, string $sheet, int $from = 1): array
    {
        $out = [];
        $x->eachRow($sheet, function ($r, $cells) use (&$out) { $out[$r] = $cells; return true; }, null, $from);
        return $out;
    }
    private static function v2text($v): ?string
    {
        if ($v === null) return null;
        if (is_float($v) && floor($v) == $v) $v = (string)(int)$v;
        $v = trim((string)$v);
        return $v === '' ? null : $v;
    }

    /* ------------------------------------------------------------------ parse */
    public function parseV2(XlsxReader $x): void
    {
        $this->v2 = ['budget' => [], 'budget_fy' => null, 'campuses' => [], 'maint' => [], 'staff' => [], 'claims' => [], 'oadv' => [], 'solar' => []];
        if ($this->wants('budget') && $x->hasSheet('Budget 2026-27')) $this->parseBudget($x, 'Budget 2026-27');
        $this->rmBackend = $x->hasSheet('School Building R&M Backend') ? 'School Building R&M Backend' : ($x->hasSheet('Maintenance Backend') ? 'Maintenance Backend' : null);
        $this->rmData = $x->hasSheet('School Building R&M Data') ? 'School Building R&M Data' : ($x->hasSheet('Maintenance Data') ? 'Maintenance Data' : null);
        if ($this->rmBackend && $this->wants('campus')) $this->parseCampuses($x);
        if ($this->rmData && $this->wants('rm')) $this->parseMaint($x);
        if ($this->wants('solar_only') && $x->hasSheet('Solar Only Projects')) $this->parseSolarOnly($x);
        if ($this->wants('opex_staff') && $x->hasSheet('Opex Staff')) $this->parseStaff($x);
        if ($this->wants('opex_claims') && $x->hasSheet('Departmental Opex')) $this->parseClaims($x);
        if ($this->wants('opex_advances') && $x->hasSheet('Opex Advances')) $this->parseOpexAdv($x);
    }

    private function parseBudget(XlsxReader $x, string $sheet): void
    {
        $grp = null; $sub = null; $fy = null; $sort = 0;
        foreach ($this->v2rows($x, $sheet) as $r => $cells) {
            $b = self::v2text($this->v2cell($cells, 2)); $c = self::v2text($this->v2cell($cells, 3));
            $d = self::v2text($this->v2cell($cells, 4)); $e = $cells[5]['v'] ?? null; $ef = $cells[5]['f'] ?? null;
            if ($b === 'Financial Year') { $fy = $c; continue; }
            if ($b && preg_match('/^([A-D])\. /', $b, $m)) { $grp = ['A' => 'new_projects', 'B' => 'solar', 'C' => 'maintenance', 'D' => 'opex'][$m[1]]; $sub = null; continue; }
            if (!$grp || !$c) continue;
            if (in_array(strtolower((string)$b), ['item code', 's.no', 'gl code'], true)) continue;
            if ($ef === null && ($e === null || $e === '') && $grp === 'maintenance') { $sub = $c; continue; }
            if (stripos($c, 'total') !== false || $ef !== null || !is_numeric($e)) continue;
            $nos = null; $avg = null; $tracked = $d;
            if ($grp === 'maintenance' && $d && preg_match('/^([\d,]+)\s*x\s*([\d,.]+)$/', $d, $m2)) { $nos = (int)str_replace(',', '', $m2[1]); $avg = (float)str_replace(',', '', $m2[2]); $tracked = null; }
            $this->v2['budget'][] = ['grp' => $grp, 'subgroup' => $sub, 'code' => $grp === 'maintenance' ? null : $b, 'name' => $c, 'tracked_as' => $tracked,
                                     'nos' => $nos, 'avg_cost' => $avg, 'amount' => round((float)$e, 2), 'sort_order' => ++$sort];
        }
        $this->v2['budget_fy'] = $fy ?: (string)setting('current_fy', '2026-27');
        if (!$this->v2['budget']) $this->issue('warning', $sheet, 'Budget', '', 'No budget heads found on this sheet.');
    }

    private function parseCampuses(XlsxReader $x): void
    {
        $head = []; $want = ['region' => 'region', 'e compound' => 'e_compound', 'campus' => 'campus', 'last maintained year' => 'last_maintained_year',
                             'schoolid' => 'school_id', 'unit id' => 'unit_id', 'school establishment year' => 'school_est_year'];
        $col = [];
        foreach ($this->v2rows($x, $this->rmBackend) as $r => $cells) {
            if ($r === 1) {
                foreach ($cells as $c => $cell) { $n = self::norm($cell['v'] ?? ''); $head[$c] = (string)($cell['v'] ?? ''); if (isset($want[$n]) && !isset($col[$want[$n]])) $col[$want[$n]] = $c; }
                continue;
            }
            $rec = [];
            foreach ($col as $k => $c) $rec[$k] = self::v2text($this->v2cell($cells, $c));
            if (!$rec['unit_id'] && !$rec['school_id'] && !$rec['campus']) continue;
            $rec['unit_id'] = ctype_digit((string)$rec['unit_id']) ? (int)$rec['unit_id'] : null;
            $rec['school_id'] = ctype_digit((string)$rec['school_id']) ? (int)$rec['school_id'] : null;
            $all = [];
            foreach ($cells as $c => $cell) if (isset($head[$c]) && $head[$c] !== '' && !is_array($cell['v']) && $cell['v'] !== null && $cell['v'] !== '') $all[$head[$c]] = $cell['v'];
            $rec['data_json'] = json_encode($all, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
            $this->v2['campuses'][] = $rec;
        }
    }

    private function parseMaint(XlsxReader $x): void
    {
        $rows = $this->v2rows($x, $this->rmData);
        $h1 = $rows[1] ?? []; $h2 = $rows[2] ?? [];
        $map = []; $block = null; $max = max(array_keys($h1 + $h2) ?: [0]);
        for ($c = 1; $c <= $max; $c++) {
            $t = self::v2text($h1[$c]['v'] ?? null); $s = self::v2text($h2[$c]['v'] ?? null);
            if ($t !== null) {
                $n = self::norm($t);
                $bt = null;
                if (preg_match('/^rb (\d+)$/', $n, $m)) $bt = ['running', (int)$m[1], 'RB ' . sprintf('%02d', $m[1])];
                elseif ($n === 'final bill') $bt = ['final', 1, 'FINAL'];
                elseif (preg_match('/^material rb (\d+)$/', $n, $m)) $bt = ['material', (int)$m[1], 'MRB ' . sprintf('%02d', $m[1])];
                elseif (preg_match('/^ofm rb (\d+)$/', $n, $m)) $bt = ['ofm', (int)$m[1], 'OFM ' . sprintf('%02d', $m[1])];
                if ($bt) $block = $bt;
                else { $block = null; if (isset(self::MAINT_MASTER[$n])) $map[$c] = ['m', self::MAINT_MASTER[$n][0], self::MAINT_MASTER[$n][1], $t]; continue; }
            }
            if ($block && $s !== null) { $n = self::norm($s); if (isset(self::MAINT_BILL[$n])) $map[$c] = ['b', $block, self::MAINT_BILL[$n][0], self::MAINT_BILL[$n][1], $block[2] . ' / ' . $s]; }
        }
        $keys = [];
        foreach ($rows as $r => $cells) {
            if ($r < 3) continue;
            $p = ['row' => $r, 'fields' => [], 'bills' => []];
            foreach ($map as $c => $m) {
                $addr = XlsxReader::colLetter($c) . $r;
                if ($m[0] === 'm') {
                    $v = $m[2] === 'ids' ? self::v2text($this->v2cell($cells, $c)) : ($m[2] === 'text' ? self::v2text($this->v2cell($cells, $c)) : $this->v2conv($cells, $c, $m[2], $addr, $m[3]));
                    if ($v !== null) $p['fields'][$m[1]] = $v;
                } else {
                    $v = $m[3] === 'text' ? self::v2text($this->v2cell($cells, $c)) : $this->v2conv($cells, $c, $m[3], $addr, $m[4]);
                    if ($v === null) continue;
                    [$bt, $seq, $ref] = $m[1];
                    $p['bills']["$bt#$seq"]['type'] = $bt; $p['bills']["$bt#$seq"]['seq'] = $seq; $p['bills']["$bt#$seq"]['ref'] = $ref;
                    $p['bills']["$bt#$seq"]['fields'][$m[2]] = $v;
                }
            }
            if (!$p['fields'] && !$p['bills']) continue;
            if (!$p['fields'] && $p['bills']) { $this->issue('error', 'R&M Data row ' . $r, 'Maintenance', '', 'Row has bills but no project details.'); continue; }
            $f = $p['fields'];
            if (!empty($f['budget_category']) && !in_array($f['budget_category'], array_column(array_filter($this->v2['budget'], fn($b) => $b['grp'] === 'maintenance'), 'name'), true)
                && !val("SELECT 1 FROM budget_heads WHERE grp='maintenance' AND name=?", [$f['budget_category']]))
                $this->issue('warning', 'R&M Data row ' . $r, 'Budget category', $f['budget_category'], 'Not one of the maintenance budget heads.');
            if (empty($f['budget_category'])) $this->issue('warning', 'R&M Data row ' . $r, 'Budget category', '', 'Budget category is blank — it will not count in the L.E.');
            $key = !empty($f['pr_no']) ? 'PR:' . strtolower($f['pr_no']) . '|' . ($f['financial_year'] ?? '')
                 : 'ID:' . strtolower(($f['unit_ids'] ?? '') . '|' . ($f['school_ids'] ?? '') . '|' . ($f['contractor_name'] ?? '') . '|' . ($f['financial_year'] ?? ''));
            if (isset($keys[$key])) { $this->issue('error', 'R&M Data row ' . $r, 'PR No.', $f['pr_no'] ?? '', 'Same maintenance project appears twice (also row ' . $keys[$key] . ').'); continue; }
            $keys[$key] = $r; $p['key'] = $key;
            $this->v2['maint'][] = $p;
        }
    }

    private function parseStaff(XlsxReader $x): void
    {
        $seen = [];
        foreach ($this->v2rows($x, 'Opex Staff', 3) as $r => $cells) {
            $name = self::v2text($this->v2cell($cells, 2));
            if (!$name) continue;
            if (isset($seen[strtolower($name)])) { $this->issue('error', 'Opex Staff B' . $r, 'Name', $name, 'Name appears twice in the staff list.'); continue; }
            $seen[strtolower($name)] = 1;
            $this->v2['staff'][] = ['name' => $name, 'designation' => self::v2text($this->v2cell($cells, 3)), 'department' => self::v2text($this->v2cell($cells, 4))];
        }
    }

    private function parseClaims(XlsxReader $x): void
    {
        $rows = $this->v2rows($x, 'Departmental Opex');
        $h1 = $rows[1] ?? []; $h2 = $rows[2] ?? [];
        $months = ['july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12, 'january' => 1, 'february' => 2,
                   'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6];
        $col = ['head' => 2, 'name' => 3, 'year' => 4, 'lump' => 5]; $blocks = []; $cur = null;
        $max = max(array_keys($h1 + $h2) ?: [0]);
        for ($c = 1; $c <= $max; $c++) {
            $t = self::norm($h1[$c]['v'] ?? ''); $s = self::norm($h2[$c]['v'] ?? '');
            if ($t === 'budget head') $col['head'] = $c; elseif ($t === 'name') $col['name'] = $c; elseif ($t === 'budgeted year') $col['year'] = $c;
            elseif (strpos($t, 'payment july') === 0) $col['lump'] = $c;
            if (isset($months[$t])) $cur = $months[$t]; elseif ($t !== '') $cur = null;
            if ($cur !== null && $s !== '') {
                $f = ['ho receiving' => 'ho_receiving_date', 'handover to accounts' => 'handover_date', 'submission in finance' => 'submission_date',
                      'payment transfer date' => 'payment_date', 'workdone amount' => 'amount', 'advance recovery' => 'recovery_pct', 'amount paid to contractor' => 'amount_paid'][$s] ?? null;
                if ($f) $blocks[$cur][$f] = $c;
            }
        }
        $seen = [];
        foreach ($rows as $r => $cells) {
            if ($r < 3) continue;
            $head = self::v2text($this->v2cell($cells, $col['head'])); $name = self::v2text($this->v2cell($cells, $col['name']));
            $fy = self::v2text($this->v2cell($cells, $col['year'])) ?: (string)setting('current_fy', '2026-27');
            $lump = $this->v2conv($cells, $col['lump'], 'money', XlsxReader::colLetter($col['lump']) . $r, 'Payment July-September');
            $items = [];
            $y0 = (int)substr($fy, 0, 4);
            if ($lump !== null) $items[] = ['period_month' => sprintf('%04d-07-01', $y0), 'is_lump' => 1, 'amount' => $lump];
            foreach ($blocks as $mn => $fc) {
                $it = [];
                foreach ($fc as $f => $c) {
                    $v = $this->v2conv($cells, $c, in_array($f, ['amount', 'amount_paid'], true) ? 'money' : ($f === 'recovery_pct' ? 'pct' : 'date'), XlsxReader::colLetter($c) . $r, 'Opex ' . $f);
                    if ($v !== null) $it[$f] = $v;
                }
                if (array_diff(array_keys($it), ['recovery_pct', 'amount_paid'])) { $it['period_month'] = sprintf('%04d-%02d-01', $mn >= 7 ? $y0 : $y0 + 1, $mn); $it['is_lump'] = 0; $items[] = $it; }
            }
            if (!$items) continue;
            if (!$head) { $this->issue('error', 'Departmental Opex row ' . $r, 'Budget Head', '', 'Row has amounts but no Budget Head.'); continue; }
            if (!$name) $this->issue('warning', 'Departmental Opex row ' . $r, 'Name', '', 'Row has amounts but no Name — it counts for the head but not for any person.');
            $k = strtolower(($name ?? '') . '|' . $head . '|' . $fy);
            if (isset($seen[$k])) { $this->issue('error', 'Departmental Opex row ' . $r, 'Name + Budget Head', $name, 'Same person and head appear twice (also row ' . $seen[$k] . ').'); continue; }
            $seen[$k] = $r;
            foreach ($items as $it) $this->v2['claims'][] = ['staff_name' => $name, 'head_name' => $head, 'financial_year' => $fy, 'row' => $r] + $it;
        }
    }

    private function parseOpexAdv(XlsxReader $x): void
    {
        foreach ($this->v2rows($x, 'Opex Advances', 3) as $r => $cells) {
            $name = self::v2text($this->v2cell($cells, 2)); $head = self::v2text($this->v2cell($cells, 3));
            $a = ['submission_date' => $this->v2conv($cells, 4, 'date', 'D' . $r, 'Submission'), 'paid_date' => $this->v2conv($cells, 5, 'date', 'E' . $r, 'Advance Paid Date'),
                  'amount' => $this->v2conv($cells, 6, 'money', 'F' . $r, 'Advance Amount')];   // no refund: advance is deducted from the next claim(s)
            if (!$name && !array_filter($a, fn($v) => $v !== null)) continue;
            if (!$name || !$head) { $this->issue('error', 'Opex Advances row ' . $r, 'Name / Budget Head', '', 'Advance needs both Name and Budget Head.'); continue; }
            $this->v2['oadv'][] = ['staff_name' => $name, 'head_name' => $head, 'row' => $r] + $a;
        }
    }

    private ?string $rmBackend = null;
    private ?string $rmData = null;

    private function parseSolarOnly(XlsxReader $x): void
    {
        $rows = $this->v2rows($x, 'Solar Only Projects');
        $h1 = $rows[1] ?? []; $h2 = $rows[2] ?? []; $max = max(array_keys($h1 + $h2) ?: [0]);
        $M = ['unit id' => ['unit_id', 'text'], 'project name' => ['name', 'text'], 'region' => ['region', 'text'], 'build year' => ['solar_build_year', 'text'], 'solar build year' => ['solar_build_year', 'text'],
              'contractor supplier name' => ['contractor_name', 'text'], 'contractor supplier' => ['contractor_name', 'text'], 'programme' => ['programme', 'text'], 'unit configuration' => ['unit_config', 'text'],
              'solar requisition amount' => ['solar_requisition', 'money'], 'solar awarded amount' => ['solar_awarded', 'money']];
        $AD = ['invoice date' => 'adv_invoice_date', 'submission in finance' => 'adv_submission_date', 'paid date payment transfer' => 'adv_paid_date', 'advance amount' => 'adv_amount', 'opening recovered' => 'adv_opening_recovered'];
        $BF = ['contractor supplier name' => ['supplier_name', 'text'], 'ho receiving' => ['ho_receiving_date', 'date'], 'handover to accounts' => ['handover_date', 'date'],
               'invoice date' => ['invoice_date', 'date'], 'invoice ref no' => ['invoice_ref', 'text'], 'submission in finance' => ['submission_date', 'date'],
               'payment transfer date' => ['payment_date', 'date'], 'workdone amount' => ['workdone_amount', 'money'], 'solar adv recovery' => ['recovery_pct', 'pct'],
               'amount paid to contractor' => ['amount_paid', 'money']];
        $map = []; $blk = 'p';
        for ($c = 1; $c <= $max; $c++) {
            $t = self::norm($h1[$c]['v'] ?? ''); $s2 = self::norm($h2[$c]['v'] ?? '');
            if ($t === 'solar advance') $blk = 'a'; elseif ($t === 'solar bill 01') $blk = 'b'; elseif ($t === 'solar final bill') $blk = 'f'; elseif ($t === 'auto') $blk = 'x';
            if ($blk === 'p' && isset($M[$s2])) $map[$c] = ['p', $M[$s2][0], $M[$s2][1]];
            elseif ($blk === 'a' && isset($AD[$s2])) $map[$c] = ['p', $AD[$s2], strpos($AD[$s2], 'date') ? 'date' : 'money'];
            elseif (($blk === 'b' || $blk === 'f') && isset($BF[$s2])) $map[$c] = [$blk, $BF[$s2][0], $BF[$s2][1]];
        }
        $seen = [];
        foreach ($rows as $r => $cells) {
            if ($r < 3) continue;
            $p = ['row' => $r, 'fields' => [], 'b' => [], 'f' => []];
            foreach ($map as $c => [$k, $f, $t]) {
                $v = $t === 'text' ? self::v2text($this->v2cell($cells, $c)) : $this->v2conv($cells, $c, $t, XlsxReader::colLetter($c) . $r, 'Solar Only ' . $f);
                if ($v === null) continue;
                if ($k === 'p') $p['fields'][$f] = $v; else $p[$k][$f] = $v;
            }
            if (!$p['fields'] && !$p['b'] && !$p['f']) continue;
            if (empty($p['fields']['name'])) { $this->issue('error', 'Solar Only Projects row ' . $r, 'Project Name', '', 'Project Name is required.'); continue; }
            $k = strtolower($p['fields']['name'] . '|' . ($p['fields']['solar_build_year'] ?? ''));
            if (isset($seen[$k])) { $this->issue('error', 'Solar Only Projects row ' . $r, 'Project Name', $p['fields']['name'], 'Same project appears twice (also row ' . $seen[$k] . ').'); continue; }
            $seen[$k] = $r; $this->v2['solar'][] = $p;
        }
    }

    public function summaryV2(): array
    {
        $mb = 0; foreach ($this->v2['maint'] ?? [] as $p) $mb += count($p['bills']);
        return ['v2' => ['budget_heads' => count($this->v2['budget'] ?? []), 'campuses' => count($this->v2['campuses'] ?? []),
            'maint_projects' => count($this->v2['maint'] ?? []), 'maint_bills' => $mb, 'opex_staff' => count($this->v2['staff'] ?? []),
            'opex_claims' => count($this->v2['claims'] ?? []), 'opex_advances' => count($this->v2['oadv'] ?? []), 'solar_only' => count($this->v2['solar'] ?? [])]];
    }

    /* ------------------------------------------------------------------ commit */
    private function v2upsert(string $table, string $entity, ?int $id, array $f, int $batchId, string $mode, array &$cnt, string $label): int
    {
        if (!$id) {
            $cols = array_keys($f);
            q("INSERT INTO $table (" . implode(',', $cols) . ', import_batch_id) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ',?)', array_merge(array_values($f), [$batchId]));
            $id = (int)db()->lastInsertId();
            audit($entity, $id, 'create', null, null, mb_strimwidth($label, 0, 200), $batchId);
            $cnt[$entity . '_created'] = ($cnt[$entity . '_created'] ?? 0) + 1;
            return $id;
        }
        $n = $this->updateRow($table, $entity, $id, $f, array_keys($f), $mode === 'first_load' ? 'overwrite' : $mode, $batchId);
        if ($n) $cnt[$entity . '_updated'] = ($cnt[$entity . '_updated'] ?? 0) + 1;
        return $id;
    }

    public function commitV2(int $batchId, string $mode): array
    {
        $cnt = [];
        $fy = $this->v2['budget_fy'] ?? null;
        foreach ($this->v2['budget'] ?? [] as $b) {
            $id = val('SELECT id FROM budget_heads WHERE financial_year = ? AND grp = ? AND name = ?', [$fy, $b['grp'], $b['name']]);
            $this->v2upsert('budget_heads', 'budget_head', $id ? (int)$id : null, ['financial_year' => $fy] + $b, $batchId, $mode === 'fill_blanks' ? 'overwrite' : $mode, $cnt, $b['name']);
        }
        foreach ($this->v2['campuses'] ?? [] as $c) {
            $id = $c['unit_id'] ? val('SELECT id FROM maint_campuses WHERE unit_id = ?', [$c['unit_id']])
                                : val('SELECT id FROM maint_campuses WHERE unit_id IS NULL AND school_id <=> ? AND campus <=> ?', [$c['school_id'], $c['campus']]);
            $this->v2upsert('maint_campuses', 'maint_campus', $id ? (int)$id : null, $c, $batchId, 'overwrite', $cnt, (string)($c['campus'] ?? $c['unit_id']));
        }
        foreach ($this->v2['maint'] ?? [] as $p) {
            $f = $p['fields'];
            $id = !empty($f['pr_no']) ? val('SELECT id FROM maint_projects WHERE pr_no = ? AND financial_year <=> ?', [$f['pr_no'], $f['financial_year'] ?? null])
                : val('SELECT id FROM maint_projects WHERE pr_no IS NULL AND unit_ids <=> ? AND school_ids <=> ? AND contractor_name <=> ? AND financial_year <=> ?',
                      [$f['unit_ids'] ?? null, $f['school_ids'] ?? null, $f['contractor_name'] ?? null, $f['financial_year'] ?? null]);
            $all = array_fill_keys(array_column(self::MAINT_MASTER, 0), null);
            $f = $mode === 'fill_blanks' && $id ? $f : array_merge($all, $f);
            $mid = $this->v2upsert('maint_projects', 'maint_project', $id ? (int)$id : null, $f, $batchId, $mode, $cnt, (string)($f['pr_no'] ?? $f['contractor_name'] ?? 'maintenance'));
            if (!$id) q('UPDATE maint_projects SET serial_no = id, created_by = ? WHERE id = ?', [uid(), $mid]);
            foreach ($p['bills'] as $b) {
                $bid = val('SELECT id FROM maint_bills WHERE maint_project_id = ? AND bill_type = ? AND seq_no = ?', [$mid, $b['type'], $b['seq']]);
                $bf = $b['fields'];
                if (!$bid) $bf = ['maint_project_id' => $mid, 'bill_type' => $b['type'], 'seq_no' => $b['seq'], 'bill_ref' => $b['ref']] + $bf;
                $this->v2upsert('maint_bills', 'maint_bill', $bid ? (int)$bid : null, $bf, $batchId, $mode, $cnt, $b['ref']);
            }
            recalc_maint_project($mid);
        }
        foreach ($this->v2['staff'] ?? [] as $s) {
            $id = val('SELECT id FROM opex_staff WHERE name = ?', [$s['name']]);
            $this->v2upsert('opex_staff', 'opex_staff', $id ? (int)$id : null, $s, $batchId, $mode === 'fill_blanks' ? 'fill_blanks' : 'overwrite', $cnt, $s['name']);
        }
        foreach ($this->v2['claims'] ?? [] as $c) {
            $row = $c['row']; unset($c['row']);
            $c += ['ho_receiving_date' => null, 'handover_date' => null, 'submission_date' => null, 'payment_date' => null, 'amount' => null, 'recovery_pct' => null, 'amount_paid' => null];
            $id = val('SELECT id FROM opex_claims WHERE staff_name <=> ? AND head_name = ? AND financial_year = ? AND period_month = ?', [$c['staff_name'], $c['head_name'], $c['financial_year'], $c['period_month']]);
            $this->v2upsert('opex_claims', 'opex_claim', $id ? (int)$id : null, $c, $batchId, $mode, $cnt, ($c['staff_name'] ?? '-') . ' ' . $c['period_month']);
        }
        foreach ($this->v2['oadv'] ?? [] as $a) {
            unset($a['row']);
            $id = val('SELECT id FROM opex_advances WHERE staff_name = ? AND head_name = ? AND paid_date <=> ? AND submission_date <=> ? LIMIT 1',
                      [$a['staff_name'], $a['head_name'], $a['paid_date'], $a['submission_date']]);
            $this->v2upsert('opex_advances', 'opex_advance', $id ? (int)$id : null, $a, $batchId, $mode, $cnt, $a['staff_name'] . ' ' . $a['paid_date']);
        }
        $allP = ['unit_id', 'name', 'region', 'programme', 'unit_config', 'solar_build_year', 'contractor_name', 'solar_requisition', 'solar_awarded', 'adv_invoice_date', 'adv_submission_date', 'adv_paid_date', 'adv_amount', 'adv_opening_recovered'];
        $allB = ['amount_paid', 'ho_receiving_date', 'handover_date', 'invoice_date', 'invoice_ref', 'submission_date', 'payment_date', 'workdone_amount', 'recovery_pct'];
        foreach ($this->v2['solar'] ?? [] as $p) {
            $f = $p['fields'];
            $id = val('SELECT id FROM solar_projects WHERE name = ? AND solar_build_year <=> ?', [$f['name'], $f['solar_build_year'] ?? null]);
            if ($id && $mode !== 'fill_blanks') $f = array_merge(array_fill_keys($allP, null), $f);
            $sid = $this->v2upsert('solar_projects', 'solar_project', $id ? (int)$id : null, $f, $batchId, $mode, $cnt, $f['name']);
            foreach (['b' => ['solar', 1, 'Solar 01'], 'f' => ['solar_final', 1, 'Solar Final']] as $k => [$bt, $seq, $ref]) {
                if (!$p[$k]) continue;
                $bid = val('SELECT id FROM solar_project_bills WHERE solar_project_id = ? AND bill_type = ? AND seq_no = ?', [$sid, $bt, $seq]);
                $bf = $p[$k];
                if ($bid && $mode !== 'fill_blanks') $bf = array_merge(array_fill_keys($bt === 'solar' ? $allB : array_diff($allB, ['recovery_pct']), null), $bf);
                if (!$bid) $bf = ['solar_project_id' => $sid, 'bill_type' => $bt, 'seq_no' => $seq, 'bill_ref' => $ref] + $bf;
                $this->v2upsert('solar_project_bills', 'solar_bill', $bid ? (int)$bid : null, $bf, $batchId, $mode, $cnt, $ref);
            }
            recalc_solar_project($sid);
        }
        return ['v2' => $cnt];
    }
}
