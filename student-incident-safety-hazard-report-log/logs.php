<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$admin = has_perm($user, 'logs.view');   // may see every report's log (students: their own only)
$pageTitle = 'Logs and History';
$active = 'logs';

$view = ($_GET['view'] ?? 'activity') === 'incidents' ? 'incidents' : 'activity';
$severity = in_array($_GET['severity'] ?? '', SEVERITIES, true) ? $_GET['severity'] : '';
$status = in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '';
$types = ['Submitted', 'Status Change', 'Assignment', 'Comment', 'Edited'];
$type = in_array($_GET['type'] ?? '', $types, true) ? $_GET['type'] : '';
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : '';
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$where = ['1=1']; $p = [];
if (!$admin) { $where[] = 'r.reporter_id = ?'; $p[] = $user['id']; }
if ($severity) { $where[] = 'r.severity = ?'; $p[] = $severity; }
$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';

if ($view === 'activity') {
    $dateCol = 'u.created_at';
    if ($status) { $where[] = '(u.new_status = ?)'; $p[] = $status; }
    if ($type) { $where[] = 'u.update_type = ?'; $p[] = $type; }
    if ($search !== '') { $where[] = '(u.comment LIKE ? OR r.title LIKE ? OR r.report_code LIKE ? OR usr.full_name LIKE ?)'; array_push($p, $like, $like, $like, $like); }
    $fromSql = 'FROM report_updates u JOIN incident_reports r ON r.id = u.report_id JOIN campus_locations l ON l.id = r.location_id LEFT JOIN users usr ON usr.id = u.user_id';
    $select = 'u.id, u.created_at, u.update_type, u.old_status, u.new_status, u.comment, r.id report_id, r.report_code, r.title, r.severity, l.building_name, usr.full_name actor, usr.role actor_role';
    $order = 'u.created_at DESC, u.id DESC';
} else {
    $dateCol = 'r.incident_datetime';
    if ($status) { $where[] = 'r.status = ?'; $p[] = $status; }
    if ($search !== '') { $where[] = '(r.title LIKE ? OR r.report_code LIKE ? OR r.exact_spot LIKE ? OR rep.full_name LIKE ?)'; array_push($p, $like, $like, $like, $like); }
    $fromSql = 'FROM incident_reports r JOIN campus_locations l ON l.id = r.location_id JOIN users rep ON rep.id = r.reporter_id';
    $select = 'r.id report_id, r.report_code, r.title, r.severity, r.status, r.incident_datetime, r.created_at, r.closed_at, r.exact_spot, l.building_name, rep.full_name reporter';
    $order = 'r.incident_datetime DESC, r.id DESC';
}
if ($from) { $where[] = "DATE($dateCol) >= ?"; $p[] = $from; }
if ($to)   { $where[] = "DATE($dateCol) <= ?"; $p[] = $to; }
$W = implode(' AND ', $where);

/* ---- CSV export of the current filtered view ---- */
if (($_GET['export'] ?? '') === 'csv') {
    $all = q("SELECT $select $fromSql WHERE $W ORDER BY $order LIMIT 5000", $p)->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . ($view === 'activity' ? 'activity_log' : 'incident_history') . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v; // CSV-injection guard
    if ($view === 'activity') {
        fputcsv($out, ['Date/Time', 'Report Code', 'Title', 'Severity', 'Location', 'Type', 'From Status', 'To Status', 'By', 'Comment']);
        foreach ($all as $r) fputcsv($out, array_map($safe, [$r['created_at'], $r['report_code'], $r['title'], $r['severity'], $r['building_name'], $r['update_type'], $r['old_status'], $r['new_status'], $r['actor'], $r['comment']]));
    } else {
        fputcsv($out, ['Report Code', 'Title', 'Severity', 'Status', 'Location', 'Exact Spot', 'Reporter', 'Incident Date', 'Submitted', 'Closed']);
        foreach ($all as $r) fputcsv($out, array_map($safe, [$r['report_code'], $r['title'], $r['severity'], $r['status'], $r['building_name'], $r['exact_spot'], $r['reporter'], $r['incident_datetime'], $r['created_at'], $r['closed_at']]));
    }
    fclose($out);
    exit;
}

