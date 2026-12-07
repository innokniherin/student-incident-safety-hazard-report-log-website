<?php
/** AJAX fragment: incident timeline (history of updates) for one report. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (!$user) fragment_fail(401, 'Your session has expired. Please log in again.');
$r = find_report((int)($_GET['id'] ?? 0));
if (!$r || !can_view_report($r, $user)) fragment_fail(404, 'Report not found or access denied.');

$updates = q('SELECT u.*, usr.full_name, usr.role FROM report_updates u LEFT JOIN users usr ON usr.id = u.user_id
              WHERE u.report_id = ? ORDER BY u.created_at ASC, u.id ASC', [$r['id']])->fetchAll();
$typeIcon = ['Submitted' => 'bi-flag', 'Status Change' => 'bi-arrow-right-circle', 'Assignment' => 'bi-person-check', 'Comment' => 'bi-chat-left-text', 'Edited' => 'bi-pencil'];
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-2">
    <strong><?= e($r['title']) ?></strong> <?= sev_badge($r['severity']) ?> <?= status_badge($r['status']) ?>
</div>
<div class="text-muted small mb-3"><?= e($r['building_name']) ?> · <?= e($r['exact_spot']) ?></div>

<div class="card-box card-body-pad mb-4"><?= progress_tracker($r['status']) ?></div>

<h6 class="text-uppercase text-muted small fw-bold mb-3">History of Updates (<?= count($updates) ?>)</h6>
<ul class="timeline">
    <?php foreach ($updates as $u):
        $cls = ['Submitted' => 't-submitted', 'Status Change' => 't-status', 'Assignment' => 't-assignment', 'Comment' => 't-comment', 'Edited' => 't-comment'][$u['update_type']] ?? ''; ?>
        <li class="<?= $cls ?>">
            <div class="t-head">
                <i class="bi <?= $typeIcon[$u['update_type']] ?? 'bi-dot' ?>"></i>
                <?= e($u['update_type']) ?>
                <?php if ($u['update_type'] === 'Status Change'): ?>
                    <?= status_badge($u['old_status']) ?> <i class="bi bi-arrow-right small"></i> <?= status_badge($u['new_status']) ?>
                <?php endif; ?>
            </div>
            <div class="t-meta"><i class="bi bi-calendar3 me-1"></i><?= e(fmt_dt($u['created_at'])) ?> · <i class="bi bi-person me-1"></i><?= e($u['full_name'] ?? 'Removed user') ?><?= e(role_suffix($u['role'])) ?></div>
            <?php if ($u['comment']): ?><div class="t-text"><?= nl2br(e($u['comment'])) ?></div><?php endif; ?>
        </li>
    <?php endforeach; ?>
    <?php if (!$updates): ?><li class="text-muted">No history recorded yet.</li><?php endif; ?>
</ul>
<div class="text-end border-top pt-3"><a class="btn btn-word btn-sm" href="print_report.php?id=<?= (int)$r['id'] ?>&amp;pdf=1" data-pdf data-pdf-label="Preparing…" title="Print as PDF"><i class="bi bi-printer"></i>Print</a>
            <a class="btn btn-word btn-word-solid btn-sm" href="print_report.php?id=<?= (int)$r['id'] ?>&amp;docx=1" data-pdf data-pdf-label="Generating…" title="Generate a Word document (.docx)"><i class="bi bi-file-earmark-word"></i>Generate</a></div>
