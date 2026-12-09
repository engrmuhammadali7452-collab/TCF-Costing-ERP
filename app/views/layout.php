<?php
/** Page chrome: sidebar (per role), top bar, flash messages. */
declare(strict_types=1);

function nav_items(): array
{
    // [group, page, label, roles allowed]
    $all = ['admin', 'section_a', 'section_b', 'section_c', 'section_d', 'section_e', 'section_f', 'viewer'];
    $dash = array_merge($all, ['management']);   // management: the 4 dashboards only
    $adm = ['admin'];
    // v2.68.0: PO Register, OFM / Solar POs, NC / Solar LOA, OPEX / CAPEX View, PO & LOA Templates, Data Check added — nothing removed.
    // v2.67.1 menu: grouped by the 4 business heads (New Construction, Solar, R&M, Departmental OPEX), each opening with its dashboard.
    // Only names, order and groups changed; every item opens the same page as before, with the same roles. Pages and links are unchanged.
    // Retired from the menu (pages kept, old links still work): Solar Bill Tracker, R&M Bill Tracker, Claims Tracker (all on the Billing / OPEX dashboards).
    $ofm = $all;   // OFM Log Book: Management was blocked by the page, so it is not in Management's menu
    return [
        ['OVERVIEW', 'bill_dash', 'Billing Dashboard', $dash],
        ['OVERVIEW', 'po_register', 'PO Register (all POs)', $all],   // v2.68.0
        ['OVERVIEW', 'st_approvals', 'Sales Tax Approvals', $adm],
        ['NEW CONSTRUCTION', 'dashboard', 'Dashboard', $dash],
        ['NEW CONSTRUCTION', 'projects', 'Projects', $all],
        ['NEW CONSTRUCTION', 'bills', 'Bills', $all],
        ['NEW CONSTRUCTION', 'po_ofm', 'OFM Purchase Orders', $all],   // v2.68.0
        ['NEW CONSTRUCTION', 'loa_nc', 'LOA', $all],                   // v2.68.0
        ['NEW CONSTRUCTION', 'advances', 'Contractor Advances', $all],
        ['NEW CONSTRUCTION', 'retention', 'Retention', $all],
        ['NEW CONSTRUCTION', 'payments', 'Payments', $all],
        ['NEW CONSTRUCTION', 'np_report', 'Cost Report (Year-wise)', $dash],
        ['NEW CONSTRUCTION', 'tracker', 'Bill Checks', $all],
        ['NEW CONSTRUCTION', 'project_report', 'Single Project Report', $adm],
        ['NEW CONSTRUCTION', 'accrual', 'Year-End Accrual & Cashflow', $adm],
        ['NEW CONSTRUCTION', 'flagged', 'Flagged Projects', $adm],
        ['SOLAR', 'solar', 'Dashboard', $dash],
        ['SOLAR', 'solar_list', 'New-School Solar & Bills', $all],
        ['SOLAR', 'solar_existing', 'Existing Schools & Bills', $all],
        ['SOLAR', 'po_solar', 'Solar POs (from PR)', $all],   // v2.68.0
        ['SOLAR', 'po_receive', 'Solar PO Bills (receive & items)', $all],   // v2.71.0
        ['SOLAR', 'loa_solar', 'Solar LOA', $all],            // v2.68.0
        ['SOLAR', 'solar_school', 'Edit / Upload Schools', ['admin', 'section_f']],
        ['REPAIR & MAINTENANCE (R&M)', 'maint_dash', 'Dashboard', $dash],
        ['REPAIR & MAINTENANCE (R&M)', 'maint_projects', 'Projects', $all],
        ['REPAIR & MAINTENANCE (R&M)', 'ofm_log', 'OFM Log Book', $ofm],
        ['REPAIR & MAINTENANCE (R&M)', 'maint_le', 'L.E — by Unit ID', $dash],
        ['REPAIR & MAINTENANCE (R&M)', 'maint_le2', 'L.E — by No. of Projects', $dash],
        ['REPAIR & MAINTENANCE (R&M)', 'maint_campuses', 'Campus List', $all],
        ['DEPARTMENTAL OPEX', 'opex_dash', 'Dashboard', $dash],
        ['DEPARTMENTAL OPEX', 'opex_claims', 'Employee Claims', $all],
        ['DEPARTMENTAL OPEX', 'opex_advances', 'Staff Advances', $all],
        ['DEPARTMENTAL OPEX', 'opex_opening', 'Opening Paid (Jul–Sep)', $all],
        ['DEPARTMENTAL OPEX', 'opex_staff', 'Staff List', $all],
        ['BUDGET & REPORTS', 'capex_opex', 'OPEX / CAPEX View', ['admin', 'management']],   // v2.68.0
        ['BUDGET & REPORTS', 'budget', 'Budget vs Consumed', $adm],
        ['BUDGET & REPORTS', 'reports', 'Reports (any head, any period)', $adm],
        ['BUDGET & REPORTS', 'fy_closing', 'Fiscal Year Closing', $adm],
        ['BUDGET & REPORTS', 'closing_report', 'Yearly Closing (Accruals)', $adm],
        ['SETUP & MASTER DATA', 'budget_heads', 'Budget Entry', ['admin']],
        ['SETUP & MASTER DATA', 'contractors', 'Contractor List', ['admin', 'section_d']],
        ['SETUP & MASTER DATA', 'lists', 'Dropdown Lists', ['admin']],
        ['SETUP & MASTER DATA', 'sla_settings', 'Billing Alerts & Holidays', $adm],
        ['SETUP & MASTER DATA', 'templates', 'PO & LOA Templates', ['admin']],   // v2.68.0
        ['SYSTEM', 'data_check', 'Data Check (duplicates)', ['admin']],   // v2.68.0
        ['SYSTEM', 'users', 'Users & Access', ['admin']],
        ['SYSTEM', 'import', 'Import from Excel', ['admin']],
        ['SYSTEM', 'imports', 'Import History', ['admin']],
        ['SYSTEM', 'export', 'Export', $adm],
        ['SYSTEM', 'email_log', 'Payment Emails', ['admin']],
        ['SYSTEM', 'backups', 'Backups', ['admin']],
        ['SYSTEM', 'settings', 'Settings', ['admin']],
        ['SYSTEM', 'audit', 'Audit Log', ['admin']],
    ];
}