/* ---- PDF export of the current filtered view (all matching rows) ---- */
if (in_array($_GET['export'] ?? '', ['pdf', 'docx'], true)) {
    require_once __DIR__ . '/includes/pdf.php';
    require_once __DIR__ . '/includes/docx.php';
    $isDocx = $_GET['export'] === 'docx';
    $all = q("SELECT $select $fromSql WHERE $W ORDER BY $order LIMIT 5000", $p)->fetchAll();
    $title = $view === 'activity' ? 'Activity Log' : 'Complete Incident History';
    $bits = [];
    if ($search !== '')  $bits[] = 'Search: "' . $search . '"';
    if ($severity)       $bits[] = 'Severity: ' . $severity;
    if ($status)         $bits[] = ($view === 'activity' ? 'To status: ' : 'Status: ') . $status;
    if ($type && $view === 'activity') $bits[] = 'Action: ' . $type;
    if ($from || $to)    $bits[] = 'Dates: ' . ($from ?: 'any') . ' to ' . ($to ?: 'any');

    $pdf = $isDocx ? new SimpleDocx(true, APP_NAME . ' - ' . $title) : new SimplePdf(true, APP_NAME . ' - ' . $title);
    $pdf->header('Student Incident, Safety & Hazard Report Log', $title, 'Generated ' . date('M j, Y g:i A') . ' by ' . $user['full_name']);
    $pdf->paragraph(count($all) . ' record' . (count($all) === 1 ? '' : 's') . ($bits ? '  |  ' . implode('  |  ', $bits) : '  |  No filters applied'), 9.5, true, [31, 94, 58], 8);

    $data = [];
    if ($view === 'activity') {
        $cols = [['Date / Time', 1.3], ['Report', 3.0], ['Action', 1.1], ['Details', 3.2], ['By', 1.4]];
        foreach ($all as $r) {
            $detail = ($r['update_type'] === 'Status Change' ? $r['old_status'] . ' -> ' . $r['new_status'] . "\n" : '') . (string)$r['comment'];
            $data[] = [
                fmt_dt($r['created_at']),
                $r['report_code'] . ' [' . $r['severity'] . "]\n" . $r['title'] . "\n" . $r['building_name'],
                $r['update_type'],
                trim($detail),
                ($r['actor'] ?? 'Removed user') . role_suffix($r['actor_role']),
            ];
        }
    } else {
        $cols = [['Code', 1.05], ['Incident / Exact spot', 3.0], ['Location', 1.6]];
        if ($admin) $cols[] = ['Reporter', 1.4];
        array_push($cols, ['Severity', 0.8], ['Status', 1.0], ['Incident date', 1.4], ['Closed', 1.1]);
        foreach ($all as $r) {
            $row = [['text' => $r['report_code'], 'bold' => true], $r['title'] . "\n" . $r['exact_spot'], $r['building_name']];
            if ($admin) $row[] = $r['reporter'];
            $row[] = ['text' => $r['severity'], 'bold' => true, 'color' => pdf_sev_color($r['severity'])];
            $row[] = $r['status'];
            $row[] = fmt_dt($r['incident_datetime']);
            $row[] = fmt_dt($r['closed_at'], 'M j, Y');
            $data[] = $row;
        }
    }
    $pdf->table($cols, $data, 8.3);
    $pdf->download(($view === 'activity' ? 'activity_log_' : 'incident_history_') . date('Ymd_His') . ($isDocx ? '.docx' : '.pdf'));
}

$total = (int)q("SELECT COUNT(*) $fromSql WHERE $W", $p)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$rows = q("SELECT $select $fromSql WHERE $W ORDER BY $order LIMIT $perPage OFFSET $offset", $p)->fetchAll();

