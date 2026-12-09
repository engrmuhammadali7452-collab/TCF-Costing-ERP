<?php
/**
 * TCF Cost & Accounts Control — bootstrap
 * Loaded by index.php on every request.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('STORAGE_DIR', APP_ROOT . '/storage');
define('APP_VERSION', '2.74.0');
const MAINT_STATUSES = ['Not Awarded', 'Awarded', 'In Progress', 'Closed', 'On Hold', 'Cancelled'];   // R&M project status (automatic, or set by hand by Section D)
/** New Projects not closed: date up to which payments before the ERP are typed (setting np_opening_date), and its label. */
function np_open_date(): string { return (string)(setting('np_opening_date', '2026-09-30') ?: '2026-09-30'); }
function np_open_label(): string { return 'Paid till ' . date('j M Y', strtotime(np_open_date())); }
/** New Projects: amount paid before the ERP. Closed projects keep Paid Till June + Jul-Aug 2026; projects not closed use "Paid till 30 Sep 2026"
 *  in four parts (Services, Material Supply, OFM, Consultancy). Opening consultancy paid counts for both. Use with the projects table aliased p. */
const NP_OPENING_SQL = '(IFNULL(p.opening_consultancy_paid,0) + CASE WHEN p.is_closed = 1 THEN IFNULL(p.paid_till_jun_2026,0) + IFNULL(p.paid_jul_aug_2026,0) ELSE IFNULL(p.paid_aug_services,0) + ROUND(IFNULL(p.paid_aug_services,0) * IFNULL(p.open_tax_pct,0), 2) - ROUND(IFNULL(p.paid_aug_services,0) * (SELECT CAST(setting_value AS DECIMAL(6,2)) FROM settings WHERE setting_key = \'retention_percent\') / 100, 2) + IFNULL(p.open_mat_material,0) + IFNULL(p.open_mat_transport,0) + IFNULL(p.open_mat_material,0) * IFNULL(p.open_mat_gst_pct,0) + IFNULL(p.paid_aug_ofm,0) * (1 + IFNULL(p.open_tax_pct_ofm,0)) + IFNULL(p.paid_aug_consultancy,0) * (1 + IFNULL(p.open_tax_pct_consultancy,0)) END)';   // services: workdone + tax - retention; others: workdone + tax

if (!is_file(APP_DIR . '/config.php')) {
    if (PHP_SAPI === 'cli') { fwrite(STDERR, "Not installed yet: open /install in a browser.\n"); exit(1); }
    header('Location: install/');
    exit;
}
$CONFIG = require APP_DIR . '/config.php';

date_default_timezone_set($CONFIG['timezone'] ?? 'UTC');
error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');
// private working folders (never rely on /tmp — many shared hosts block it with open_basedir)
foreach (['imports', 'logs', 'tmp', 'backups', 'sessions'] as $d) if (!is_dir(STORAGE_DIR . "/$d")) @mkdir(STORAGE_DIR . "/$d", 0750, true);
ini_set('error_log', STORAGE_DIR . '/logs/php-errors.log');

// small fallbacks for hosts without the mbstring extension
if (!function_exists('mb_strimwidth')) { function mb_strimwidth($s, $st, $w, $m = '') { $s = (string)$s; return strlen($s) > $w ? substr($s, $st, $w - strlen($m)) . $m : $s; } }
if (!function_exists('mb_substr')) { function mb_substr($s, $st, $l = null) { return $l === null ? substr((string)$s, $st) : substr((string)$s, $st, $l); } }

