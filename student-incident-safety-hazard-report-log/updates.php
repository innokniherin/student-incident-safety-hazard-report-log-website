<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$admin = has_perm($user, 'reports.view');          // may see every report's updates (students: their own only)
$canManage = has_perm($user, 'reports.manage');   // may post status / assignment updates
$canModerate = has_perm($user, 'updates.manage'); // may delete comments

/* Admin may remove a comment entry (status/assignment history is kept as an audit trail). */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        require_perm('updates.manage');
        $u = q('SELECT id, update_type FROM report_updates WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
        if (!$u) {
            flash('danger', 'Update not found.');
        } elseif ($u['update_type'] !== 'Comment') {
            flash('warning', 'Only comments can be deleted. Status changes and assignments are kept as a permanent audit trail.');
        } else {
            q('DELETE FROM report_updates WHERE id = ?', [$u['id']]);
            flash('success', 'Comment deleted.');
        }
    }
    redirect(safe_return($_POST['return'] ?? '', 'updates.php'));
}

$pageTitle = 'Report Updates';
$active = 'updates';

/* ----- Reports available in the "post update" form ----- */
$repSql = 'SELECT r.id, r.report_code, r.title, r.status, r.assigned_to FROM incident_reports r' . ($admin ? '' : ' WHERE r.reporter_id = ?') . ' ORDER BY r.id DESC';
$myReports = q($repSql, $admin ? [] : [$user['id']])->fetchAll();
$admins = $canManage ? assignable_staff() : [];

/* ----- Feed filters ----- */
$fReport = (int)($_GET['report'] ?? 0);
$types = ['Submitted', 'Status Change', 'Assignment', 'Comment', 'Edited'];
$fType = in_array($_GET['type'] ?? '', $types, true) ? $_GET['type'] : '';
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$where = ['1=1']; $p = [];
if (!$admin) { $where[] = 'r.reporter_id = ?'; $p[] = $user['id']; }
if ($fReport) { $where[] = 'u.report_id = ?'; $p[] = $fReport; }
if ($fType)   { $where[] = 'u.update_type = ?'; $p[] = $fType; }
if ($search !== '') {
    $where[] = '(u.comment LIKE ? OR r.title LIKE ? OR r.report_code LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';
    array_push($p, $like, $like, $like);
}
$W = implode(' AND ', $where);
$from = 'FROM report_updates u JOIN incident_reports r ON r.id = u.report_id LEFT JOIN users usr ON usr.id = u.user_id';
$total = (int)q("SELECT COUNT(*) $from WHERE $W", $p)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$feed = q("SELECT u.*, r.report_code, r.title, r.severity, usr.full_name, usr.role, usr.avatar_path $from WHERE $W ORDER BY u.created_at DESC, u.id DESC LIMIT $perPage OFFSET $offset", $p)->fetchAll();