function log_url(array $over = []): string
{
    $q = array_filter(array_merge($_GET, $over), fn($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0');
    return 'logs.php' . ($q ? '?' . http_build_query($q) : '');
}
$hasFilter = $severity || $status || $type || $from || $to || $search !== '';

require __DIR__ . '/includes/header.php';
?>
<ul class="nav nav-pills glass-tabs mb-3 no-print">
    <li class="nav-item"><a class="nav-link <?= $view === 'activity' ? 'active' : '' ?>" href="logs.php?view=activity"><i class="bi bi-activity me-1"></i>Activity Log</a></li>
    <li class="nav-item"><a class="nav-link <?= $view === 'incidents' ? 'active' : '' ?>" href="logs.php?view=incidents"><i class="bi bi-archive me-1"></i>Incident History</a></li>
</ul>

<div class="card-box mb-3 no-print">
    <div class="card-body-pad">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="view" value="<?= e($view) ?>">
            <div class="col-lg-3 col-md-6">
                <label class="form-label small fw-semibold mb-1" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($search) ?>" placeholder="Title, code, comment…">
            </div>
            <div class="col-lg-2 col-6">
                <label class="form-label small fw-semibold mb-1" for="from">From</label>
                <input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="col-lg-2 col-6">
                <label class="form-label small fw-semibold mb-1" for="to">To</label>
                <input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="col-lg-2 col-6">
                <label class="form-label small fw-semibold mb-1" for="severity">Severity</label>
                <select class="form-select" id="severity" name="severity"><option value="">All</option>
                    <?php foreach (SEVERITIES as $s): ?><option <?= $severity === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-lg-<?= $view === 'activity' ? 1 : 3 ?> col-6">
                <label class="form-label small fw-semibold mb-1" for="status"><?= $view === 'activity' ? 'To Status' : 'Status' ?></label>
                <select class="form-select" id="status" name="status"><option value="">All</option>
                    <?php foreach (STATUSES as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
            </div>
            <?php if ($view === 'activity'): ?>
                <div class="col-lg-2 col-6">
                    <label class="form-label small fw-semibold mb-1" for="type">Action</label>
                    <select class="form-select" id="type" name="type"><option value="">All</option>
                        <?php foreach ($types as $t): ?><option <?= $type === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
                </div>
            <?php endif; ?>
            <div class="col-12 d-flex gap-2 mt-2">
                <button class="btn btn-brand" type="submit"><i class="bi bi-funnel me-1"></i>Apply Filters</button>
                <?php if ($hasFilter): ?><a class="btn btn-outline-secondary" href="logs.php?view=<?= e($view) ?>">Clear</a><?php endif; ?>
                <div class="ms-auto d-flex gap-2">
                    <a class="btn btn-outline-success" href="<?= e(log_url(['export' => 'csv', 'page' => ''])) ?>"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>
                    <a class="btn btn-word " href="<?= e(log_url(['export' => 'pdf', 'page' => ''])) ?>" data-pdf data-pdf-label="Preparing…" title="Print as PDF"><i class="bi bi-printer"></i>Print</a>
            <a class="btn btn-word btn-word-solid " href="<?= e(log_url(['export' => 'docx', 'page' => ''])) ?>" data-pdf data-pdf-label="Generating…" title="Generate a Word document (.docx)"><i class="bi bi-file-earmark-word"></i>Generate</a>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card-box">
    <div class="card-head card-head-pager">
        <div class="head-count"><i class="bi bi-clock-history"></i><h2><?= $view === 'activity' ? 'Activity Log' : 'Complete Incident History' ?> (<?= $total ?>)</h2></div>
        <?= render_pager($page, $pages, fn(int $n) => log_url(['page' => $n])) ?>
        <span class="ms-auto small text-muted">Generated <?= e(date('M j, Y g:i A')) ?><?= $from || $to ? ' · ' . e(($from ?: '…') . ' to ' . ($to ?: '…')) : '' ?></span>
    </div>
    <div class="table-responsive">
    <?php if ($view === 'activity'): ?>
        <table class="table table-modern align-middle">
            <thead><tr><th>Date / Time</th><th>Report</th><th>Action</th><th>Details</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-nowrap small"><?= e(fmt_dt($r['created_at'])) ?></td>
                    <td><span class="code-tag"><?= e($r['report_code']) ?></span> <?= sev_badge($r['severity']) ?>
                        <div class="cell-title small"><?= e($r['title']) ?></div><div class="small text-muted"><?= e($r['building_name']) ?></div></td>
                    <td class="text-nowrap"><?= e($r['update_type']) ?></td>
                    <td>
                        <?php if ($r['update_type'] === 'Status Change'): ?><?= status_badge($r['old_status']) ?> <i class="bi bi-arrow-right small"></i> <?= status_badge($r['new_status']) ?><br><?php endif; ?>
                        <span class="small"><?= e($r['comment']) ?></span>
                    </td>
                    <td class="small text-nowrap"><?= e($r['actor'] ?? 'Removed user') ?><?= $r['actor_role'] && $r['actor_role'] !== 'student' ? ' <span class="badge text-bg-light border">' . e(role_label($r['actor_role'])) . '</span>' : '' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-journal-x"></i>No log entries match your filters.</div></td></tr><?php endif; ?>
            </tbody>
        </table>
    <?php else: ?>
        <table class="table table-modern align-middle">
            <thead><tr><th>Code</th><th>Incident</th><th>Location</th><?php if ($admin): ?><th>Reporter</th><?php endif; ?><th>Severity</th><th>Status</th><th>Incident Date</th><th>Closed</th><th class="no-print"></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr class="row-<?= strtolower($r['severity']) ?>">
                    <td class="code-tag"><?= e($r['report_code']) ?></td>
                    <td><div class="cell-title"><?= e($r['title']) ?></div><div class="small text-muted"><?= e($r['exact_spot']) ?></div></td>
                    <td><?= e($r['building_name']) ?></td>
                    <?php if ($admin): ?><td><?= e($r['reporter']) ?></td><?php endif; ?>
                    <td><?= sev_badge($r['severity']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td class="text-nowrap small"><?= e(fmt_dt($r['incident_datetime'])) ?></td>
                    <td class="text-nowrap small"><?= e(fmt_dt($r['closed_at'], 'M j, Y')) ?></td>
                    <td class="text-end text-nowrap no-print">
                        <button class="btn btn-xs btn-outline-secondary" title="Timeline" data-fragment="report_timeline.php?id=<?= (int)$r['report_id'] ?>" data-title="Incident Timeline · <?= e($r['report_code']) ?>"><i class="bi bi-clock-history"></i></button>
                        <a class="btn btn-xs btn-outline-primary" title="Download PDF report" href="print_report.php?id=<?= (int)$r['report_id'] ?>&amp;pdf=1" data-pdf><i class="bi bi-file-earmark-pdf"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="9"><div class="empty-state"><i class="bi bi-journal-x"></i>No incidents match your filters.</div></td></tr><?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>
    <?php if ($total > 0): ?>
        <div class="card-body-pad table-foot no-print"><div class="small text-muted">Page <?= $page ?> of <?= $pages ?> · <?= $total ?> record<?= $total === 1 ? '' : 's' ?></div></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