require APP_DIR . '/lib/Calc.php';
require APP_DIR . '/lib/Migrator.php';
require APP_DIR . '/lib/Backup.php';
require APP_DIR . '/lib/Xlsx.php';
require APP_DIR . '/lib/Recalc.php';
require APP_DIR . '/lib/Mail.php';
require APP_DIR . '/lib/BillSla.php';
require APP_DIR . '/lib/Ofm.php';
require APP_DIR . '/lib/Advance.php';
require APP_DIR . '/lib/Ui2.php';
require APP_DIR . '/lib/ReportData.php';
require APP_DIR . '/lib/Docs.php';
require APP_DIR . '/lib/BillExtras.php';
require APP_DIR . '/lib/SalesTax.php';
require APP_DIR . '/lib/ImportV2.php';
require APP_DIR . '/lib/LastPay.php';
require APP_DIR . '/lib/Importer.php';
require APP_DIR . '/lib/Loa.php';        // v2.68.0: also used by the New Construction / Solar LOA
require APP_DIR . '/lib/ErpDocs.php';    // v2.68.0: POs, PO Register, NC / Solar LOA, templates, Data Check
if (is_file(APP_DIR . '/views/layout.php')) require APP_DIR . '/views/layout.php';

/* ------------------------------------------------------------------ */
/* Session                                                             */
/* ------------------------------------------------------------------ */
if (PHP_SAPI !== 'cli') {
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
// cookie limited to this installation's folder, with a name unique to this installation
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
if (!is_writable((string)session_save_path()) && is_writable(STORAGE_DIR . '/sessions')) session_save_path(STORAGE_DIR . '/sessions');
session_name('TCFERP_' . substr(md5(APP_ROOT . ($CONFIG['app_key'] ?? '')), 0, 8));
session_set_cookie_params([
    'lifetime' => 0, 'path' => $basePath, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax',
]);
session_start();
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (!empty($_SESSION['uid']) && (time() - ($_SESSION['last_seen'] ?? time())) > (int)($CONFIG['session_minutes'] ?? 120) * 60) {
    session_unset();
    session_destroy();
    session_start();
    flash('Your session expired. Please sign in again.', 'warn');
}
$_SESSION['last_seen'] = time();
}

/** Redirect to https:// when enabled in Settings (after SSL is installed). */
function enforce_https(): void
{
    global $https;
    if (PHP_SAPI === 'cli' || !empty($https) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        if (PHP_SAPI !== 'cli' && setting('force_https', '0') === '1') header('Strict-Transport-Security: max-age=31536000');
        return;
    }
    if (setting('force_https', '0') === '1') {
        header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
}

/* ------------------------------------------------------------------ */
/* Database                                                            */
/* ------------------------------------------------------------------ */
function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $CONFIG['db_host'], (int)($CONFIG['db_port'] ?? 3306), $CONFIG['db_name']);
        $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function val(string $sql, array $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }

/* ------------------------------------------------------------------ */
/* Small helpers                                                       */
/* ------------------------------------------------------------------ */
function h($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

function url(string $page, array $params = []): string
{
    $params = array_merge(['p' => $page], $params);
    return 'index.php?' . http_build_query($params);
}
function redirect(string $page, array $params = []): void { header('Location: ' . url($page, $params)); exit; }

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function post(string $k, $default = null) { return $_POST[$k] ?? $default; }
function get(string $k, $default = null) { return $_GET[$k] ?? $default; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (rows('SELECT setting_key, setting_value FROM settings') as $r) $cache[$r['setting_key']] = $r['setting_value'];
    }
    return $cache[$key] ?? $default;
}

/** Active values of a lookup list: [id => value] */
function lookups(string $list, bool $activeOnly = true): array
{
    static $cache = [];
    $k = $list . ($activeOnly ? '1' : '0');
    if (!isset($cache[$k])) {
        $sql = 'SELECT id, value FROM lookups WHERE list_name = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, value';
        $cache[$k] = [];
        foreach (rows($sql, [$list]) as $r) $cache[$k][(int)$r['id']] = $r['value'];
    }
    return $cache[$k];
}

/* ------------------------------------------------------------------ */
/* CSRF                                                                */
/* ------------------------------------------------------------------ */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check(): void
{
    if (!is_post()) return;
    $t = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Your form expired. Go back, reload the page and try again.');
    }
}

