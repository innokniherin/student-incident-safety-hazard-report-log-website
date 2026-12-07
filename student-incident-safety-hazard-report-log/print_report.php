<?php
/** Printable single incident report (the reporter, or staff who may view all reports). */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$r = find_report((int)($_GET['id'] ?? 0));
if (!$r || !can_view_report($r, $user)) {
    http_response_code(404);
    flash('danger', 'Report not found or access denied.');
    redirect('reports.php');
}
$updates = q('SELECT u.*, usr.full_name FROM report_updates u LEFT JOIN users usr ON usr.id = u.user_id WHERE u.report_id = ? ORDER BY u.created_at, u.id', [$r['id']])->fetchAll();

/* ---- ?pdf=1 : download as PDF   |   ?docx=1 : download as a Word document ---- */
$fmt = ($_GET['pdf'] ?? '') === '1' ? 'pdf' : ((($_GET['docx'] ?? '') === '1') ? 'docx' : '');
if ($fmt !== '') {
    require_once __DIR__ . '/includes/pdf.php';
    require_once __DIR__ . '/includes/docx.php';
    $isDocx = $fmt === 'docx';
    $pdf = $isDocx ? new SimpleDocx(false, APP_NAME . ' - Incident Report ' . $r['report_code'])
                   : new SimplePdf(false, APP_NAME . ' - Incident Report ' . $r['report_code']);
    $pdf->header('Student Incident, Safety & Hazard Report Log', 'Incident Report ' . $r['report_code'],
        'Printed ' . date('M j, Y g:i A') . ' by ' . $user['full_name']);
    $pdf->paragraph($r['title'], 13, true, [20, 20, 20], 2);
    $pdf->paragraph('Severity: ' . $r['severity'] . '    |    Status: ' . $r['status'], 10, true, pdf_sev_color($r['severity']), 8);
    $pdf->keyValues([
        ['Building / Zone', $r['building_name'] . ' (' . $r['zone_type'] . ')'],
        ['Exact Spot', (string)$r['exact_spot']],
        ['Date & Time of Incident', fmt_dt($r['incident_datetime'])],
        ['Description', (string)$r['description']],
        ['Evidence Reference', ((string)$r['evidence_ref'] ?: '-') . ($r['evidence_path'] ? ' (photo attached)' : '')],
        ['Remarks', (string)($r['remarks'] ?: '-')],
        ['Reporter', $r['reporter_name'] . ($r['reporter_student_id'] ? ' - ID ' . $r['reporter_student_id'] : '') . ' - ' . $r['reporter_email']],
        ['Assigned To', (string)($r['assignee_name'] ?: 'Not assigned')],
        ['Submitted', fmt_dt($r['created_at'])],
        ['Closed', fmt_dt($r['closed_at'])],
    ]);
    if ($r['evidence_path']) {
        $file = __DIR__ . '/uploads/' . basename((string)$r['evidence_path']);
        if (is_file($file) && can_access_evidence($r, $user)) {
            $pdf->paragraph('Evidence photo', 10, true, [31, 94, 58], 3);
            $pdf->jpeg($file, 260, 200);   // JPEG only; other formats are noted as attached above
        }
    }
    $pdf->ensure(80);
    $pdf->paragraph('Resolution History', 11, true, [31, 94, 58], 4);
    $rows = [];
    foreach ($updates as $u) {
        $rows[] = [
            fmt_dt($u['created_at']),
            $u['update_type'] . ($u['update_type'] === 'Status Change' ? "\n" . $u['old_status'] . ' -> ' . $u['new_status'] : ''),
            (string)$u['comment'],
            (string)($u['full_name'] ?? '-'),
        ];
    }
    $pdf->table([['Date / Time', 1.4], ['Action', 1.4], ['Details', 3.4], ['By', 1.5]], $rows, 8.5);
    if ($isDocx) {
        $pdf->signatures('Reported by', 'Safety Officer / Administrator');
    } else {
        $pdf->ensure(70);
        $pdf->y += 40;
        $half = $pdf->contentWidth() / 2;
        $pdf->line($pdf->margin + 20, $pdf->y, $pdf->margin + $half - 20, $pdf->y, [90, 90, 90], 0.6);
        $pdf->line($pdf->margin + $half + 20, $pdf->y, $pdf->margin + 2 * $half - 20, $pdf->y, [90, 90, 90], 0.6);
        $pdf->textLine($pdf->margin + 20, $pdf->y + 4, 'Reported by', 8.5, false, [90, 90, 90]);
        $pdf->textLine($pdf->margin + $half + 20, $pdf->y + 4, 'Safety Officer / Administrator', 8.5, false, [90, 90, 90]);
    }
    $pdf->download('incident_report_' . $r['report_code'] . ($isDocx ? '.docx' : '.pdf'));
}
?>
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Incident Report <?= e($r['report_code']) ?></title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="app" style="background:#e9ebf0">
<div class="no-print text-center py-3">
    <a class="btn btn-word" href="print_report.php?id=<?= (int)$r['id'] ?>&amp;pdf=1" data-pdf data-pdf-label="Preparing…"><i class="bi bi-printer"></i>Print</a>
    <a class="btn btn-word btn-word-solid" href="print_report.php?id=<?= (int)$r['id'] ?>&amp;docx=1" data-pdf data-pdf-label="Generating…"><i class="bi bi-file-earmark-word"></i>Generate</a>
    <button class="btn btn-word" data-print><i class="bi bi-window"></i>Browser print</button>
    <a class="btn btn-outline-secondary" href="javascript:window.close()">Close</a>
