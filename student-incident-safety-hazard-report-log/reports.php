<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$admin = has_perm($user, 'reports.view');          // may see every report (students: their own only)
$canManage = has_perm($user, 'reports.manage');   // may assign / change status
$pageTitle = $admin ? 'All Incident Reports' : 'My Incident Reports';
$active = 'reports';

/* ----- Filters (all validated against whitelists) ----- */
$search   = trim((string)($_GET['q'] ?? ''));
$severity = in_array($_GET['severity'] ?? '', SEVERITIES, true) ? $_GET['severity'] : '';
$status   = in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '';
$locId    = (int)($_GET['location'] ?? 0);
$from     = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$to       = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : '';
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 10;

$where = ['1=1'];
$p = [];
if (!$admin) { $where[] = 'r.reporter_id = ?'; $p[] = $user['id']; }
if ($search !== '') {
    $where[] = '(r.title LIKE ? OR r.report_code LIKE ? OR r.description LIKE ? OR r.exact_spot LIKE ? OR u.full_name LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';
    array_push($p, $like, $like, $like, $like, $like);
}
if ($severity) { $where[] = 'r.severity = ?'; $p[] = $severity; }
if ($status)   { $where[] = 'r.status = ?';   $p[] = $status; }
if ($locId)    { $where[] = 'r.location_id = ?'; $p[] = $locId; }
if ($from)     { $where[] = 'DATE(r.incident_datetime) >= ?'; $p[] = $from; }
if ($to)       { $where[] = 'DATE(r.incident_datetime) <= ?'; $p[] = $to; }
$W = implode(' AND ', $where);

$base = 'FROM incident_reports r JOIN campus_locations l ON l.id = r.location_id JOIN users u ON u.id = r.reporter_id LEFT JOIN users a ON a.id = r.assigned_to';
$total = (int)q("SELECT COUNT(*) $base WHERE $W", $p)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page  = min($page, $pages);
$offset = ($page - 1) * $perPage;