/* ------------------------------------------------------------------ */
/* Auth & roles                                                        */
/* ------------------------------------------------------------------ */
const ROLE_LABELS = ['admin' => 'Admin', 'section_a' => 'Section A (green) — Inam', 'section_b' => 'Section B (blue) — Irfan', 'section_c' => 'Section C (orange) — Abbas',
    'section_d' => 'Section D (purple) — Naveed', 'section_e' => 'Section E (teal) — Ammad', 'section_f' => 'Section F (pink, Solar) — Amanullah', 'viewer' => 'Viewer (read-only)', 'management' => 'Management (4 dashboards only)'];

function user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null : row('SELECT * FROM users WHERE id = ? AND is_active = 1', [$_SESSION['uid']]);
    }
    return $u;
}
function uid(): ?int { $u = user(); return $u ? (int)$u['id'] : null; }
function role(): string { return user()['role'] ?? 'guest'; }
function is_admin(): bool { return role() === 'admin'; }

function require_login(): void
{
    if (!user()) redirect('login');
}
function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(role(), $roles, true)) {
        http_response_code(403);
        render_page('No access', '<div class="empty">You don\'t have access to this page. Ask an Admin if you need it.</div>');
        exit;
    }
}

/**
 * Old data: for a bill dated on or before the cut-off (30 Sep 2026) Section C (Abbas) may fill every box of that bill.
 * The date used is the first one filled among $dateCols (HO Receiving, then Invoice Date ...). Newer bills keep the normal split.
 */
function old_data_unlock(?array $rec, array $dateCols): bool
{
    return false;   // v2.16: withdrawn — everyone keeps only their own boxes, as before
    if (!$rec || role() !== 'section_c') return false;
    foreach ($dateCols as $c) if (!empty($rec[$c])) {
        if (substr((string)$rec[$c], 0, 10) <= (string)setting('section_c_full_until', '2026-09-30')) { $GLOBALS['C_OLD_FULL'] = true; return true; }
        return false;
    }
    return false;
}
function old_data_note(): string
{
    return empty($GLOBALS['C_OLD_FULL']) ? '' : '<div class="flash warn" style="margin-bottom:10px">Old bill (dated up to ' . dmy((string)setting('section_c_full_until', '2026-09-30')) . ') — you can fill every box of this bill.</div>';
}

/** A paid bill / claim (Payment date saved) is locked: only Admin can change it. Call once per bill page. */
function bill_lock(?array $b): bool
{
    if (!$b || empty($b['payment_date']) || is_admin()) return false;
    $GLOBALS['BILL_LOCKED'] = true; return true;
}
function bill_lock_note(): string
{
    return empty($GLOBALS['BILL_LOCKED']) ? '' : '<div class="flash warn" style="margin-bottom:10px">This bill is <b>paid and locked</b>. Only Admin can change it now.</div>';
}
/** Same Invoice # already used on another bill of the same project and bill type? */
function invoice_dup(string $table, string $fk, int $pid, string $type, $ref, int $selfId): ?string
{
    $ref = trim((string)$ref);
    if ($ref === '') return null;
    $r = row("SELECT bill_ref FROM $table WHERE $fk = ? AND bill_type = ? AND id <> ? AND LOWER(TRIM(invoice_ref)) = LOWER(?) LIMIT 1", [$pid, $type, $selfId, $ref]);
    return $r ? (string)$r['bill_ref'] : null;
}
/** A filter that can hold several values: ?region[]=1&region[]=2 (a single value still works). */
function getm(string $k): array
{
    $v = $_GET[$k] ?? [];
    if (!is_array($v)) $v = [$v];
    return array_values(array_unique(array_filter(array_map(fn($x) => is_scalar($x) ? trim((string)$x) : '', $v), fn($x) => $x !== '' && $x !== 'all')));
}
/** Multi-select filter box (tick several, press Apply). */
function msel(string $name, array $opts, array $cur, string $label): string
{
    $cur = array_map('strval', $cur);
    $on = array_values(array_filter(array_keys($opts), fn($k) => in_array((string)$k, $cur, true)));
    $sum = !$on ? 'All' : (count($on) === 1 ? (string)$opts[$on[0]] : count($on) . ' selected');
    $h = '<div class="msel"><label>' . h($label) . '</label><details><summary' . ($on ? ' class="on"' : '') . '>' . h($sum) . '</summary><div class="mlist">';
    foreach ($opts as $k => $v) $h .= '<label><input type="checkbox" name="' . h($name) . '[]" value="' . h($k) . '"' . (in_array((string)$k, $cur, true) ? ' checked' : '') . '> ' . h($v) . '</label>';
    return $h . '<div class="mact"><button class="btn sm">Apply</button> <a href="#" class="mclear">Clear</a></div></div></details></div>';
}

