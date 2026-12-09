<?php
/**
 * Excel importer for the TCF Project Accounting Dashboard workbook
 * and the Accrual_Capex file.
 *
 *  parse()  — reads the file and validates every cell. Writes nothing.
 *  commit() — writes everything in ONE database transaction (all or nothing),
 *             stamping every created/changed row with the import batch id.
 *  undo()   — reverses a committed batch using the audit log.
 *
 * Columns are located by HEADER NAME (block title in the header row + field
 * name in the row below), never by column letter, so the import keeps working
 * when columns are inserted or moved in Excel.
 */
declare(strict_types=1);

class ImportIssue
{
    public static function make(string $level, string $cell, string $field, $value, string $msg, array $extra = []): array
    {
        if (is_array($value)) $value = $value['error'] ?? json_encode($value);
        return array_merge(['level' => $level, 'cell' => $cell, 'field' => $field,
            'value' => $value === null ? '' : (string)$value, 'msg' => $msg], $extra);
    }
}

class WorkbookImporter
{
    use ImportV2;

    /** null = import everything; otherwise a list of parts (see IMPORT_PARTS) */
    public ?array $only = null;
    const IMPORT_PARTS = ['new_projects' => 'New Projects & Solar (Data sheet + mobilization / solar advances)', 'solar_only' => 'Solar Only projects',
        'budget' => 'Budget heads', 'campus' => 'School Building R&M campus list (Backend)', 'rm' => 'School Building R&M projects & bills',
        'opex_staff' => 'Opex staff list', 'opex_claims' => 'Opex claims', 'opex_advances' => 'Opex advances'];
    public function wants(string $part): bool { return $this->only === null || in_array($part, $this->only, true); }

    const MAINT_MASTER = ['budget category' => ['budget_category', 'text'], 'school id' => ['school_ids', 'ids'], 'unit id' => ['unit_ids', 'ids'],
        'current maintenance fy' => ['financial_year', 'text'], 'contractor name' => ['contractor_name', 'text'], 'supplier name' => ['supplier_name', 'text'],
        'pr date' => ['pr_date', 'date'], 'pr no' => ['pr_no', 'text'], 'loa date' => ['loa_date', 'date'], 'loa no' => ['loa_no', 'text'],
        'awarded amount w o tax' => ['award_wo_tax', 'money'], 'tax amount' => ['award_tax', 'money'],
        'campus description manual used when id not in backend' => ['manual_campus', 'text'],
        'region manual used when id not in backend' => ['manual_region', 'text'], 'remarks' => ['remarks', 'text']];
    const MAINT_BILL = ['ho receiving' => ['ho_receiving_date', 'date'], 'handover to accounts' => ['handover_date', 'date'], 'invoice date' => ['invoice_date', 'date'],
        'invoice ref no' => ['invoice_ref', 'text'], 'submission in finance' => ['submission_date', 'date'], 'payment transfer date' => ['payment_date', 'date'],
        'workdone amount' => ['workdone_amount', 'money'], 'tax amount' => ['tax_amount', 'money'], 'contractor supplier name' => ['supplier_name', 'text'],
        'tax' => ['tax_pct', 'pct'], 'amount paid to contractor' => ['amount_paid', 'money']];


    /* ---------- column dictionaries (normalised header => [target, type]) ---------- */
    const MASTER = [
        'unit id' => ['unit_id', 'text'],
        'project name' => ['name', 'text'],
        'contractor name' => ['contractor_name', 'text'],
        'supplier name' => ['supplier_name', 'text'],
        'build year' => ['build_year_id', 'lookup:financial_year'],
        'region' => ['region_id', 'lookup:region'],
        'programme' => ['programme_id', 'lookup:programme'],
        'program' => ['programme_id', 'lookup:programme'],
        'unit configuration' => ['unit_config_id', 'lookup:unit_config'],
        'no of units' => ['no_of_units', 'int'],
        'no of requisition' => ['no_of_requisitions', 'int'],
        'no of requisitions' => ['no_of_requisitions', 'int'],
        'donor status' => ['donor_status_id', 'lookup:donor_status'],
        'project type' => ['project_type_id', 'lookup:project_type'],
        'donor building cost amount' => ['donor_building_cost', 'money'],
        'donor construction provincial tax amount' => ['donor_tax', 'money'],
        'requisition raised' => ['requisition_raised', 'yn'],
        'requisition covered area' => ['requisition_area', 'money'],
        'consultancy budget' => ['budget_consultancy', 'money'],
        'building budget' => ['budget_building', 'money'],
        'provincial tax budget' => ['budget_tax', 'money'],
        'budget submitted' => ['budget_submitted', 'yn'],
        'submitted construction budget cost' => ['submitted_budget', 'money_manual'],
        'consultancy award cost bpr cost reference' => ['award_consultancy', 'money_manual'],
        'consultancy award cost' => ['award_consultancy', 'money_manual'],
        'building award cost' => ['award_building', 'money'],
        'provincial tax on award cost' => ['award_tax', 'money'],
        'expected cost of ofm steel material' => ['ofm_expected_cost', 'money'],
        'award covered area' => ['award_area', 'money'],
        'award date' => ['award_date', 'date'],
        'project awarded' => ['is_awarded', 'yn'],
        'expected saving for ofm' => ['ofm_expected_saving', 'money'],
        'engineering estimate of total construction' => ['engineering_estimate', 'money'],
        'actual covered area' => ['actual_area', 'money_manual'],
        'project closed' => ['is_closed', 'yn'],
        'paid till june 2026' => ['paid_till_jun_2026', 'money'],
        'paid till august 2026 jul aug 2026' => ['paid_jul_aug_2026', 'money'],
        'paid till august 2026' => ['paid_jul_aug_2026', 'money'],
        'mobilization advance issue date' => ['adv:mobilization:issue_date', 'date'],
        'mobilization advance amount' => ['adv:mobilization:amount', 'money'],
        'mobilization advance recovered amount' => ['adv:mobilization:recovered_amount', 'money'],
        'solar requisition amount' => ['solar_requisition', 'money'],
        'solar awarded amount' => ['solar_awarded', 'money'],
        'solar build year' => ['solar_build_year_id', 'lookup:financial_year'],
        'opening retention held manual' => ['opening_retention_held', 'money'],
        'opening consultancy paid manual' => ['opening_consultancy_paid', 'money'],
        'additional donor amount received' => ['additional_donor_received', 'money'],
        'solar advance issue date' => ['adv:solar:issue_date', 'date'],
        'solar advance amount' => ['adv:solar:amount', 'money'],
        'solar advance recovered amount' => ['adv:solar:recovered_amount', 'money'],
        // read only to reconcile totals after import (ERP recalculates these)
        'donor commitment amount' => ['recon:donor', 'recon'],
        'total construction budget cost' => ['recon:budget', 'recon'],
        'total project award cost' => ['recon:award', 'recon'],
        'actual total project cost' => ['recon:actual', 'recon'],
    ];

    /** Formula / helper columns that are recalculated by the ERP and not imported. */
    const IGNORED = ['s no', 'status bill stage', 'status', 'donor pitched amount', 'submitted construction budget cost mirror',
        'awarded total project cost', 'closed actual total project cost', 'donor construction cost per sft',
        'total construction budget cost per sft', 'total construction award cost', 'project award cost per sft',
        'engineering estimate of total project', 'contractor profit percentage', 'actual consultancy cost',
        'actual construction cost', 'actual building cost', 'provincial tax on actual cost',
        'actual cost of ofm steel material', 'actual cost per sft', 'solar closing amount auto', 'retention hold', 'retention',
        'last payment date auto', 'days since payment auto', 'stale flag auto', 'key', 'advkey', 'retkey', 'solar advkey',
        'stuck max key', 'build year filter', 'region filter', 'programme filter', 'unit config filter', 'donor status filter',
        'project type filter', 'completed filter', 'award cost per sft'];