$rows = q("SELECT r.id, r.report_code, r.title, r.severity, r.status, r.incident_datetime, r.exact_spot, r.reporter_id,
                  l.building_name, u.full_name reporter, a.full_name assignee
           $base WHERE $W
           ORDER BY r.incident_datetime DESC, r.id DESC LIMIT $perPage OFFSET $offset", $p)->fetchAll();

$locations = q('SELECT id, building_name FROM campus_locations ORDER BY building_name')->fetchAll();

/** Build a URL that keeps current filters but overrides some. */
function url_with(array $over = []): string
{
    $q = array_merge($_GET, $over);
    unset($q['page']);
    if (isset($over['page'])) $q['page'] = $over['page'];
    $q = array_filter($q, fn($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0');
    return 'reports.php' . ($q ? '?' . http_build_query($q) : '');
}
$hasFilter = $search !== '' || $severity || $status || $locId || $from || $to;

/* ----- PDF export of the current (filtered) list: every matching record, not just this page ----- */
if (in_array($_GET['export'] ?? '', ['pdf', 'docx'], true)) {
    require_once __DIR__ . '/includes/pdf.php';
    require_once __DIR__ . '/includes/docx.php';
    $isDocx = $_GET['export'] === 'docx';
    $all = q("SELECT r.report_code, r.title, r.severity, r.status, r.incident_datetime, r.exact_spot,
                     l.building_name, u.full_name reporter, a.full_name assignee
              $base WHERE $W
              ORDER BY r.incident_datetime DESC, r.id DESC LIMIT 5000", $p)->fetchAll();

    $bits = [];
    if ($search !== '') $bits[] = 'Search: "' . $search . '"';
    if ($severity)      $bits[] = 'Severity: ' . $severity;
    if ($status)        $bits[] = 'Status: ' . $status;
    if ($locId) {
        foreach ($locations as $l) { if ((int)$l['id'] === $locId) $bits[] = 'Location: ' . $l['building_name']; }
    }
    if ($from || $to)   $bits[] = 'Incident date: ' . ($from ?: 'any') . ' to ' . ($to ?: 'any');

    $pdf = $isDocx ? new SimpleDocx(true, APP_NAME . ' - ' . $pageTitle) : new SimplePdf(true, APP_NAME . ' - ' . $pageTitle);
    $pdf->header('Student Incident, Safety & Hazard Report Log', $pageTitle,
        'Generated ' . date('M j, Y g:i A') . ' by ' . $user['full_name']);
    $pdf->paragraph(count($all) . ' report' . (count($all) === 1 ? '' : 's') . ($bits ? '  |  ' . implode('  |  ', $bits) : '  |  No filters applied'), 9.5, true, [31, 94, 58], 8);

    $cols = [['Code', 1.05], ['Title / Exact spot', 3.0], ['Location', 1.7]];
    if ($admin) $cols[] = ['Reporter', 1.5];
    array_push($cols, ['Severity', 0.8], ['Status', 1.0], ['Incident date', 1.35]);
    if ($admin) $cols[] = ['Assigned to', 1.5];

    $data = [];
    foreach ($all as $r) {
        $row = [
            ['text' => $r['report_code'], 'bold' => true],
            $r['title'] . "\n" . $r['exact_spot'],
            $r['building_name'],
        ];
        if ($admin) $row[] = $r['reporter'];
        $row[] = ['text' => $r['severity'], 'bold' => true, 'color' => pdf_sev_color($r['severity'])];
        $row[] = $r['status'];
        $row[] = fmt_dt($r['incident_datetime']);
        if ($admin) $row[] = $r['assignee'] ?: '-';
        $data[] = $row;
    }
    $pdf->table($cols, $data, 8.5);
    $pdf->download('incident_reports_' . date('Ymd_His') . ($isDocx ? '.docx' : '.pdf'));
}

require __DIR__ . '/includes/header.php';
?>
<div class="card-box mb-3">
    <div class="card-body-pad">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="severity" value="<?= e($severity) ?>">
            <input type="hidden" name="status" value="<?= e($status) ?>">
            <div class="col-lg-4 col-md-6">
                <label class="form-label small fw-semibold mb-1" for="q">Search</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" id="q" name="q" value="<?= e($search) ?>" placeholder="Title, code, spot<?= $admin ? ', reporter' : '' ?>…">
                </div>
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label small fw-semibold mb-1" for="location">Location</label>
                <select class="form-select" id="location" name="location">
                    <option value="">All locations</option>
                    <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>" <?= $locId === (int)$l['id'] ? 'selected' : '' ?>><?= e($l['building_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2 col-6">
                <label class="form-label small fw-semibold mb-1" for="from">From</label>
                <input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="col-lg-2 col-6">
                <label class="form-label small fw-semibold mb-1" for="to">To</label>
                <input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="col-lg-2 d-flex gap-2">
                <button class="btn btn-brand flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
                <?php if ($hasFilter): ?><a class="btn btn-outline-secondary" href="reports.php" title="Clear filters"><i class="bi bi-x-lg"></i></a><?php endif; ?>
            </div>
        </form>
        <hr class="my-3">
        <div class="d-flex flex-column flex-xl-row gap-3">
            <div class="pill-group">
                <span class="pill-label">Severity</span>
                <a class="pill <?= !$severity ? 'active' : '' ?>" href="<?= e(url_with(['severity' => ''])) ?>">All</a>
                <?php foreach (SEVERITIES as $s): ?>
                    <a class="pill p-<?= strtolower($s) ?> <?= $severity === $s ? 'active' : '' ?>" href="<?= e(url_with(['severity' => $s])) ?>"><?= $s ?></a>
                <?php endforeach; ?>
            </div>
            <div class="pill-group">
                <span class="pill-label">Status</span>
                <a class="pill <?= !$status ? 'active' : '' ?>" href="<?= e(url_with(['status' => ''])) ?>">All</a>
                <?php $pk = ['Reported' => 'reported', 'Assessed' => 'assessed', 'Action Taken' => 'action', 'Closed' => 'closed'];
                foreach (STATUSES as $s): ?>
                    <a class="pill p-<?= $pk[$s] ?> <?= $status === $s ? 'active' : '' ?>" href="<?= e(url_with(['status' => $s])) ?>"><?= e($s) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="card-box">
    <div class="card-head card-head-pager">
        <div class="head-count"><i class="bi bi-journal-text"></i><h2><?= $total ?> report<?= $total === 1 ? '' : 's' ?> found</h2></div>
        <?= render_pager($page, $pages, fn(int $n) => url_with(['page' => $n])) ?>
        <div class="ms-auto d-flex gap-2 no-print">
            <a class="btn btn-word btn-sm" href="<?= e(url_with(['export' => 'pdf'])) ?>" data-pdf data-pdf-label="Preparing…" title="Print as PDF"><i class="bi bi-printer"></i>Print</a>
            <a class="btn btn-word btn-word-solid btn-sm" href="<?= e(url_with(['export' => 'docx'])) ?>" data-pdf data-pdf-label="Generating…" title="Generate a Word document (.docx)"><i class="bi bi-file-earmark-word"></i>Generate</a>
            <button class="btn btn-sm btn-brand" data-bs-toggle="modal" data-bs-target="#quickReportModal"><i class="bi bi-plus-lg me-1"></i>New Report</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-modern align-middle">
            <thead>
            <tr><th>Code</th><th>Title / Spot</th><th>Location</th><?php if ($admin): ?><th>Reporter</th><?php endif; ?><th>Severity</th><th>Status</th><th>Incident Date</th><?php if ($admin): ?><th>Assigned</th><?php endif; ?><th class="text-end no-print">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $id = (int)$r['id'];
                $canMod = can_modify_report($r, $user); ?>
                <tr class="row-<?= strtolower($r['severity']) ?>">
                    <td class="code-tag"><?= e($r['report_code']) ?></td>
                    <td><div class="cell-title"><?= e($r['title']) ?></div><div class="small text-muted"><i class="bi bi-pin-map me-1"></i><?= e($r['exact_spot']) ?></div></td>
                    <td><?= e($r['building_name']) ?></td>
                    <?php if ($admin): ?><td><?= e($r['reporter']) ?></td><?php endif; ?>
                    <td><?= sev_badge($r['severity']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td class="text-nowrap"><?= e(fmt_dt($r['incident_datetime'], 'M j, Y')) ?><div class="small text-muted"><?= e(fmt_dt($r['incident_datetime'], 'g:i A')) ?></div></td>
                    <?php if ($admin): ?><td class="small"><?= $r['assignee'] ? e($r['assignee']) : '<span class="text-muted">—</span>' ?></td><?php endif; ?>
                    <td class="text-end text-nowrap no-print">
                        <button class="btn btn-xs btn-outline-primary" title="View details" data-fragment="report_detail.php?id=<?= $id ?>" data-title="Report Details"><i class="bi bi-eye"></i></button>
                        <button class="btn btn-xs btn-outline-secondary" title="Timeline" data-fragment="report_timeline.php?id=<?= $id ?>" data-title="Incident Timeline · <?= e($r['report_code']) ?>"><i class="bi bi-clock-history"></i></button>
                        <?php if ($canManage): ?>
                            <button class="btn btn-xs btn-gold" title="Assign / update status" data-fragment="report_manage_form.php?id=<?= $id ?>" data-title="Assign &amp; Update Status"><i class="bi bi-sliders"></i></button>
                        <?php endif; ?>
                        <?php if ($canMod): ?>
                            <button class="btn btn-xs btn-outline-success" title="Edit" data-fragment="report_edit_form.php?id=<?= $id ?>" data-title="Edit Report"><i class="bi bi-pencil-square"></i></button>
                            <button class="btn btn-xs btn-outline-danger" title="Delete" data-delete-url="report_actions.php" data-delete-id="<?= $id ?>"
                                    data-delete-name="<?= e($r['report_code'] . ' – ' . $r['title']) ?>" data-delete-note="The report and its full update history will be permanently removed."><i class="bi bi-trash3"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="9"><div class="empty-state"><i class="bi bi-search"></i><?= $hasFilter ? 'No reports match your filters.' : 'No reports yet.' ?></div></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($total > 0): ?>
        <div class="card-body-pad table-foot no-print">
            <div class="small text-muted">Showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $total) ?> of <?= $total ?></div>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