/** New Projects: the roles that work as Section B (Irfan) besides Section B itself — Settings / Users & Access (np_b_roles, e.g. "section_c,section_e"). */
function np_b_roles(): array { return array_values(array_intersect(array_map('trim', explode(',', (string)setting('np_b_roles', ''))), ['section_a', 'section_c', 'section_d', 'section_e', 'section_f'])); }
/** Does the current user have Irfan's (Section B) rights on New Projects? Admin, Section B, and the roles chosen in Users & Access. */
function np_b(): bool { $r = role(); return $r === 'admin' || $r === 'section_b' || in_array($r, np_b_roles(), true); }

/** Can the current user edit this field? (server-side check used on every save) */
function can_edit(string $entity, string $field): bool
{
    static $perm = null;
    $r = role();
    if ($r === 'admin') return true;
    if (!empty($GLOBALS['BILL_LOCKED'])) return false;   // paid bill: locked for everyone except Admin
    if (!empty($GLOBALS['FIELD_DENY'][$entity]) && in_array($field, $GLOBALS['FIELD_DENY'][$entity], true)) return false;   // v2.71.0: a box that is set elsewhere for this record (e.g. a Solar PO bill's amount)
    if (!empty($GLOBALS['FIELD_EXTRA'][$entity][$r]) && in_array($field, $GLOBALS['FIELD_EXTRA'][$entity][$r], true)) return true;   // v2.70.1: extra boxes for one record (e.g. a Solar PO bill: Amanullah until it is submitted)
    if (!empty($GLOBALS['ROLE_AS'][$entity][$r])) $r = $GLOBALS['ROLE_AS'][$entity][$r];   // e.g. Special Projects: Ammad (E) works as D, Naveed (D) has no access
    if ($r === 'none') return false;
    if (!in_array($r, ['section_a', 'section_b', 'section_c', 'section_d', 'section_e', 'section_f'], true)) return false;
    if ($perm === null) {
        $perm = [];
        foreach (rows('SELECT role, entity, field_name FROM field_permissions') as $p) $perm[$p['role']][$p['entity']][$p['field_name']] = true;
    }
    if (!empty($perm[$r][$entity][$field])) return true;
    if (in_array($entity, ['project', 'bill', 'mat_bill', 'advance'], true) && in_array($r, np_b_roles(), true) && !empty($perm['section_b'][$entity][$field])) return true;   // works as Irfan on New Projects
    return false;
}

/* ------------------------------------------------------------------ */
/* Audit log                                                           */
/* ------------------------------------------------------------------ */
function audit(string $entity, int $id, string $action, ?string $field = null, $old = null, $new = null, ?int $batch = null): void
{
    q('INSERT INTO audit_log (user_id, entity, entity_id, action, field_name, old_value, new_value, ip_address, import_batch_id)
       VALUES (?,?,?,?,?,?,?,?,?)',
        [uid(), $entity, $id, $action, $field,
         $old === null ? null : (string)$old, $new === null ? null : (string)$new, client_ip(), $batch]);
}