    const BILL_FIELDS = [
        'ho receiving' => ['ho_receiving_date', 'date'],
        'handover to accounts' => ['handover_date', 'date'],
        'invoice date' => ['invoice_date', 'date'],
        'invoice ref no' => ['invoice_ref', 'text'],
        'invoice ref' => ['invoice_ref', 'text'],
        'submission in finance' => ['submission_date', 'date'],
        'payment transfer date' => ['payment_date', 'date'],
        'workdone amount' => ['workdone_amount', 'money'],
        'amount released' => ['workdone_amount', 'money'],
        'tax amount' => ['tax_amount', 'money'],
        'total tax amount' => ['tax_amount', 'money'],
        'contractor apm verified' => ['apm_verified_amount', 'money'],
        'ho verified' => ['ho_verified_amount', 'money'],
        'remarks' => ['remarks', 'remark'],
        'contractor supplier name' => ['supplier_name', 'text'],
        'total workdone tax' => ['-', 'ignore'],
        'total paid amount to contractor' => ['-', 'legacy'],
        'retention hold 5 of building workdone auto' => ['-', 'ignore'],
        'mob adv recovery' => ['recovery_pct', 'pct'],
        'tax' => ['tax_pct', 'pct'],
        'tax auto' => ['-', 'ignore'],
        'amount paid to contractor' => ['amount_paid', 'money'],
        'solar adv recovery' => ['recovery_pct', 'pct'],
        'mob adv recovery auto balance' => ['-', 'ignore'],
        'solar adv recovery auto balance' => ['-', 'ignore'],
        'mob adv deduction auto' => ['-', 'ignore'],
        'solar adv deduction auto' => ['-', 'ignore'],
        'retention 5 auto' => ['-', 'ignore'],
        'net payable auto' => ['-', 'ignore'],
        'total workdone tax auto' => ['-', 'ignore'],
    ];

    const REMARKS = ['Hold due to Invoice', 'Hold due to Supporting Documents', 'Hold due to HOTO'];
    const LISTS_SHEET_MAP = ['fy' => 'financial_year', 'buildyear' => 'financial_year', 'region' => 'region', 'programme' => 'programme',
        'donorstatus' => 'donor_status', 'projecttype' => 'project_type', 'unitconfig' => 'unit_config'];

    public string $file;
    public array $issues = [];
    public array $columns = [];       // detection report
    public array $projects = [];      // parsed project rows
    public array $newListValues = []; // [list => [value,...]] from the Lists sheet, not yet in DB
    public array $accrual = [];
    public array $capex = [];
    public array $stats = [];
    public string $dataSheet = 'Data';
    public int $headerRow = 0;

    private array $lookupMap = [];    // [list][lower value] => id | 'new'

    public function __construct(string $file) { $this->file = $file; }

    public static function norm($s): string
    {
        $s = strtolower(str_replace("\xC2\xA0", ' ', (string)$s));
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }
    /** A value that counts as real data (template rows hold only 0 / "NO"). */
    protected static function meaningful($v): bool
    {
        if ($v === null || $v === '' || is_array($v)) return false;
        if (is_numeric($v)) return (float)$v != 0.0;
        return !in_array(strtolower(trim((string)$v)), ['no', 'n', 'false', '-', '0'], true);
    }

    protected static function clean($s): string
    {
        return trim(preg_replace('/[\x{00A0}\s]+/u', ' ', (string)$s));
    }

    protected function issue(string $level, string $cell, string $field, $value, string $msg, array $extra = []): void
    {
        $this->issues[] = ImportIssue::make($level, $cell, $field, $value, $msg, $extra);
    }

    /* ======================================================================= */
    /* PARSE                                                                   */
    /* ======================================================================= */
    protected function reset(): void
    {
        $this->issues = []; $this->columns = []; $this->projects = []; $this->newListValues = [];
        $this->accrual = []; $this->capex = []; $this->headerRow = 0; $this->v2 = [];
    }

    public function parse(): array
    {
        $this->reset();
        @set_time_limit(300);
        $x = new XlsxReader($this->file);
        $names = $x->sheetNames();
        if (!$this->wants('new_projects')) {
            $this->loadLookupMap();
            $this->parseV2($x);
            return $this->summary();
        }
        if (!$x->hasSheet('Data')) {
            // fall back: any sheet whose header contains "Project Name"
            $found = null;
            foreach ($names as $n) {
                $x->eachRow($n, function ($r, $cells) use (&$found, $n) {
                    foreach ($cells as $c) if (self::norm($c['v'] ?? '') === 'project name') { $found = $n; return false; }
                    return $r < 6;
                });
                if ($found) break;
            }
            if (!$found) throw new RuntimeException('No "Data" sheet (or any sheet with a "Project Name" header) was found. Sheets in this file: ' . implode(', ', $names));
            $this->dataSheet = $found;
        }
        $this->loadLookupMap();
        if ($x->hasSheet('Lists')) $this->parseLists($x);
        $this->parseData($x);
        if ($x->hasSheet('Backend')) $this->parseBackend($x);
        $this->parseV2($x);
        $this->finalChecks();
        return $this->summary();
    }

    private function loadLookupMap(): void
    {
        $this->lookupMap = [];
        foreach (rows('SELECT id, list_name, value FROM lookups') as $r) $this->lookupMap[$r['list_name']][strtolower(self::clean($r['value']))] = (int)$r['id'];
        foreach (rows('SELECT list_name, alias, lookup_id FROM lookup_aliases') as $r) $this->lookupMap[$r['list_name']][strtolower(self::clean($r['alias']))] = (int)$r['lookup_id'];
    }

    private function parseLists(XlsxReader $x): void
    {
        $colList = [];
        $x->eachRow('Lists', function ($r, $cells) use (&$colList) {
            if ($r === 1) {
                foreach ($cells as $c => $cell) {
                    $k = str_replace(' ', '', self::norm($cell['v'] ?? ''));
                    if (isset(self::LISTS_SHEET_MAP[$k]) && !isset(array_flip($colList)[self::LISTS_SHEET_MAP[$k]])) $colList[$c] = self::LISTS_SHEET_MAP[$k];
                }
                return true;
            }
            foreach ($colList as $c => $list) {
                $v = self::clean($cells[$c]['v'] ?? '');
                if ($v === '' || in_array(strtolower($v), ['all', 'not specified', '(not set)'], true)) continue;
                if (!isset($this->lookupMap[$list][strtolower($v)])) {
                    $this->lookupMap[$list][strtolower($v)] = 'new';
                    $this->newListValues[$list][] = $v;
                }
            }
            return true;
        });
    }

