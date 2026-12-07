<?php
/** AJAX fragment: full details of one report (with progress tracker). */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (!$user) fragment_fail(401, 'Your session has expired. Please log in again.');
$r = find_report((int)($_GET['id'] ?? 0));
if (!$r || !can_view_report($r, $user)) fragment_fail(404, 'Report not found or access denied.');
?>
<div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
    <span class="code-tag"><?= e($r['report_code']) ?></span>
    <?= sev_badge($r['severity']) ?> <?= status_badge($r['status']) ?>
</div>
<h4 class="mb-3"><?= e($r['title']) ?></h4>

<div class="card-box card-body-pad mb-3"><?= progress_tracker($r['status']) ?></div>

<dl class="row detail-grid">
    <dt class="col-sm-3">Description</dt><dd class="col-sm-9"><?= nl2br(e($r['description'])) ?></dd>
    <dt class="col-sm-3">Building / Zone</dt><dd class="col-sm-9"><?= e($r['building_name']) ?> <span class="text-muted">(<?= e($r['zone_type']) ?>)</span></dd>
    <dt class="col-sm-3">Exact Spot</dt><dd class="col-sm-9"><?= e($r['exact_spot']) ?></dd>
    <dt class="col-sm-3">Incident Date</dt><dd class="col-sm-9"><?= e(fmt_dt($r['incident_datetime'])) ?></dd>
    <dt class="col-sm-3">Reported By</dt>
    <dd class="col-sm-9"><?= e($r['reporter_name']) ?><?= $r['reporter_student_id'] ? ' · ID ' . e($r['reporter_student_id']) : '' ?>
        <div class="text-muted small"><?= e($r['reporter_email']) ?><?= $r['reporter_department'] ? ' · ' . e($r['reporter_department']) : '' ?></div></dd>
    <dt class="col-sm-3">Assigned To</dt><dd class="col-sm-9"><?= $r['assignee_name'] ? e($r['assignee_name']) : '<span class="text-muted">Not yet assigned</span>' ?></dd>
    <dt class="col-sm-3">Submitted</dt><dd class="col-sm-9"><?= e(fmt_dt($r['created_at'])) ?></dd>
    <?php if ($r['closed_at']): ?><dt class="col-sm-3">Closed</dt><dd class="col-sm-9"><?= e(fmt_dt($r['closed_at'])) ?></dd><?php endif; ?>
    <?php if ($r['evidence_ref']): ?><dt class="col-sm-3">Evidence Reference</dt><dd class="col-sm-9"><?= e($r['evidence_ref']) ?></dd><?php endif; ?>
    <?php if ($r['remarks']): ?><dt class="col-sm-3">Remarks</dt><dd class="col-sm-9"><?= nl2br(e($r['remarks'])) ?></dd><?php endif; ?>
    <?php if ($r['evidence_path']): ?>
        <dt class="col-sm-3">Photo</dt>
        <dd class="col-sm-9">
            <?php if (can_access_evidence($r, $user)): ?>
                <a href="<?= e(file_url($r['evidence_path'])) ?>" target="_blank"><img class="evidence-img" src="<?= e(file_url($r['evidence_path'])) ?>" alt="Evidence photo"></a>
                <div class="small mt-1"><a href="<?= e(file_url($r['evidence_path'], true)) ?>"><i class="bi bi-download me-1"></i>Download</a></div>
            <?php else: ?>
                <span class="text-muted"><i class="bi bi-lock me-1"></i>A photo is attached. You do not have permission to view uploaded files.</span>
            <?php endif; ?>
        </dd>
    <?php endif; ?>
</dl>

<div class="d-flex flex-wrap gap-2 justify-content-end border-top pt-3">
    <a class="btn btn-word btn-sm" href="print_report.php?id=<?= (int)$r['id'] ?>&amp;pdf=1" data-pdf data-pdf-label="Preparing…" title="Print as PDF"><i class="bi bi-printer"></i>Print</a>
            <a class="btn btn-word btn-word-solid btn-sm" href="print_report.php?id=<?= (int)$r['id'] ?>&amp;docx=1" data-pdf data-pdf-label="Generating…" title="Generate a Word document (.docx)"><i class="bi bi-file-earmark-word"></i>Generate</a>
    <button class="btn btn-outline-primary btn-sm" data-fragment="report_timeline.php?id=<?= (int)$r['id'] ?>" data-title="Incident Timeline · <?= e($r['report_code']) ?>"><i class="bi bi-clock-history me-1"></i>View Timeline</button>
</div>