/* ------------------------------------------------------------------ */
/* Formatting                                                          */
/* ------------------------------------------------------------------ */
function rs($n, int $dec = 0): string
{
    if ($n === null || $n === '') return '—';
    $n = (float)$n;
    $s = number_format(abs($n), $dec);
    return ($n < 0 ? '(' . $s . ')' : $s);
}
/** Short money: Rs 10.00bn / Rs 225.1M / Rs 84,500 (symbol from Settings) */
function big($n): string
{
    if ($n === null || $n === '') return '—';
    $n = (float)$n; $a = abs($n); $sign = $n < 0 ? '− ' : '';
    $cur = (string)setting('currency_symbol', 'Rs') . ' ';
    if ($a >= 1e9) return $sign . $cur . number_format($a / 1e9, 2) . 'bn';
    if ($a >= 1e6) return $sign . $cur . number_format($a / 1e6, 1) . 'M';
    return $sign . $cur . number_format($a, 0);
}
function pct($n, int $dec = 1): string { return ($n === null || $n === '') ? '—' : number_format((float)$n * 100, $dec) . '%'; }
function dmy($d): string { return $d ? date('d-M-y', strtotime((string)$d)) : '—'; }
function yn($v): string { return (int)$v === 1 ? 'Yes' : 'No'; }

/* ------------------------------------------------------------------ */
/* Dashboard filter handling (7 filters, shared by several pages)      */
/* ------------------------------------------------------------------ */
const FILTER_DEFS = [
    'fy' => ['financial_year', 'build_year_id', 'Financial Year'],
    'region' => ['region', 'region_id', 'Region'],
    'programme' => ['programme', 'programme_id', 'Programme'],
    'unit' => ['unit_config', 'unit_config_id', 'Unit Config'],
    'donor' => ['donor_status', 'donor_status_id', 'Donor Status'],
    'ptype' => ['project_type', 'project_type_id', 'Project Type'],
];

/** Returns [sql_where, params, selected] for v_project_financials (alias-free column names). */
function project_filters(?array $only = null): array
{
    $pitch = get('p') === 'projects' && get('pitch') === '1';   // Non-budgeted (Pitchlist) projects are kept out of New Projects; they have their own view
    $where = ['project_id ' . ($pitch ? '' : 'NOT ') . 'IN (SELECT id FROM projects WHERE non_budgeted = 1)']; $params = []; $sel = [];
    foreach (FILTER_DEFS as $key => [$list, $col, $label]) {
        if ($only !== null && !in_array($key, $only, true)) continue;
        $v = getm($key);
        $sel[$key] = $v;
        if (!$v) continue;
        $ids = array_values(array_filter(array_map('intval', array_filter($v, fn($x) => $x !== 'none'))));
        $parts = [];
        if ($ids) { $parts[] = "$col IN (" . rtrim(str_repeat('?,', count($ids)), ',') . ')'; array_push($params, ...$ids); }
        if (in_array('none', $v, true)) $parts[] = "$col IS NULL";
        if ($parts) $where[] = '(' . implode(' OR ', $parts) . ')';
    }
    if ($only === null || in_array('done', $only, true)) {
        $done = (string)(is_array($_GET['done'] ?? '') ? 'all' : get('done', 'all'));
        $sel['done'] = $done;
        if ($done === 'closed') $where[] = 'is_closed = 1';
        if ($done === 'progress') $where[] = 'is_closed = 0';
    }
    return [implode(' AND ', $where), $params, $sel];
}

function filter_bar(array $sel, ?array $only = null, array $keep = []): string
{
    $html = '<form class="filterbar" method="get">';
    $html .= '<input type="hidden" name="p" value="' . h(get('p', 'dashboard')) . '">';
    foreach ($keep as $k => $v) $html .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    foreach (FILTER_DEFS as $key => [$list, $col, $label]) {
        if ($only !== null && !in_array($key, $only, true)) continue;
        $html .= msel($key, lookups($list) + ($key === 'ptype' ? ['none' => 'Not set'] : []), (array)($sel[$key] ?? []), $label);
    }
    if ($only === null || in_array('done', $only, true)) {
        $d = $sel['done'] ?? 'all';
        $html .= '<div><label>Completed</label><select name="done" onchange="this.form.submit()">'
            . '<option value="all"' . ($d === 'all' ? ' selected' : '') . '>All</option>'
            . '<option value="closed"' . ($d === 'closed' ? ' selected' : '') . '>Closed only</option>'
            . '<option value="progress"' . ($d === 'progress' ? ' selected' : '') . '>In progress</option></select></div>';
    }
    $html .= '</form>';
    return $html;
}