    private function parseData(XlsxReader $x): void
    {
        // 1) find the header row: the row that contains "Project Name"
        $head = []; $sub = []; $hr = 0;
        $x->eachRow($this->dataSheet, function ($r, $cells) use (&$head, &$sub, &$hr) {
            if ($hr === 0) {
                foreach ($cells as $cell) if (self::norm($cell['v'] ?? '') === 'project name') { $hr = $r; $head = $cells; return true; }
                return $r < 10;
            }
            if ($r === $hr + 1) { $sub = $cells; return false; }
            return true;
        });
        if ($hr === 0) throw new RuntimeException('Could not find the header row (a cell reading "Project Name") in the first 10 rows of the "' . $this->dataSheet . '" sheet.');
        $this->headerRow = $hr;

        // 2) map every column
        $maxCol = max(array_keys($head + $sub) ?: [0]);
        $map = []; $block = null;
        for ($c = 1; $c <= $maxCol; $c++) {
            $t = isset($head[$c]) ? self::clean(is_array($head[$c]['v']) ? '' : $head[$c]['v']) : '';
            $s = isset($sub[$c]) ? self::clean(is_array($sub[$c]['v']) ? '' : $sub[$c]['v']) : '';
            $L = XlsxReader::colLetter($c);
            if ($t === '' && $s === '') continue;
            if ($t !== '' && $s === '') {               // master column
                $block = null;
                $n = self::norm($t);
                if (isset(self::MASTER[$n])) {
                    [$target, $type] = self::MASTER[$n];
                    $map[$c] = ['kind' => 'master', 'target' => $target, 'type' => $type, 'label' => $t];
                    $this->columns[] = ['col' => $L, 'header' => $t, 'status' => $type === 'recon' ? 'reconcile' : 'matched', 'to' => $target];
                } elseif (in_array($n, self::IGNORED, true) || preg_match('/(auto|filter|key|per sft)$/', $n)) {
                    $this->columns[] = ['col' => $L, 'header' => $t, 'status' => 'ignored', 'to' => 'calculated by the ERP'];
                } else {
                    $this->columns[] = ['col' => $L, 'header' => $t, 'status' => 'unknown', 'to' => ''];
                    $this->issue('info', $L . $hr, $t, '', 'Column not recognised — its values will not be imported.');
                }
                continue;
            }
            if ($t !== '') $block = $this->parseBlockTitle($t);      // start of a bill block
            if ($block === null) {
                $this->columns[] = ['col' => $L, 'header' => trim($t . ' / ' . $s, ' /'), 'status' => 'unknown', 'to' => ''];
                continue;
            }
            if ($block['type'] === 'skip') {
                $this->columns[] = ['col' => $L, 'header' => $block['title'] . ' / ' . $s, 'status' => 'ignored', 'to' => 'calculated by the ERP'];
                continue;
            }
            $n = self::norm($s);
            if ($block['type'] === 'adv') {
                $k = preg_replace('/^(mob adv|solar adv) /', '', $n);
                $advMap = ['invoice date' => ['invoice_date', 'date'], 'submission in finance' => ['submission_date', 'date'],
                    'paid date payment transfer' => ['issue_date', 'date'], 'payment transfer date' => ['issue_date', 'date'],
                    'mobilization advance amount' => ['amount', 'money'], 'solar advance amount' => ['amount', 'money'], 'advance amount' => ['amount', 'money'],
                    'opening recovered before rb deduction' => ['opening_recovered', 'money'], 'opening recovered' => ['opening_recovered', 'money']];
                if (isset($advMap[$k])) {
                    [$field, $type] = $advMap[$k];
                    $map[$c] = ['kind' => 'master', 'target' => 'adv:' . $block['adv'] . ':' . $field, 'type' => $type, 'label' => $block['title'] . ' / ' . $s];
                    $this->columns[] = ['col' => $L, 'header' => $block['title'] . ' / ' . $s, 'status' => 'matched', 'to' => $block['adv'] . ' advance → ' . $field];
                } else {
                    $this->columns[] = ['col' => $L, 'header' => $block['title'] . ' / ' . $s, 'status' => 'ignored', 'to' => 'calculated by the ERP'];
                }
                continue;
            }
            if (isset(self::BILL_FIELDS[$n])) {
                [$field, $type] = self::BILL_FIELDS[$n];
                if ($type === 'ignore') { $this->columns[] = ['col' => $L, 'header' => $block['title'] . ' / ' . $s, 'status' => 'ignored', 'to' => 'calculated by the ERP']; continue; }
                $map[$c] = ['kind' => 'bill', 'btype' => $block['type'], 'seq' => $block['seq'], 'ref' => $block['ref'], 'field' => $field, 'type' => $type, 'label' => $block['title'] . ' / ' . $s];
                $this->columns[] = ['col' => $L, 'header' => $block['title'] . ' / ' . $s, 'status' => $type === 'legacy' ? 'unknown' : 'matched', 'to' => $block['ref'] . ' → ' . $field];
            } else {
                $this->columns[] = ['col' => $L, 'header' => $block['title'] . ' / ' . $s, 'status' => 'unknown', 'to' => ''];
                $this->issue('info', $L . ($hr + 1), $block['title'] . ' / ' . $s, '', 'Bill column not recognised — its values will not be imported.');
            }
        }
        $required = ['name', 'build_year_id'];
        $targets = array_column(array_filter($map, fn($m) => $m['kind'] === 'master'), 'target');
        foreach ($required as $rq) if (!in_array($rq, $targets, true)) throw new RuntimeException("Required column for \"$rq\" was not found in the header row.");

        // 3) stream the data rows (only mapped columns)
        $want = array_fill_keys(array_keys($map), true);
        $keys = [];
        $x->eachRow($this->dataSheet, function ($r, $cells) use ($map, &$keys) {
            if ($r <= $this->headerRow + 1) return true;
            $this->parseProjectRow($r, $cells, $map, $keys);
            return true;
        }, $want, $hr + 2);
    }

    private function parseBlockTitle(string $t): ?array
    {
        $n = self::norm($t);
        if (preg_match('/^rb (\d+)$/', $n, $m)) return ['type' => 'running', 'seq' => (int)$m[1], 'ref' => bill_ref('running', (int)$m[1]), 'title' => $t];
        if ($n === 'final bill' || $n === 'final') return ['type' => 'final', 'seq' => 1, 'ref' => 'FINAL', 'title' => $t];
        if (preg_match('/^rm (\d+)$/', $n, $m)) return ['type' => 'retention', 'seq' => (int)$m[1], 'ref' => bill_ref('retention', (int)$m[1]), 'title' => $t];
        if (preg_match('/^(?:material rb|mrb) (\d+)$/', $n, $m)) return ['type' => 'material', 'seq' => (int)$m[1], 'ref' => bill_ref('material', (int)$m[1]), 'title' => $t];
        if (preg_match('/^ofm(?: rb)? (\d+)$/', $n, $m)) return ['type' => 'ofm', 'seq' => (int)$m[1], 'ref' => bill_ref('ofm', (int)$m[1]), 'title' => $t];
        $cons = ['structural design bill' => 1, 'bbs bill' => 2, 'topographical survey' => 3, 'soil testing' => 4];
        if (isset($cons[$n])) return ['type' => 'consultancy', 'seq' => $cons[$n], 'ref' => bill_ref('consultancy', $cons[$n]), 'title' => $t];
        if (preg_match('/^solar bill (\d+)$/', $n, $m)) return ['type' => 'solar', 'seq' => (int)$m[1], 'ref' => bill_ref('solar', (int)$m[1]), 'title' => $t];
        if ($n === 'solar final bill') return ['type' => 'solar_final', 'seq' => 1, 'ref' => 'Solar Final', 'title' => $t];
        if (in_array($n, ['retention hold', 'retention'], true)) return ['type' => 'skip', 'seq' => 0, 'ref' => '', 'title' => $t];
        if ($n === 'mobilization advance') return ['type' => 'adv', 'adv' => 'mobilization', 'seq' => 0, 'ref' => '', 'title' => $t];
        if ($n === 'solar advance') return ['type' => 'adv', 'adv' => 'solar', 'seq' => 0, 'ref' => '', 'title' => $t];
        return null;
    }