function render_page(string $title, string $content, string $sub = '', string $filters = ''): void
{
    $u = user();
    if ($u && $u['role'] === 'management') {
        // management: totals only — sections that list project / contractor / person names are removed
        $content = preg_replace('#<!--pii-->.*?<!--/pii-->#s', '', $content);
        // management sees the 4 dashboards only: no links into details, no filters that open other pages
        $content = preg_replace_callback('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', function ($m) {
            if (preg_match('/[?&]p=(dashboard|solar|maint_dash|opex_dash|tracker|solar_tracker|maint_tracker|opex_tracker|tracker_all|bill_dash|maint_le|maint_le2|np_report|capex_opex)(&|$)/', html_entity_decode($m[1]))) return $m[0];
            return '<span>' . $m[2] . '</span>';
        }, $content);
        $filters = preg_replace_callback('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', function ($m) {
            if (preg_match('/[?&]p=(dashboard|solar|maint_dash|opex_dash|tracker|solar_tracker|maint_tracker|opex_tracker|tracker_all|bill_dash|maint_le|maint_le2|np_report|capex_opex)(&|$)/', html_entity_decode($m[1]))) return $m[0];
            return '<span>' . $m[2] . '</span>';
        }, $filters);
    }
    if ($u && $u['role'] !== 'admin') {
        // only Admin can download / export data: remove every download link for everyone else
        $strip = fn($html) => (string)(preg_replace('~<a\b[^>]*href="[^"]*(?:xlsx=1|[?&](?:amp;)?p=export)[^"]*"[^>]*>.*?</a>~s', '', $html) ?? $html);
        $content = $strip($content); $filters = $strip($filters);
    }
    $cur = get('p', 'dashboard');
    $aliases = ['project' => 'projects', 'bill' => 'bills', 'maint_project' => 'maint_projects', 'maint_bill' => 'maint_projects', 'opex_claim' => 'opex_claims', 'opex_advance' => 'opex_advances', 'sp_project' => 'solar_list', 'sp_bill' => 'solar_list', 'sp_doc' => 'po_receive'];
    $cur = $aliases[$cur] ?? $cur;
    // menu groups open and close (v2.67.1); the group of the open page is always open; the choice is remembered in this browser
    $nav = ''; $G = [];
    $aliases += ['maint_loa' => 'maint_projects', 'np_lastpay' => 'projects', 'tracker_all' => 'bill_dash'];
    if ((string)get('p') === 'po') $aliases['po'] = ((string)get('new') === 'po_solar' || (int)get('id') && erp_docs_ready() && (string)val('SELECT doc_type FROM erp_docs WHERE id = ?', [(int)get('id')]) === 'po_solar') ? 'po_solar' : 'po_ofm';   // v2.68.0
    if ((string)get('p') === 'loa_doc') $aliases['loa_doc'] = ((string)get('new') === 'loa_solar' || (int)get('id') && erp_docs_ready() && (string)val('SELECT doc_type FROM erp_docs WHERE id = ?', [(int)get('id')]) === 'loa_solar') ? 'loa_solar' : 'loa_nc';
    $cur = $aliases[(string)get('p', 'dashboard')] ?? $cur;
    foreach (nav_items() as [$group, $page, $label, $roles]) {
        if (!$u || !in_array($u['role'], $roles, true)) continue;
        $G[$group][] = '<a class="navitem' . ($cur === $page ? ' active' : '') . '" href="' . h(url($page)) . '">' . h($label) . '</a>';
        if ($cur === $page) $G[$group]['_on'] = true;
    }
    $shut = ['BUDGET & REPORTS', 'SETUP & MASTER DATA', 'SYSTEM'];   // closed by default (until opened); business heads open by default
    foreach ($G as $group => $items) {
        $on = !empty($items['_on']); unset($items['_on']);
        $k = strtolower(preg_replace('/[^A-Za-z]+/', '-', $group));
        $nav .= '<div class="navgroup navtoggle" data-g="' . h($k) . '" data-def="' . (in_array($group, $shut, true) ? '0' : '1') . '"' . ($on ? ' data-on="1"' : '') . ' role="button" tabindex="0">' . h($group) . '<span class="navcaret">&#9662;</span></div>'
              . '<div class="navitems" data-g="' . h($k) . '">' . implode('', $items) . '</div>';
    }
    $flash = '';
    foreach (take_flash() as [$t, $m]) $flash .= '<div class="flash ' . h($t) . '">' . h($m) . '</div>';
    $initials = $u ? strtoupper(implode('', array_map(fn($w) => $w[0] ?? '', array_slice(preg_split('/\s+/', trim($u['full_name'])), 0, 2)))) : '';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> — TCF Cost &amp; Accounts Control</title>
<link rel="stylesheet" href="assets/fonts/fonts.css?v=<?= APP_VERSION ?>">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>"><link rel="icon" type="image/png" href="assets/favicon.png?v=<?= APP_VERSION ?>"><meta name="theme-color" content="#1D6D52">
</head>
<body<?= ($u && $u['role'] === 'management') ? ' class="mgmt" oncontextmenu="return false"' : '' ?>>
<div id="shell">
  <aside id="sidebar">
    <div class="brand"><a class="brandlogo" href="<?= h(url('dashboard')) ?>"><img src="assets/tcf-logo.png?v=<?= APP_VERSION ?>" alt="The Citizens Foundation"></a><div class="apptitle">Cost &amp; Accounts Control<small><?= h(setting('company_name', 'Engineering Department')) ?></small></div></div>
    <nav id="sidenav"><?= $nav ?></nav>
    <script>/* menu groups open / close — remembered in this browser; the group of the open page stays open */
    (function () { var st = {}; try { st = JSON.parse(localStorage.getItem('tcf-nav-open') || '{}') || {}; } catch (e) {}
      document.querySelectorAll('#sidenav .navtoggle').forEach(function (g) { var k = g.getAttribute('data-g'), box = g.nextElementSibling;
        var open = g.getAttribute('data-on') === '1' || (k in st ? !!st[k] : g.getAttribute('data-def') === '1');
        var set = function (o) { box.classList.toggle('closed', !o); g.classList.toggle('closed', !o); };
        set(open);
        var flip = function () { var o = box.classList.contains('closed'); set(o); st[k] = o ? 1 : 0; try { localStorage.setItem('tcf-nav-open', JSON.stringify(st)); } catch (e) {} };
        g.addEventListener('click', flip); g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); flip(); } }); });
    })();</script>
    <script>/* keep the menu where it was — do not jump to the top on every page */
    (function () { var n = document.getElementById('sidenav'); if (!n) return;
      try { var y = parseInt(sessionStorage.getItem('tcf-nav-y') || '', 10);
        if (!isNaN(y)) n.scrollTop = y;
        else { var a = n.querySelector('a.active'); if (a) n.scrollTop = Math.max(0, a.offsetTop - n.clientHeight / 2); } } catch (e) {}
      var save = function () { try { sessionStorage.setItem('tcf-nav-y', String(n.scrollTop)); } catch (e) {} };
      n.addEventListener('scroll', save); n.addEventListener('click', save, true); window.addEventListener('pagehide', save);
    })();</script>
    <div class="sidefoot">v<?= APP_VERSION ?> · <a href="<?= h(url('logout')) ?>">Sign out</a></div>
  </aside>
  <div id="main">
    <div class="print-head"><img src="assets/tcf-logo.png" alt="The Citizens Foundation"><div class="pt"><b>Cost &amp; Accounts Control</b><br><?= h($title ?? '') ?> · printed <?= date('d-M-Y H:i') ?></div></div>
    <div id="topbar">
      <div class="toprow">
        <div>
          <button class="iconbtn" id="hamburger" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="Menu">☰</button>
          <a class="backbtn no-print" href="#" onclick="history.back();return false" title="Go back to where you were">← Back</a>
          <h1 class="pagetitle"><?= h($title) ?></h1>
          <?php if ($sub): ?><div class="pagesub"><?= h($sub) ?></div><?php endif; ?>
        </div>
        <?php if (in_array((string)get('p', 'dashboard'), ['dashboard', 'solar', 'solar_existing', 'maint_dash', 'opex_dash', 'maint_le', 'maint_le2', 'budget', 'tracker', 'solar_tracker', 'maint_tracker', 'opex_tracker', 'tracker_all', 'bill_dash', 'reports', 'np_report'], true)): ?>
        <button type="button" class="btn sm ghost no-print" id="fsBtn" style="margin-left:auto;margin-right:10px;white-space:nowrap" title="Show this page on the whole screen (Esc to go back)">&#x26F6; Full screen</button>
        <?php endif; ?>
        <?php if ($u): ?>
        <a class="userbadge" href="<?= h(url('profile')) ?>">
          <span class="avatar"><?= h($initials) ?></span>
          <span style="line-height:1.2"><span style="font-size:12px;font-weight:600;display:block"><?= h($u['full_name']) ?></span>
          <span style="font-size:10px;color:var(--ink-soft)"><?= h(ROLE_LABELS[$u['role']] ?? $u['role']) ?></span></span>
        </a>
        <?php endif; ?>
      </div>
      <?= $filters ?>
    </div>
    <div class="page"><?= $flash ?><?= $content ?></div>
  </div>