function upd_url(array $over = []): string
{
    $q = array_filter(array_merge($_GET, $over), fn($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0');
    return 'updates.php' . ($q ? '?' . http_build_query($q) : '');
}
$typeIcon = ['Submitted' => 'bi-flag', 'Status Change' => 'bi-arrow-right-circle', 'Assignment' => 'bi-person-check', 'Comment' => 'bi-chat-left-text', 'Edited' => 'bi-pencil'];

$reportMeta = [];
foreach ($myReports as $r) $reportMeta[$r['id']] = ['status' => $r['status'], 'assigned' => (int)$r['assigned_to']];
$inlineScript = 'window.REPORT_META = ' . json_encode($reportMeta, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";\n" . <<<'JS'
(function () {
    var sel = document.getElementById('up_report');
    if (!sel) return;
    var st = document.getElementById('up_status'), asg = document.getElementById('up_assign');
    sel.addEventListener('change', function () {
        var m = window.REPORT_META[sel.value];
        if (!m) return;
        if (st) st.value = m.status;
        if (asg) asg.value = String(m.assigned || 0);
    });
    if (sel.value) sel.dispatchEvent(new Event('change'));
})();
JS;

require __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
    <div class="col-xl-4 order-xl-1">
        <div class="card-box updates-form-card">
            <div class="card-head"><i class="bi bi-pencil-square text-primary"></i><h2><?= $canManage ? 'Post an Update' : 'Add a Comment' ?></h2></div>
            <div class="card-body-pad">
                <?php if (!$myReports): ?>
                    <div class="empty-state py-3"><i class="bi bi-inbox"></i>You have no reports to update yet.</div>
                <?php else: ?>
                <form method="post" action="report_actions.php" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $canManage ? 'manage' : 'comment' ?>">
                    <input type="hidden" name="return" value="<?= e(current_return()) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="up_report">Report *</label>
                        <select class="form-select" id="up_report" name="id" required>
                            <option value="">Select a report…</option>
                            <?php foreach ($myReports as $r): ?>
                                <option value="<?= (int)$r['id'] ?>" <?= $fReport === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['report_code'] . ' · ' . mb_strimwidth($r['title'], 0, 40, '…') . ' [' . $r['status'] . ']') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Please choose a report.</div>
                    </div>
                    <?php if ($canManage): ?>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold" for="up_status">New Status</label>
                                <select class="form-select" id="up_status" name="status" required>
                                    <?php foreach (STATUSES as $s): ?><option><?= e($s) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold" for="up_assign">Assign To</label>
                                <select class="form-select" id="up_assign" name="assigned_to">
                                    <option value="0">— Unassigned —</option>
                                    <?php foreach ($admins as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['full_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="up_comment"><?= $canManage ? 'Comment / Action Taken' : 'Comment *' ?></label>
                        <textarea class="form-control" id="up_comment" name="comment" rows="4" maxlength="1000" <?= $canManage ? '' : 'required minlength="2"' ?>
                                  placeholder="<?= $canManage ? 'Describe the assessment or action taken.' : 'Add more information for the safety team.' ?>"></textarea>
                        <div class="invalid-feedback">Please write a short comment.</div>
                    </div>
                    <button class="btn btn-brand w-100" type="submit"><i class="bi bi-send me-1"></i><?= $canManage ? 'Save Update' : 'Post Comment' ?></button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-8 order-xl-2">
        <div class="card-box mb-3">
            <div class="card-body-pad">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold mb-1" for="fq">Search</label>
                        <input type="search" class="form-control" id="fq" name="q" value="<?= e($search) ?>" placeholder="Comment, title or code…">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1" for="ftype">Type</label>
                        <select class="form-select" id="ftype" name="type">
                            <option value="">All types</option>
                            <?php foreach ($types as $t): ?><option <?= $fType === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($fReport): ?><input type="hidden" name="report" value="<?= $fReport ?>"><?php endif; ?>
                    <div class="col-md-3 d-flex gap-2">
                        <button class="btn btn-brand flex-fill" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
                        <?php if ($search || $fType || $fReport): ?><a href="updates.php" class="btn btn-outline-secondary" title="Clear"><i class="bi bi-x-lg"></i></a><?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card-box">
            <div class="card-head card-head-pager feed-head">
                <div class="head-count"><i class="bi bi-arrow-repeat"></i><h2>Update Feed (<?= $total ?>)</h2></div>
                <?php if ($pages > 1): ?><?= render_pager($page, $pages, fn(int $n) => upd_url(['page' => $n])) ?><?php endif; ?>
            </div>
            <div class="card-body-pad">
                <ul class="timeline">
                    <?php foreach ($feed as $u):
                        $cls = ['Submitted' => 't-submitted', 'Status Change' => 't-status', 'Assignment' => 't-assignment'][$u['update_type']] ?? 't-comment'; ?>
                        <li class="<?= $cls ?>">
                            <div class="t-head">
                                <i class="bi <?= $typeIcon[$u['update_type']] ?? 'bi-dot' ?>"></i><?= e($u['update_type']) ?>
                                <?php if ($u['update_type'] === 'Status Change'): ?><?= status_badge($u['old_status']) ?> <i class="bi bi-arrow-right small"></i> <?= status_badge($u['new_status']) ?><?php endif; ?>
                                <span class="ms-auto">
                                    <button class="btn btn-xs btn-timeline" data-fragment="report_timeline.php?id=<?= (int)$u['report_id'] ?>" data-title="Incident Timeline · <?= e($u['report_code']) ?>"><i class="bi bi-clock-history"></i> Timeline</button>
                                    <?php if ($canModerate && $u['update_type'] === 'Comment'): ?>
                                        <button class="btn btn-xs btn-timeline is-danger ms-1" title="Delete comment" aria-label="Delete comment" data-delete-url="updates.php" data-delete-id="<?= (int)$u['id'] ?>" data-delete-name="this comment" data-delete-note="Only the comment is removed."><i class="bi bi-trash3"></i></button>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="t-meta">
                                <?= avatar_html(['avatar_path' => $u['avatar_path'] ?? ''], initials_of((string)($u['full_name'] ?? '?')), '') ?>
                                <span class="t-meta-text">
                                    <span class="code-tag"><?= e($u['report_code']) ?></span> · <?= e($u['title']) ?> ·
                                    <?= e(fmt_dt($u['created_at'])) ?> · <?= e($u['full_name'] ?? 'Removed user') ?><?= e(role_suffix($u['role'])) ?>
                                </span>
                            </div>
                            <?php if ($u['comment']): ?><div class="t-text"><?= nl2br(e($u['comment'])) ?></div><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$feed): ?><li class="text-muted">No updates match your filters.</li><?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