/** Only the person who enters the HO Receiving date may ADD a new bill / claim in that section (Admin always). */
function can_create_bill(string $section, string $type = ''): bool
{
    if (is_admin()) return true;
    $who = ['np' => 'section_c', 'solar_only' => 'section_c', 'rm' => 'section_c', 'opex' => 'section_c'][$section] ?? 'admin';   // Abbas (C) receives every bill
    return role() === $who;
}
/** A bill whose tax was typed as an amount (before Tax %) is locked as it is. */
function tax_locked(?array $b): bool
{
    return $b && isset($b['id']) && $b['tax_pct'] === null && $b['tax_amount'] !== null && abs((float)$b['tax_amount']) > 0.004;
}

/** Delete a bill / claim: Admin always; Section B (Irfan) any New Projects bill (not solar); the person who adds it (C, D, F) only before it is submitted in Finance or paid. */
function can_delete_bill(string $section, string $type, ?array $b): bool
{
    if (!$b) return false;
    if (is_admin()) return true;
    if ($section === 'np' && np_b() && !in_array($type, ['solar', 'solar_final'], true)) return true;   // Irfan (B): any New Projects bill, also paid ones (e.g. a wrong bill from a statement upload)
    if (!empty($b['submission_date']) || !empty($b['payment_date'])) return false;
    return can_create_bill($section, $type);
}

/** Engineering Ref Code for every bill: FY-Section-Type-Serial, e.g. 2627-NP-RB-00045 (serial runs across all bills of the year). Fills any bill that has none. */
function erp_fill_missing(): void
{
    $fy = substr(cur_fy(), 2, 2) . substr(cur_fy(), 5, 2);
    $sets = [
        ['bills', "bill_type NOT IN ('solar','solar_final')", fn($r) => 'NP-' . (['running' => 'RB', 'escalation' => 'EB', 'final' => 'FB', 'material' => 'MB', 'ofm' => 'OF', 'consultancy' => 'CB', 'retention' => 'RT'][$r['bill_type']] ?? 'XX')],
        ['bills', "bill_type IN ('solar','solar_final')", fn($r) => 'SL-' . ($r['bill_type'] === 'solar' ? 'SB' : 'SF')],
        ['solar_project_bills', '1=1', fn($r) => 'SL-' . ($r['bill_type'] === 'solar' ? 'SB' : 'SF')],
        ['maint_bills', '1=1', fn($r) => 'RM-' . (['running' => 'RB', 'final' => 'FB', 'material' => 'MB', 'ofm' => 'OF', 'consultancy' => 'CB', 'solar_maint' => 'SM'][$r['bill_type']] ?? 'XX')],
        ['opex_claims', '1=1', fn($r) => 'OX-CL']];
    foreach ($sets as [$t, $w, $code]) {
        foreach (rows("SELECT id" . ($t === 'opex_claims' ? '' : ', bill_type') . " FROM $t WHERE erp_no IS NULL AND $w ORDER BY id") as $r) {
            q('INSERT INTO erp_counters (fy, last_no) VALUES (?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)', [$fy]);
            $n = (int)db()->lastInsertId();
            q("UPDATE $t SET erp_no = ? WHERE id = ? AND erp_no IS NULL", [$fy . '-' . $code($r) . '-' . str_pad((string)$n, 5, '0', STR_PAD_LEFT), $r['id']]);
        }
    }
}