</div>
<div class="print-sheet shadow-sm mb-4">
    <div class="print-head d-flex justify-content-between align-items-start">
        <div>
            <div class="text-uppercase small text-muted fw-bold">Student Incident, Safety &amp; Hazard Report Log</div>
            <h1 class="mb-0">Incident Report</h1>
            <div class="code-tag fs-6"><?= e($r['report_code']) ?></div>
        </div>
        <div class="text-end small text-muted">Printed <?= e(date('M j, Y g:i A')) ?><br>by <?= e($user['full_name']) ?></div>
    </div>

    <h2 class="h5"><?= e($r['title']) ?></h2>
    <div class="mb-3"><?= sev_badge($r['severity']) ?> <?= status_badge($r['status']) ?></div>
    <div class="mb-4"><?= progress_tracker($r['status']) ?></div>

    <table class="table table-bordered table-sm">
        <tbody>
        <tr><th style="width:28%">Building / Zone</th><td><?= e($r['building_name']) ?> (<?= e($r['zone_type']) ?>)</td></tr>
        <tr><th>Exact Spot</th><td><?= e($r['exact_spot']) ?></td></tr>
        <tr><th>Date &amp; Time of Incident</th><td><?= e(fmt_dt($r['incident_datetime'])) ?></td></tr>
        <tr><th>Description</th><td><?= nl2br(e($r['description'])) ?></td></tr>
        <tr><th>Evidence Reference</th><td><?= e($r['evidence_ref'] ?: '—') ?><?= $r['evidence_path'] ? ' (photo attached)' : '' ?></td></tr>
        <tr><th>Remarks</th><td><?= e($r['remarks'] ?: '—') ?></td></tr>
        <tr><th>Reporter</th><td><?= e($r['reporter_name']) ?><?= $r['reporter_student_id'] ? ' · ID ' . e($r['reporter_student_id']) : '' ?> · <?= e($r['reporter_email']) ?></td></tr>
        <tr><th>Assigned To</th><td><?= e($r['assignee_name'] ?: 'Not assigned') ?></td></tr>
        <tr><th>Submitted</th><td><?= e(fmt_dt($r['created_at'])) ?></td></tr>
        <tr><th>Closed</th><td><?= e(fmt_dt($r['closed_at'])) ?></td></tr>
        </tbody>
    </table>
    <?php if ($r['evidence_path'] && can_access_evidence($r, $user)): ?><p><img src="<?= e(file_url($r['evidence_path'])) ?>" class="evidence-img" alt="Evidence photo"></p><?php endif; ?>

    <h3 class="h6 text-uppercase text-muted mt-4">Resolution History</h3>
    <table class="table table-bordered table-sm">
        <thead><tr><th>Date / Time</th><th>Action</th><th>Details</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($updates as $u): ?>
            <tr>
                <td class="text-nowrap small"><?= e(fmt_dt($u['created_at'])) ?></td>
                <td class="small"><?= e($u['update_type']) ?><?= $u['update_type'] === 'Status Change' ? '<br>' . e($u['old_status']) . ' → ' . e($u['new_status']) : '' ?></td>
                <td class="small"><?= e($u['comment']) ?></td>
                <td class="small"><?= e($u['full_name'] ?? '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="row mt-5 pt-3 small text-center">
        <div class="col-6"><div class="border-top pt-1 mx-4">Reported by</div></div>
        <div class="col-6"><div class="border-top pt-1 mx-4">Safety Officer / Administrator</div></div>
    </div>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>
