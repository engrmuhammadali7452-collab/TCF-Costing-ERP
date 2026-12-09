<?php
/**
 * TCF Cost & Accounts Control — single entry point.
 * Every page is served as index.php?p=<page>. No URL rewriting needed,
 * so it works on any shared host.
 */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$pages = ['login', 'forgot', 'logout', 'profile', 'dashboard', 'solar', 'projects', 'project', 'bills', 'bill', 'tracker', 'advances',
          'retention', 'payments', 'import', 'imports', 'export', 'accrual', 'lists', 'users', 'settings', 'audit', 'backups',
          'solar_list', 'solar_existing', 'maint_dash', 'maint_projects', 'maint_project', 'maint_bill', 'maint_le', 'maint_le2', 'maint_loa', 'maint_campuses',
          'opex_dash', 'opex_claims', 'opex_claim', 'opex_advances', 'opex_staff', 'budget', 'reports', 'sp_project', 'sp_bill', 'budget_heads', 'contractors', 'email_log', 'report_print', 'project_report', 'np_report', 'closing_report', 'flagged', 'st_approvals', 'solar_tracker', 'maint_tracker', 'opex_tracker', 'fy_closing', 'accrual', 'opex_opening', 'tracker_all', 'solar_school', 'bill_doc', 'np_lastpay', 'bill_dash', 'sla_settings', 'ofm_log', 'opex_advance',
          'po', 'po_register', 'po_ofm', 'po_solar', 'loa_doc', 'loa_nc', 'loa_solar', 'templates', 'capex_opex', 'data_check', 'po_receive', 'sp_doc'];   // v2.68.0; v2.71.0: po_receive, sp_doc
enforce_https();
$p = (string)get('p', 'dashboard');
if (!in_array($p, $pages, true)) { http_response_code(404); $p = 'dashboard'; }
if (!in_array($p, ['login', 'forgot'], true)) require_login();   // v2.65.6: forgot password works without signing in
// Management: only the 4 dashboards (and own profile / sign out)
if ($p !== 'login' && $p !== 'forgot' && role() === 'management' && !in_array($p, ['dashboard', 'solar', 'maint_dash', 'opex_dash', 'tracker', 'solar_tracker', 'maint_tracker', 'opex_tracker', 'tracker_all', 'bill_dash', 'maint_le', 'maint_le2', 'np_report', 'capex_opex', 'profile', 'logout'], true)) {
    flash('Your access is the four dashboards, the bill trackers, the two R&M L.E pages and the New Construction Project Report.', 'warn'); redirect('dashboard');
}
// after uploading a new version: tell the Admin that the database needs updating
if ($p !== 'login' && is_admin() && $p !== 'settings' && Migrator::pending(db())) flash('A database update is waiting. Open Settings → Database updates and press "Run updates".', 'warn');
if (is_post() && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('The file is larger than this server accepts (post_max_size = ' . ini_get('post_max_size') . '). Ask the host to raise upload_max_filesize and post_max_size to 24M.', 'err');
    redirect($p);
}
if (is_post()) csrf_check();

try {
    require APP_DIR . '/pages/' . $p . '.php';
} catch (Throwable $e) {
    error_log('[TCF-ERP] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    $msg = !empty($CONFIG['debug']) ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : 'Something went wrong. The error was logged; please tell the Admin what you were doing.';
    render_page('Error', '<div class="flash err">' . h($msg) . '</div>');
}