</div>
<script src="assets/vendor/chart.umd.min.js?v=4.5.1"></script>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
<?php
}

/**
 * One form field that respects Section A / B rights.
 * $entity: project|bill|advance ; $type: text|money|int|date|yn|select|textarea
 */
function field(string $entity, string $name, string $label, $value, string $type = 'text', array $options = []): string
{
    $editable = can_edit($entity, $name);
    $cls = '';
    if (role() === 'admin' || $editable) {
        $perm = row_perm_section($entity, $name);
        $cls = ['section_a' => ' sa', 'section_b' => ' sb', 'section_c' => ' sc', 'section_d' => ' sd', 'section_e' => ' se', 'section_f' => ' sf'][$perm] ?? '';
    }
    $n = h($name); $ro = $editable ? '' : ' readonly';
    $html = '<div class="fld' . $cls . '"><label for="f_' . $n . '">' . h($label) . '</label>';
    switch ($type) {
        case 'select':
            $html .= '<select id="f_' . $n . '" name="' . $n . '"' . ($editable ? '' : ' disabled') . '><option value="">—</option>';
            foreach ($options as $k => $v) $html .= '<option value="' . h($k) . '"' . ((string)$value === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>';
            $html .= '</select>';
            break;
        case 'yn':
            $html .= '<select id="f_' . $n . '" name="' . $n . '"' . ($editable ? '' : ' disabled') . '>'
                . '<option value="0"' . ((int)$value === 0 ? ' selected' : '') . '>No</option><option value="1"' . ((int)$value === 1 ? ' selected' : '') . '>Yes</option></select>';
            break;
        case 'date':
            $html .= '<input type="date" id="f_' . $n . '" name="' . $n . '" value="' . h($value ? substr((string)$value, 0, 10) : '') . '"' . $ro . '>';
            break;
        case 'pct':
            $html .= '<input type="text" inputmode="decimal" class="mono" id="f_' . $n . '" name="' . $n . '" placeholder="e.g. 10%" value="' . h($value === null || $value === '' ? '' : rtrim(rtrim(number_format((float)$value * 100, 2, '.', ''), '0'), '.') . '%') . '"' . $ro . '>';
            break;
        case 'qty':
            $html .= '<input type="text" inputmode="decimal" class="mono" id="f_' . $n . '" name="' . $n . '" value="' . h($value === null || $value === '' ? '' : rtrim(rtrim(number_format((float)$value, 3, '.', ''), '0'), '.')) . '"' . $ro . '>';
            break;
        case 'money':
        case 'int':
            $html .= '<input type="text" inputmode="decimal" class="mono" id="f_' . $n . '" name="' . $n . '" value="' . h($value === null || $value === '' ? '' : ($type === 'int' ? (string)(int)$value : number_format((float)$value, 2, '.', ','))) . '"' . $ro . '>';
            break;
        default:
            $dl = in_array($name, ['contractor_name', 'supplier_name', 'ofm_supplier_name', 'consultant_name', 'solar_contractor_name'], true) ? ' list="dl_contractors" placeholder="pick from the list or type"' : '';
            $html .= '<input type="text" id="f_' . $n . '" name="' . $n . '" value="' . h($value) . '"' . $ro . $dl . ' maxlength="255">';
            if ($dl) { static $dlDone = false; if (!$dlDone) { $dlDone = true; $html .= '<datalist id="dl_contractors">';
                foreach (rows('SELECT name FROM contractors WHERE is_active = 1 ORDER BY name') as $c) $html .= '<option value="' . h($c['name']) . '">'; $html .= '</datalist>'; } }
    }
    return $html . '</div>';
}

function calc_field(string $label, string $value): string
{
    return '<div class="fld"><label>' . h($label) . '</label><div class="calc">' . h($value) . '</div></div>';
}

function row_perm_section(string $entity, string $field): ?string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (rows('SELECT role, entity, field_name FROM field_permissions') as $r) $map[$r['entity']][$r['field_name']] = $r['role'];
    }
    return $map[$entity][$field] ?? null;
}