    /** Convert one cell to the target type, logging issues. Returns [ok(bool), value]. */
    private function convert(array $cell, string $type, string $addr, string $label)
    {
        $v = $cell['v'];
        $f = $cell['f'];
        if (is_array($v)) { $this->issue('error', $addr, $label, $v, 'Excel error value in the cell. Fix the formula or type the value.'); return [false, null]; }
        if ($f !== null && $type !== 'recon' && $type !== 'money_manual') {
            if ($v === null || $v === '') {
                if (preg_match('/^[0-9+\-*\/(). ]+$/', (string)$f) && preg_match('/[0-9]/', (string)$f)) {
                    $v = self::evalArithmetic((string)$f);
                    $this->issue('warning', $addr, $label, '=' . $f, 'Formula typed into an input cell — its result ' . rs($v) . ' will be used.');
                } else {
                    // formula with no saved result (file not saved by Excel) — treat as blank input
                    return [true, null];
                }
            } else {
                $this->issue('warning', $addr, $label, '=' . $f, 'Formula typed into an input cell — its calculated value will be used.');
            }
        }
        if ($type === 'pct') {
            if ($v === null || $v === '') return [true, null];
            if (is_string($v)) { $s2 = trim(str_replace('%', '', $v)); if (!is_numeric($s2)) { $this->issue('error', $addr, $label, $v, 'Text found in a % column.'); return [false, null]; } $v = (float)$s2 / (strpos($v, '%') !== false ? 100 : 1); }
            if ($v < 0 || $v > 1) { $this->issue('error', $addr, $label, $v, 'Recovery % must be between 0% and 100%.'); return [false, null]; }
            return [true, round((float)$v, 4)];
        }
        switch ($type) {
            case 'recon':
                return [true, is_numeric($v) ? (float)$v : null];
            case 'money_manual':
                if ($f !== null) return [true, null];   // formula copy of another column — ERP calculates it
                // fall through
            case 'money':
            case 'int':
                if ($v === null || $v === '') return [true, null];
                if (is_string($v)) {
                    $s = str_replace([',', ' ', "\xC2\xA0", 'Rs.', 'Rs'], '', trim($v));
                    if ($s === '' || $s === '-') return [true, null];
                    if (!is_numeric($s)) { $this->issue('error', $addr, $label, $v, 'Text found in an amount column.'); return [false, null]; }
                    $v = (float)$s;
                }
                if ($v < 0) $this->issue('warning', $addr, $label, $v, 'Negative amount.');
                return [true, $type === 'int' ? (int)round($v) : round((float)$v, 2)];
            case 'date':
                if ($v === null || $v === '') return [true, null];
                $d = null;
                if (is_float($v) || is_int($v)) {
                    if ($v >= 20000 && $v <= 80000) $d = XlsxReader::serialToDate((float)$v);
                    else { $this->issue('error', $addr, $label, $v, 'This is a number, not a date. It looks like an amount typed in a date column.'); return [false, null]; }
                } else {
                    $s = self::clean($v);
                    if ($s === '' || $s === '-') return [true, null];
                    foreach (['d-M-y', 'd-M-Y', 'd/m/Y', 'd/m/y', 'Y-m-d', 'd.m.Y', 'j-M-y', 'j M Y', 'd M Y', 'M d, Y'] as $fmt) {
                        $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $s);
                        if ($dt && $dt->format($fmt) !== false) { $d = $dt->format('Y-m-d'); break; }
                    }
                    if ($d === null) { $this->issue('error', $addr, $label, $v, 'Not a valid date.'); return [false, null]; }
                }
                if ($d < '2015-01-01' || $d > date('Y-m-d', strtotime('+1 year'))) $this->issue('warning', $addr, $label, $d, 'Date is before 2015 or more than a year ahead — please check.');
                return [true, $d];
            case 'yn':
                if ($v === null || $v === '') return [true, 0];
                $s = strtolower(self::clean($v));
                if (in_array($s, ['yes', 'y', 'true', '1'], true)) return [true, 1];
                if (in_array($s, ['no', 'n', 'false', '0'], true)) return [true, 0];
                $this->issue('error', $addr, $label, $v, 'Expected Yes or No.'); return [false, null];
            case 'remark':
                if ($v === null || $v === '') return [true, null];
                foreach (self::REMARKS as $r) if (strtolower($r) === strtolower(self::clean($v))) return [true, $r];
                $this->issue('error', $addr, $label, $v, 'Remarks must be one of: ' . implode(' / ', self::REMARKS) . '.'); return [false, null];
            case 'text':
                if ($v === null) return [true, null];
                if (is_float($v)) $v = (floor($v) == $v) ? (string)(int)$v : (string)$v;
                $s = self::clean($v);
                if ($s !== (string)$v && $s !== '') $this->issue('info', $addr, $label, $v, 'Extra or non-breaking spaces removed.');
                return [true, $s === '' ? null : $s];
            default:
                if (strpos($type, 'lookup:') === 0) {
                    $list = substr($type, 7);
                    if ($v === null || $v === '') return [true, null];
                    if (is_float($v)) $v = (floor($v) == $v) ? (string)(int)$v : (string)$v;
                    $s = self::clean($v);
                    $id = $this->lookupMap[$list][strtolower($s)] ?? null;
                    if ($id === null) {
                        $this->issue('error', $addr, $label, $s, 'Value is not in the ' . str_replace('_', ' ', $list) . ' list.', ['code' => 'lookup', 'list' => $list]);
                        return [false, null];
                    }
                    if ($s !== (string)$v) $this->issue('info', $addr, $label, $v, 'Extra spaces removed.');
                    return [true, ['lookup' => $list, 'value' => $s]];
                }
                return [true, $v];
        }
    }

    public static function evalArithmetic(string $expr): float
    {
        $tokens = preg_split('/\s*([+\-*\/()])\s*/', trim($expr), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $pos = 0;
        $parse = function () use (&$parse, &$tokens, &$pos) {
            $term = function () use (&$parse, &$tokens, &$pos) {
                $factor = function () use (&$parse, &$tokens, &$pos) {
                    $t = $tokens[$pos++] ?? '0';
                    if ($t === '(') { $v = $parse(); $pos++; return $v; }
                    if ($t === '-') { $inner = $tokens[$pos++] ?? '0'; return -(float)$inner; }
                    return (float)$t;
                };
                $v = $factor();
                while (isset($tokens[$pos]) && ($tokens[$pos] === '*' || $tokens[$pos] === '/')) {
                    $op = $tokens[$pos++]; $r = $factor();
                    $v = $op === '*' ? $v * $r : ($r == 0 ? 0 : $v / $r);
                }
                return $v;
            };
            $v = $term();
            while (isset($tokens[$pos]) && ($tokens[$pos] === '+' || $tokens[$pos] === '-')) {
                $op = $tokens[$pos++]; $r = $term();
                $v = $op === '+' ? $v + $r : $v - $r;
            }
            return $v;
        };
        return round((float)$parse(), 2);
    }

    private function parseProjectRow(int $r, array $cells, array $map, array &$keys): void
    {
        $p = ['row' => $r, 'fields' => [], 'adv' => [], 'bills' => [], 'recon' => [], 'errors' => 0];
        $hasInput = false;
        $before = count($this->issues);
        $rowIssues = [];
        foreach ($map as $c => $m) {
            if (!isset($cells[$c])) continue;
            $addr = XlsxReader::colLetter($c) . $r;
            if ($m['kind'] === 'master') {
                if ($m['type'] !== 'recon' && $cells[$c]['f'] === null && self::meaningful($cells[$c]['v'])) $hasInput = true;
                [$ok, $val] = $this->convert($cells[$c], $m['type'], $addr, $m['label']);
                if (!$ok) { $p['errors']++; continue; }
                $t = $m['target'];
                if (strpos($t, 'recon:') === 0) { $p['recon'][substr($t, 6)] = $val; continue; }
                if (strpos($t, 'adv:') === 0) { [, $atype, $afield] = explode(':', $t); if ($val !== null) $p['adv'][$atype][$afield] = $val; continue; }
                if ($val !== null) $p['fields'][$t] = $val;
            } else {
                if ($m['type'] === 'legacy') {
                    if ($cells[$c]['v'] !== null && $cells[$c]['v'] !== '') $this->issue('warning', $addr, $m['label'], $cells[$c]['v'], 'Old "Total Paid Amount to Contractor" column — not used any more; the value is ignored.');
                    continue;
                }
                if ($cells[$c]['f'] === null && self::meaningful($cells[$c]['v'])) $hasInput = true;
                [$ok, $val] = $this->convert($cells[$c], $m['type'], $addr, $m['label']);
                if (!$ok) { $p['errors']++; continue; }
                if ($val === null) continue;
                $k = $m['btype'] . '#' . $m['seq'];
                $p['bills'][$k]['type'] = $m['btype'];
                $p['bills'][$k]['seq'] = $m['seq'];
                $p['bills'][$k]['ref'] = $m['ref'];
                $p['bills'][$k]['fields'][$m['field']] = $val;
            }
        }
        $name = $p['fields']['name'] ?? null;
        if ($name === null) {
            // formula-only rows (the Excel pre-fills 600+ rows) are skipped silently;
            // a row with real data but no project name is an error.
            if ($hasInput) $this->issue('error', 'C' . $r, 'Project Name', '', 'Row has data but no Project Name.');
            else array_splice($this->issues, $before);   // drop noise from empty template rows
            return;
        }
        // row-level checks
        $fy = $p['fields']['build_year_id']['value'] ?? null;
        if ($fy === null) { $this->issue('error', 'row ' . $r, 'Build Year', '', 'Build Year is blank.'); $p['errors']++; }
        $unit = $p['fields']['unit_id'] ?? null;
        $key = $unit !== null ? 'U:' . strtolower($unit) . '|' . $fy : 'N:' . strtolower($name) . '|' . $fy;
        if (isset($keys[$key])) {
            $this->issue('error', 'row ' . $r, 'Unit ID + Build Year', $unit ?? $name, 'Same project appears twice in the file (also row ' . $keys[$key] . ').');
            $p['errors']++;
        }
        $keys[$key] = $r;
        if ($unit === null) $this->issue('warning', 'B' . $r, 'Unit ID', '', 'Unit ID is blank — this project will be matched by name + build year.');
        foreach ($p['bills'] as $k => $b) {
            $f = $b['fields'];
            if (!empty($f['payment_date']) && !empty($f['invoice_date']) && $f['payment_date'] < $f['invoice_date'])
                $this->issue('warning', 'row ' . $r, $b['ref'], $f['payment_date'], 'Payment date is earlier than the invoice date.');
            if (!empty($f['payment_date']) && empty($f['workdone_amount']))
                $this->issue('warning', 'row ' . $r, $b['ref'], '', 'Bill has a payment date but no workdone amount.');
        }
        $p['key'] = $key;
        $this->projects[] = $p;
    }

    private function parseBackend(XlsxReader $x): void
    {
        $cols = []; $capexMode = false; $capexFy = null; $capexCols = null; $accrualDone = false;
        $x->eachRow('Backend', function ($r, $cells) use (&$cols, &$capexMode, &$capexFy, &$capexCols, &$accrualDone) {
            $vals = [];
            foreach ($cells as $c => $cell) $vals[$c] = is_array($cell['v']) ? '' : $cell['v'];
            $norms = array_map([self::class, 'norm'], $vals);
            if (!$cols && in_array('unit id', $norms, true)) {
                foreach ($norms as $c => $n) {
                    if ($n === 'unit id') $cols['unit'] = $c;
                    elseif ($n === 'build year') $cols['fy'] = $c;
                    elseif ($n === 'project name') $cols['name'] = $c;
                    elseif (in_array($n, ['total accrual amount', 'closing total accrual c', 'total accrual amount c'], true)) $cols['closing'] = $c;
                    elseif (in_array($n, ['le b', 'le', 'accrual le fy25 26'], true)) $cols['le'] = $c;
                }
                return true;
            }
            foreach ($norms as $n) if (preg_match('/approved capex budget fy (\d{4}) (\d{2})/', $n, $m)) { $capexMode = true; $capexFy = $m[1] . '-' . $m[2]; return true; }
            if ($capexMode) {
                if ($capexCols === null) {
                    if (in_array('item code', $norms, true)) {
                        $capexCols = [];
                        foreach ($norms as $c => $n) { if ($n === 'item code') $capexCols['code'] = $c; elseif ($n === 'amount') $capexCols['amount'] = $c; elseif ($n === 'item') $capexCols['name'] = $c; }
                        if (!isset($capexCols['name'])) $capexCols['name'] = ($capexCols['code'] ?? 1) + 1;
                    }
                    return true;
                }
                $code = self::clean($vals[$capexCols['code'] ?? 1] ?? '');
                $name = self::clean($vals[$capexCols['name']] ?? '');
                $amt = $vals[$capexCols['amount'] ?? 3] ?? null;
                if ($code === '' && $name === '') { $capexMode = false; return true; }
                if (stripos($name, 'total') !== false || stripos($code, 'total') !== false) { $capexMode = false; return true; }
                if (is_numeric($amt)) $this->capex[] = ['fy' => $capexFy, 'code' => $code, 'name' => $name !== '' ? $name : $code, 'amount' => round((float)$amt, 2)];
                return true;
            }
            if ($cols && isset($cols['unit'], $cols['closing']) && !$accrualDone) {
                $u = $vals[$cols['unit']] ?? null;
                $nm = isset($cols['name']) ? trim((string)($vals[$cols['name']] ?? '')) : '';
                if (($u === null || $u === '') && $nm === '') { if ($this->accrual) $accrualDone = true; return true; }
                if ($u === null || $u === '') return true;
                if (is_float($u)) $u = (string)(int)$u;
                $u = self::clean($u);
                if (!preg_match('~^[0-9A-Za-z][0-9A-Za-z\-/ ,]*$~', $u)) return true;
                $this->accrual[] = ['unit_id' => $u, 'build_year' => isset($cols['fy']) ? self::clean($vals[$cols['fy']] ?? '') ?: null : null,
                    'project_name' => isset($cols['name']) ? self::clean($vals[$cols['name']] ?? '') : null,
                    'closing' => is_numeric($vals[$cols['closing']] ?? null) ? round((float)$vals[$cols['closing']], 2) : null,
                    'le' => isset($cols['le']) && is_numeric($vals[$cols['le']] ?? null) ? round((float)$vals[$cols['le']], 2) : null];
            }
            return true;
        });
    }

    private function finalChecks(): void
    {
        // duplicate invoice refs across the whole file
        $refs = [];
        foreach ($this->projects as $p) foreach ($p['bills'] as $b)
            if (!empty($b['fields']['invoice_ref'])) $refs[strtolower($b['fields']['invoice_ref'])][] = 'row ' . $p['row'] . ' ' . $b['ref'];
        foreach ($refs as $ref => $where) if (count($where) > 1)
            $this->issue('warning', implode(', ', $where), 'Invoice Ref', $ref, 'Same invoice reference used on ' . count($where) . ' bills.');
        // project type blank (one summary warning, not 225)
        $noType = count(array_filter($this->projects, fn($p) => empty($p['fields']['project_type_id'])));
        if ($noType) $this->issue('warning', '—', 'Project Type', '', "$noType projects have no Project Type. They import fine; assign types later from the Projects page.");
        // retention bills beyond RM 02 / accrual rows without FY
        foreach ($this->accrual as $a) if (!$a['build_year']) { $this->issue('warning', 'Backend', 'Accrual', $a['unit_id'], 'Accrual line has no Build Year.'); }
    }

    public function summary(): array
    {
        $lv = ['error' => 0, 'warning' => 0, 'info' => 0];
        foreach ($this->issues as $i) $lv[$i['level']]++;
        $bills = 0; $byType = []; $adv = 0;
        foreach ($this->projects as $p) {
            foreach ($p['bills'] as $b) { $bills++; $byType[$b['type']] = ($byType[$b['type']] ?? 0) + 1; }
            $adv += count($p['adv']);
        }
        $colStat = array_count_values(array_column($this->columns, 'status'));
        return [
            'sheet' => $this->dataSheet, 'header_row' => $this->headerRow,
            'projects' => count($this->projects), 'bills' => $bills, 'bills_by_type' => $byType, 'advances' => $adv,
            'accrual_lines' => count($this->accrual), 'capex_items' => count($this->capex),
            'new_list_values' => $this->newListValues,
            'columns' => $colStat, 'issues' => $lv,
        ] + $this->summaryV2();
    }

    /** Distinct unknown dropdown values, for the "map on screen" form. */
    public function unknownLookups(): array
    {
        $out = [];
        foreach ($this->issues as $i) if (($i['code'] ?? '') === 'lookup') $out[$i['list'] . '|' . strtolower($i['value'])] = ['list' => $i['list'], 'value' => $i['value']];
        return array_values($out);
    }

    /* ======================================================================= */
    /* COMMIT                                                                  */
    /* ======================================================================= */
    const PROJECT_FIELDS = ['unit_id', 'name', 'contractor_name', 'supplier_name', 'build_year_id', 'region_id', 'programme_id', 'unit_config_id',
        'donor_status_id', 'project_type_id', 'no_of_units', 'no_of_requisitions', 'donor_building_cost', 'donor_tax', 'requisition_raised',
        'requisition_area', 'budget_consultancy', 'budget_building', 'budget_tax', 'budget_submitted', 'submitted_budget', 'award_consultancy',
        'award_building', 'award_tax', 'ofm_expected_cost', 'award_area', 'award_date', 'is_awarded', 'ofm_expected_saving', 'engineering_estimate',
        'actual_area', 'is_closed', 'paid_till_jun_2026', 'paid_jul_aug_2026', 'solar_requisition', 'solar_awarded', 'solar_build_year_id', 'opening_retention_held', 'opening_consultancy_paid', 'additional_donor_received', 'solar_closed_cost'];
    const FLAG_FIELDS = ['requisition_raised', 'budget_submitted', 'is_awarded', 'is_closed'];

    public function commit(int $batchId, string $mode): array
    {
        $summary = $this->parse();
        if ($summary['issues']['error'] > 0) throw new RuntimeException('The file still has ' . $summary['issues']['error'] . ' error(s). Fix them and upload again.');
        $existing = (int)val('SELECT COUNT(*) FROM projects');
        if ($mode === 'first_load' && $existing > 0) throw new RuntimeException("The database already has $existing projects. Choose an Update mode instead of First load.");

        $pdo = db();
        $pdo->beginTransaction();
        $counts = ['projects_created' => 0, 'projects_updated' => 0, 'bills_created' => 0, 'bills_updated' => 0,
            'advances_created' => 0, 'advances_updated' => 0, 'list_values_added' => 0, 'accrual_lines' => 0, 'capex_items' => 0, 'fields_changed' => 0];
        try {
            // 1) new dropdown values from the Lists sheet
            foreach ($this->newListValues as $list => $vals) {
                $sort = (int)val('SELECT IFNULL(MAX(sort_order),0) FROM lookups WHERE list_name = ?', [$list]);
                foreach (array_unique($vals) as $v) {
                    q('INSERT INTO lookups (list_name, value, sort_order) VALUES (?,?,?)', [$list, $v, ++$sort]);
                    $id = (int)$pdo->lastInsertId();
                    audit('lookup', $id, 'create', null, null, $list . ': ' . $v, $batchId);
                    $counts['list_values_added']++;
                }
            }
            $this->loadLookupMap();
            $resolve = function ($val) {
                if (is_array($val) && isset($val['lookup'])) {
                    $id = $this->lookupMap[$val['lookup']][strtolower($val['value'])] ?? null;
                    if (!is_int($id)) throw new RuntimeException('Could not resolve list value "' . $val['value'] . '".');
                    return $id;
                }
                return $val;
            };

            // 2) projects, advances, bills
            $projectIdByRow = [];
            foreach ($this->projects as $p) {
                $f = array_map($resolve, $p['fields']);
                $pid = $this->matchProject($f);
                if ($pid === null) {
                    $cols = array_values(array_intersect(self::PROJECT_FIELDS, array_keys($f)));
                    $sql = 'INSERT INTO projects (' . implode(',', $cols) . ', import_batch_id, created_by) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ',?,?)';
                    q($sql, array_merge(array_map(fn($c) => $f[$c], $cols), [$batchId, uid()]));
                    $pid = (int)$pdo->lastInsertId();
                    q('UPDATE projects SET serial_no = ? WHERE id = ?', [$pid, $pid]);
                    audit('project', $pid, 'create', null, null, $f['name'], $batchId);
                    $counts['projects_created']++;
                } else {
                    $n = $this->updateRow('projects', 'project', $pid, $f, self::PROJECT_FIELDS, $mode, $batchId);
                    if ($n) { $counts['projects_updated']++; $counts['fields_changed'] += $n; }
                }
                $projectIdByRow[$p['row']] = $pid;

                foreach ($p['adv'] as $atype => $af) {
                    $aid = val('SELECT id FROM advances WHERE project_id = ? AND advance_type = ?', [$pid, $atype]);
                    if (isset($af['recovered_amount']) && !isset($af['opening_recovered'])) { $af['opening_recovered'] = $af['recovered_amount']; }
                    unset($af['recovered_amount']);
                    if (!$aid) {
                        q('INSERT INTO advances (project_id, advance_type, invoice_date, submission_date, issue_date, amount, opening_recovered, recovered_amount, import_batch_id, updated_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                            [$pid, $atype, $af['invoice_date'] ?? null, $af['submission_date'] ?? null, $af['issue_date'] ?? null, $af['amount'] ?? null, $af['opening_recovered'] ?? null, (float)($af['opening_recovered'] ?? 0), $batchId, uid()]);
                        $aid = (int)$pdo->lastInsertId();
                        audit('advance', $aid, 'create', null, null, $atype, $batchId);
                        $counts['advances_created']++;
                    } else {
                        $n = $this->updateRow('advances', 'advance', (int)$aid, $af, ['invoice_date', 'submission_date', 'issue_date', 'amount', 'opening_recovered'], $mode, $batchId);
                        if ($n) { $counts['advances_updated']++; $counts['fields_changed'] += $n; }
                    }
                }

                foreach ($p['bills'] as $b) {
                    $bf = $b['fields'];
                    $bid = val('SELECT id FROM bills WHERE project_id = ? AND bill_type = ? AND seq_no = ?', [$pid, $b['type'], $b['seq']]);
                    $allowed = array_merge(bill_types()[$b['type']]['fields'], ['apm_verified_amount', 'ho_verified_amount']);
                    $bf = array_intersect_key($bf, array_flip($allowed));
                    if (!$bid) {
                        $cols = array_keys($bf);
                        $sql = 'INSERT INTO bills (project_id, bill_type, seq_no, bill_ref' . ($cols ? ',' . implode(',', $cols) : '') . ', import_batch_id, created_by) VALUES (?,?,?,?'
                            . str_repeat(',?', count($cols)) . ',?,?)';
                        q($sql, array_merge([$pid, $b['type'], $b['seq'], $b['ref']], array_values($bf), [$batchId, uid()]));
                        $bid = (int)$pdo->lastInsertId();
                        audit('bill', $bid, 'create', null, null, $b['ref'], $batchId);
                        $counts['bills_created']++;
                    } else {
                        $n = $this->updateRow('bills', 'bill', (int)$bid, $bf, $allowed, $mode, $batchId);
                        if ($n) { $counts['bills_updated']++; $counts['fields_changed'] += $n; }
                    }
                }
            }

            // 3) accrual lines + CAPEX items from the Backend sheet
            foreach ($this->accrual as $a) $counts['accrual_lines'] += $this->upsertAccrual($a, $batchId, $mode) ? 1 : 0;
            foreach ($this->capex as $c) {
                $cid = val('SELECT id FROM capex_budget_items WHERE financial_year = ? AND (item_code = ? OR item_name = ?)', [$c['fy'], $c['code'], $c['name']]);
                if (!$cid) {
                    q('INSERT INTO capex_budget_items (financial_year, item_code, item_name, amount) VALUES (?,?,?,?)', [$c['fy'], $c['code'], $c['name'], $c['amount']]);
                    audit('capex', (int)$pdo->lastInsertId(), 'create', null, null, $c['name'], $batchId);
                    $counts['capex_items']++;
                } else {
                    $old = row('SELECT * FROM capex_budget_items WHERE id = ?', [$cid]);
                    if ((float)$old['amount'] != $c['amount'] && $mode !== 'fill_blanks') {
                        q('UPDATE capex_budget_items SET amount = ? WHERE id = ?', [$c['amount'], $cid]);
                        audit('capex', (int)$cid, 'update', 'amount', $old['amount'], $c['amount'], $batchId);
                        $counts['capex_items']++;
                    }
                }
            }

            q('UPDATE bills SET tax_amount = ROUND(IFNULL(workdone_amount,0) * tax_pct, 2) WHERE tax_pct IS NOT NULL');
            $counts += $this->commitV2($batchId, $mode);
            q('UPDATE maint_bills SET tax_amount = ROUND(IFNULL(workdone_amount,0) * tax_pct, 2) WHERE tax_pct IS NOT NULL');
            erp_fill_missing();
            recalc_all_advances();
            recalc_opex_all();
            $recon = $this->reconcile($projectIdByRow);
            $counts['reconcile'] = $recon;
            audit('user', (int)(uid() ?? 0), 'import', 'batch', null, (string)$batchId, $batchId);
            q("UPDATE import_batches SET status='imported', mode=?, imported_at=NOW(), summary_json=? WHERE id=?",
                [$mode, json_encode(['parse' => $summary, 'result' => $counts]), $batchId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $counts;
    }

    private function matchProject(array $f): ?int
    {
        if (!empty($f['unit_id'])) {
            $id = val('SELECT id FROM projects WHERE unit_id = ? AND build_year_id <=> ?', [$f['unit_id'], $f['build_year_id'] ?? null]);
        } else {
            $id = val('SELECT id FROM projects WHERE (unit_id IS NULL OR unit_id = \'\') AND LOWER(TRIM(name)) = LOWER(?) AND build_year_id <=> ?', [$f['name'], $f['build_year_id'] ?? null]);
        }
        return $id ? (int)$id : null;
    }

    /** Update an existing row per mode; audits each changed field. Returns number of fields changed. */
    protected function updateRow(string $table, string $entity, int $id, array $new, array $allowed, string $mode, int $batchId): int
    {
        $cur = row("SELECT * FROM $table WHERE id = ?", [$id]);
        $set = []; $params = []; $n = 0;
        foreach ($allowed as $col) {
            $has = array_key_exists($col, $new);
            if ($mode === 'fill_blanks') {
                if (!$has) continue;
                $blank = $cur[$col] === null || $cur[$col] === '' || (in_array($col, self::FLAG_FIELDS, true) && (int)$cur[$col] === 0);
                if (!$blank) continue;
            } else { // overwrite (and first_load re-run safety)
                if (!$has && in_array($col, self::FLAG_FIELDS, true)) $new[$col] = 0;
                if (!$has && !in_array($col, self::FLAG_FIELDS, true)) $new[$col] = null;
            }
            $nv = $new[$col];
            $cv = $cur[$col];
            $same = ($cv === null && $nv === null) || ($cv !== null && $nv !== null && (is_numeric($cv) && is_numeric($nv) ? abs((float)$cv - (float)$nv) < 0.005 : (string)$cv === (string)$nv));
            if ($same) continue;
            $set[] = "$col = ?"; $params[] = $nv; $n++;
            audit($entity, $id, 'update', $col, $cv, $nv, $batchId);
        }
        if ($set) {
            $extra = $table === 'accrual_lines' ? '' : ', import_batch_id = ' . (int)$batchId;
            q("UPDATE $table SET " . implode(', ', $set) . "$extra WHERE id = ?", array_merge($params, [$id]));
        }
        return $n;
    }

    protected function upsertAccrual(array $a, int $batchId, string $mode): bool
    {
        $pid = val('SELECT p.id FROM projects p LEFT JOIN lookups fy ON fy.id = p.build_year_id WHERE p.unit_id = ? ORDER BY (fy.value <=> ?) DESC LIMIT 1', [$a['unit_id'], $a['build_year']]);
        $id = val('SELECT id FROM accrual_lines WHERE unit_id = ? AND build_year <=> ?', [$a['unit_id'], $a['build_year']]);
        if (!$id) {
            q('INSERT INTO accrual_lines (project_id, unit_id, build_year, project_name, latest_estimate, closing_amount, imported_from, import_batch_id) VALUES (?,?,?,?,?,?,?,?)',
                [$pid ?: null, $a['unit_id'], $a['build_year'], $a['project_name'], $a['le'], $a['closing'], basename($this->file), $batchId]);
            audit('accrual', (int)db()->lastInsertId(), 'create', null, null, $a['unit_id'], $batchId);
            return true;
        }
        $fields = ['closing_amount' => $a['closing']];
        if ($a['le'] !== null) $fields['latest_estimate'] = $a['le'];
        if ($pid) $fields['project_id'] = (int)$pid;
        return $this->updateRow('accrual_lines', 'accrual', (int)$id, $fields, array_keys($fields), $mode === 'first_load' ? 'overwrite' : $mode, $batchId) > 0;
    }

    /** Compare ERP-calculated totals with the totals the Excel had calculated. */
    private function reconcile(array $projectIdByRow): array
    {
        $diffs = []; $checked = 0;
        foreach ($this->projects as $p) {
            if (!$p['recon'] || empty($projectIdByRow[$p['row']])) continue;
            $v = row('SELECT name, donor_total, budget_total, award_total, actual_total FROM v_project_financials WHERE project_id = ?', [$projectIdByRow[$p['row']]]);
            $pairs = ['donor' => 'donor_total', 'budget' => 'budget_total', 'award' => 'award_total', 'actual' => 'actual_total'];
            foreach ($pairs as $rk => $col) {
                if (!array_key_exists($rk, $p['recon']) || $p['recon'][$rk] === null) continue;
                $checked++;
                $d = (float)$v[$col] - (float)$p['recon'][$rk];
                if (abs($d) > 1) $diffs[] = ['row' => $p['row'], 'project' => $v['name'], 'total' => $rk, 'excel' => $p['recon'][$rk], 'erp' => (float)$v[$col], 'diff' => $d];
            }
        }
        return ['checked' => $checked, 'differences' => $diffs];
    }

    /* ======================================================================= */
    /* UNDO                                                                    */
    /* ======================================================================= */
    public static function undo(int $batchId): int
    {
        $b = row('SELECT * FROM import_batches WHERE id = ?', [$batchId]);
        if (!$b || $b['status'] !== 'imported') throw new RuntimeException('Only a completed import can be undone.');
        $newer = val("SELECT COUNT(*) FROM import_batches WHERE id > ? AND status = 'imported'", [$batchId]);
        if ($newer) throw new RuntimeException('Undo the newer imports first (latest one first).');
        $tables = ['project' => 'projects', 'bill' => 'bills', 'advance' => 'advances', 'accrual' => 'accrual_lines', 'capex' => 'capex_budget_items', 'lookup' => 'lookups',
            'maint_project' => 'maint_projects', 'maint_bill' => 'maint_bills', 'maint_campus' => 'maint_campuses', 'opex_staff' => 'opex_staff',
            'opex_claim' => 'opex_claims', 'opex_advance' => 'opex_advances', 'budget_head' => 'budget_heads',
            'solar_project' => 'solar_projects', 'solar_bill' => 'solar_project_bills'];
        $pdo = db();
        $pdo->beginTransaction();
        $n = 0;
        try {
            foreach (rows("SELECT * FROM audit_log WHERE import_batch_id = ? AND action IN ('create','update') ORDER BY id DESC", [$batchId]) as $a) {
                if (!isset($tables[$a['entity']])) continue;
                $t = $tables[$a['entity']];
                if ($a['action'] === 'create') {
                    q("DELETE FROM $t WHERE id = ?", [$a['entity_id']]);
                } else {
                    if (!preg_match('/^[a-z_0-9]+$/', (string)$a['field_name'])) continue;
                    q("UPDATE $t SET {$a['field_name']} = ? WHERE id = ?", [$a['old_value'], $a['entity_id']]);
                }
                $n++;
            }
            recalc_all_advances(); recalc_opex_all(); recalc_maint_all(); recalc_solar_all();
            q("UPDATE import_batches SET status='undone', undone_at=NOW() WHERE id=?", [$batchId]);
            audit('user', (int)(uid() ?? 0), 'undo', 'batch', null, (string)$batchId, $batchId);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw new RuntimeException('Undo failed and nothing was changed: ' . $e->getMessage());
        }
        return $n;
    }
}

/* =========================================================================== */
/* Accrual_Capex file                                                          */
/* =========================================================================== */
class AccrualImporter extends WorkbookImporter
{
    public function parse(): array
    {
        $this->reset();
        $x = new XlsxReader($this->file);
        $sheetFound = null; $cols = []; $hr = 0;
        foreach ($x->sheetNames() as $sn) {
            $x->eachRow($sn, function ($r, $cells) use (&$cols, &$hr) {
                foreach ($cells as $c => $cell) {
                    $n = self::norm(is_array($cell['v']) ? '' : $cell['v']);
                    if ($n === 'unit id') $cols['unit'] = $c;
                    elseif ($n === 'build year') $cols['fy'] = $c;
                    elseif ($n === 'project name') $cols['name'] = $c;
                    elseif ($n === 'le') $cols['le'] = $c;
                    elseif ($n === 'total accrual amount') $cols['closing'] = $c;
                }
                if (isset($cols['unit'], $cols['closing'])) { $hr = $r; return false; }
                $cols = [];
                return $r < 15;
            });
            if ($hr) { $sheetFound = $sn; break; }
        }
        if (!$sheetFound) throw new RuntimeException('No sheet with "Unit ID" and "Total Accrual Amount" headers was found in the first 15 rows.');
        $this->dataSheet = $sheetFound; $this->headerRow = $hr;
        foreach ($cols as $k => $c) $this->columns[] = ['col' => XlsxReader::colLetter($c), 'header' => $k, 'status' => 'matched', 'to' => 'accrual ' . $k];
        $seen = [];
        $x->eachRow($sheetFound, function ($r, $cells) use ($cols, &$seen) {
            $u = $cells[$cols['unit']]['v'] ?? null;
            $name = isset($cols['name']) ? (string)($cells[$cols['name']]['v'] ?? '') : '';
            if ($u === null || $u === '' || is_array($u)) return true;
            if (is_float($u)) $u = (string)(int)$u;
            $u = self::clean($u);
            if (!preg_match('~^[0-9A-Za-z][0-9A-Za-z\-/ ,]*$~', $u) || stripos($name, 'total') !== false) return true;
            $clo = $cells[$cols['closing']]['v'] ?? null;
            $le = isset($cols['le']) ? ($cells[$cols['le']]['v'] ?? null) : null;
            if ($clo !== null && !is_numeric($clo)) { $this->issue('error', XlsxReader::colLetter($cols['closing']) . $r, 'Total Accrual Amount', $clo, 'Text found in an amount column.'); return true; }
            $fy = isset($cols['fy']) ? self::clean($cells[$cols['fy']]['v'] ?? '') : null;
            $k = $u . '|' . $fy;
            if (isset($seen[$k])) { $this->issue('error', 'row ' . $r, 'Unit ID', $u, 'Unit ID appears twice (also row ' . $seen[$k] . ').'); return true; }
            $seen[$k] = $r;
            $pid = val('SELECT id FROM projects WHERE unit_id = ? LIMIT 1', [$u]);
            if (!$pid) $this->issue('warning', 'row ' . $r, 'Unit ID', $u, 'No project with this Unit ID yet — the line is kept and will link when the project exists.');
            $this->accrual[] = ['unit_id' => $u, 'build_year' => $fy ?: null, 'project_name' => self::clean($name),
                'closing' => is_numeric($clo) ? round((float)$clo, 2) : null, 'le' => is_numeric($le) ? round((float)$le, 2) : null];
            return true;
        }, null, $hr + 1);
        return $this->summary();
    }

    public function commit(int $batchId, string $mode): array
    {
        $summary = $this->parse();
        if ($summary['issues']['error'] > 0) throw new RuntimeException('The file still has errors. Fix them and upload again.');
        $pdo = db();
        $pdo->beginTransaction();
        $n = 0;
        try {
            foreach ($this->accrual as $a) $n += $this->upsertAccrual($a, $batchId, $mode === 'first_load' ? 'overwrite' : $mode) ? 1 : 0;
            $total = array_sum(array_column($this->accrual, 'closing'));
            $counts = ['accrual_lines' => $n, 'total_accrual' => $total];
            q("UPDATE import_batches SET status='imported', mode=?, imported_at=NOW(), summary_json=? WHERE id=?",
                [$mode, json_encode(['parse' => $summary, 'result' => $counts]), $batchId]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        return $counts;
    }
}
