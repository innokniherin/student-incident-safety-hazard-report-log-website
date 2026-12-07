<?php
/** AJAX fragment (needs "Assess & manage reports"): assign a report, change its status and add a comment. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (!$user) fragment_fail(401, 'Your session has expired. Please log in again.');
if (!has_perm($user, 'reports.manage')) fragment_fail(403, 'You do not have permission to manage reports.');
$r = find_report((int)($_GET['id'] ?? 0));
if (!$r) fragment_fail(404, 'Report not found.');
$admins = assignable_staff();
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-1">
    <span class="code-tag"><?= e($r['report_code']) ?></span> <strong><?= e($r['title']) ?></strong>
</div>
<div class="d-flex gap-2 align-items-center mb-3"><?= sev_badge($r['severity']) ?> <?= status_badge($r['status']) ?></div>
<div class="card-box card-body-pad mb-3"><?= progress_tracker($r['status']) ?></div>

<form method="post" action="report_actions.php" class="needs-validation" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="manage">
    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <input type="hidden" name="return" value="<?= e(referer_return()) ?>">
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="mg_status<?= (int)$r['id'] ?>">Status</label>
            <select class="form-select" id="mg_status<?= (int)$r['id'] ?>" name="status" required>
                <?php foreach (STATUSES as $s): ?><option <?= $r['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="mg_asg<?= (int)$r['id'] ?>">Assign To</label>
            <select class="form-select" id="mg_asg<?= (int)$r['id'] ?>" name="assigned_to">
                <option value="0">— Unassigned —</option>
                <?php foreach ($admins as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)$r['assigned_to'] === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['full_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <label class="form-label fw-semibold" for="mg_c<?= (int)$r['id'] ?>">Comment / Action Taken</label>
            <textarea class="form-control" id="mg_c<?= (int)$r['id'] ?>" name="comment" rows="3" maxlength="1000" placeholder="Describe the assessment, action taken or any note for the reporter."></textarea>
            <div class="form-text">Saved in the incident timeline together with the change.</div>
        </div>
    </div>
    <div class="d-flex justify-content-end gap-2 mt-3">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-brand"><i class="bi bi-check2-circle me-1"></i>Save Update</button>
    </div>
</form>