/** Parse a posted value by type. Returns [ok, value]. */
function parse_input($raw, string $type)
{
    $raw = is_string($raw) ? trim($raw) : $raw;
    if ($raw === '' || $raw === null) return [true, $type === 'yn' ? 0 : null];
    switch ($type) {
        case 'money': $s = str_replace([',', ' '], '', (string)$raw); return is_numeric($s) ? [true, round((float)$s, 2)] : [false, null];
        case 'int': $s = str_replace([',', ' '], '', (string)$raw); return is_numeric($s) ? [true, (int)round((float)$s)] : [false, null];
        case 'qty': $s = str_replace([',', ' '], '', (string)$raw); return is_numeric($s) && (float)$s >= 0 ? [true, round((float)$s, 3)] : [false, null];
        case 'date': $d = DateTime::createFromFormat('!Y-m-d', (string)$raw); return $d ? [true, $d->format('Y-m-d')] : [false, null];
        case 'yn': return [true, (int)$raw === 1 ? 1 : 0];
        case 'pct': $s = str_replace(['%', ' '], '', (string)$raw); if (!is_numeric($s)) return [false, null]; $v = (float)$s / 100; return ($v < 0 || $v > 1) ? [false, null] : [true, round($v, 4)];
        case 'select': return [true, (int)$raw];
        default: return [true, function_exists('mb_substr') ? mb_substr((string)$raw, 0, 255) : substr((string)$raw, 0, 255)];
    }
}

function paginate(int $total, int $per, int $page, array $params): string
{
    $pages = max(1, (int)ceil($total / $per));
    if ($pages <= 1) return '';
    $h = '<div class="pager">Page ' . $page . ' of ' . $pages . ' ';
    if ($page > 1) $h .= '<a class="btn sm ghost" href="' . h(url(get('p'), array_merge($params, ['pg' => $page - 1]))) . '">Previous</a>';
    if ($page < $pages) $h .= '<a class="btn sm ghost" href="' . h(url(get('p'), array_merge($params, ['pg' => $page + 1]))) . '">Next</a>';
    return $h . '</div>';
}
