<?php
/**
 * Files: every uploaded evidence photo, with who may do what.
 *   - System Administrator: view, download, upload, replace (edit) and delete any file.
 *   - Moderator with "View uploaded files": view and download only.
 *   - Everyone else (students): no access to this page; they see their own photos inside their own reports.
 * The files themselves are always delivered by file.php, which checks access again on every request.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user  = require_perm('files.access');
$isSys = $user['role'] === ROLE_SYSADMIN;

/* ------------------------------------------------------------ POST: upload / replace / delete (System Administrator only) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$isSys) {
        flash('danger', 'Only the System Administrator can upload, replace or delete files.');
        redirect('files.php');
    }
    $action = (string)($_POST['action'] ?? '');
    $rid    = (int)($_POST['report_id'] ?? $_POST['id'] ?? 0);
    $r      = find_report($rid);

    if (!$r) {
        flash('danger', 'Report not found.');
    } elseif ($action === 'upload') {                      // add or replace the photo of a report
        [$upErr, $file] = handle_evidence_upload();
        if ($upErr) {
            flash('danger', $upErr);
        } elseif (!$file) {
            flash('warning', 'Choose a picture first.');
        } else {
            $old = $r['evidence_path'];
            q('UPDATE incident_reports SET evidence_path = ? WHERE id = ?', [$file, $r['id']]);
            delete_evidence_file($old ?: null);
            add_update((int)$r['id'], (int)$user['id'], 'Edited', null, null, 'Evidence photo ' . ($old ? 'replaced' : 'added') . ' by ' . $user['full_name'] . '.');
            flash('success', 'Photo ' . ($old ? 'replaced' : 'added') . ' for ' . $r['report_code'] . '.');
        }
    } elseif ($action === 'delete') {
        if (!$r['evidence_path']) {
            flash('warning', 'That report has no uploaded photo.');
        } else {
            q('UPDATE incident_reports SET evidence_path = NULL WHERE id = ?', [$r['id']]);
            delete_evidence_file($r['evidence_path']);
            add_update((int)$r['id'], (int)$user['id'], 'Edited', null, null, 'Evidence photo removed by ' . $user['full_name'] . '.');
            flash('success', 'Photo of ' . $r['report_code'] . ' deleted.');
        }
    } else {
        flash('danger', 'Unknown action.');
    }
    redirect(safe_return($_POST['return'] ?? '', 'files.php'));
}

/* ------------------------------------------------------------ List */
$pageTitle = 'Files';
$active    = 'files';
$search    = trim((string)($_GET['q'] ?? ''));
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 12;

$where = ['r.evidence_path IS NOT NULL'];
$p = [];
if ($search !== '') {
    $where[] = '(r.report_code LIKE ? OR r.title LIKE ? OR u.full_name LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    array_push($p, $like, $like, $like);
}
$W = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM incident_reports r JOIN users u ON u.id = r.reporter_id WHERE $W", $p)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page  = min($page, $pages);
$rows  = q("SELECT r.id, r.report_code, r.title, r.evidence_path, r.created_at, u.full_name AS reporter
            FROM incident_reports r JOIN users u ON u.id = r.reporter_id
            WHERE $W ORDER BY r.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $p)->fetchAll();

$withoutPhoto = $isSys ? q('SELECT id, report_code, title FROM incident_reports WHERE evidence_path IS NULL ORDER BY id DESC LIMIT 300')->fetchAll() : [];

function files_url(array $extra = []): string
{
    $q = array_filter(array_merge($_GET, $extra), fn($v) => $v !== '' && $v !== null);
    return 'files.php' . ($q ? '?' . http_build_query($q) : '');
}
function human_size(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
}

$inlineScript = <<<'JS'
document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-file-replace]');
    if (!b) return;
    var f = document.getElementById('fileReplaceForm');
    f.reset();
    f.querySelector('[name=report_id]').value = b.dataset.id;
    document.getElementById('fileReplaceName').textContent = b.dataset.name;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('fileReplaceModal')).show();
});
JS;
require __DIR__ . '/includes/header.php';
?>
<div class="row g-3 mb-3 align-items-start">
    <div class="col-lg-<?= $isSys ? '8' : '12' ?>">
        <div class="alert alert-info mb-0">
            <i class="bi bi-shield-lock me-1"></i>
            <?php if ($isSys): ?>
                You are the <strong>System Administrator</strong>: you can view, download, upload, replace and delete every file. Students only see the photos of their own reports, and Moderators only if you granted them “View uploaded files”.
            <?php else: ?>
                You can <strong>view and download</strong> uploaded photos because the System Administrator granted you “View uploaded files”. Uploading, replacing and deleting files is reserved for the System Administrator.
            <?php endif; ?>
        </div>
    </div>
    <?php if ($isSys): ?>
    <div class="col-lg-4">
        <form method="post" enctype="multipart/form-data" class="card-box upload-card needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <input type="hidden" name="return" value="<?= e(current_return()) ?>">
            <label class="form-label fw-semibold small mb-0" for="up_report">Upload a photo to a report</label>
            <select class="form-select form-select-sm" id="up_report" name="report_id" required>
                <option value="">Choose a report without a photo…</option>
                <?php foreach ($withoutPhoto as $w): ?><option value="<?= (int)$w['id'] ?>"><?= e($w['report_code'] . ' – ' . mb_strimwidth((string)$w['title'], 0, 40, '…')) ?></option><?php endforeach; ?>
            </select>
            <input type="file" class="form-control form-control-sm" name="evidence_file" accept="image/jpeg,image/png,image/webp,image/gif" required aria-label="Photo file">
            <button class="btn btn-brand btn-sm" type="submit"><i class="bi bi-upload me-1"></i>Upload</button>
        </form>
    </div>
    <?php endif; ?>
</div>

<div class="page-toolbar" role="toolbar" aria-label="File filters">
    <form method="get" class="input-group toolbar-search toolbar-search-wide" role="search">
        <input type="search" class="form-control" name="q" value="<?= e($search) ?>" placeholder="Report Code, Title..." aria-label="Search files">
        <button class="btn btn-glass" type="submit" aria-label="Search"><i class="bi bi-search"></i><span class="d-none d-sm-inline ms-2">Search</span></button>
    </form>
</div>

<div class="card-box">
    <div class="card-head card-head-pager">
        <div class="head-count"><i class="bi bi-folder2-open"></i><h2>Uploaded Photos (<?= $total ?>)</h2></div>
        <?php if ($pages > 1): ?><?= render_pager($page, $pages, fn(int $n) => files_url(['page' => $n])) ?><?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-modern align-middle">
            <thead><tr><th>Preview</th><th>Report</th><th>Reporter</th><th>Uploaded</th><th>File</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $f):
                $path = UPLOAD_DIR . basename((string)$f['evidence_path']);
                $exists = is_file($path); ?>
                <tr>
                    <td><?php if ($exists): ?><a href="<?= e(file_url($f['evidence_path'])) ?>" target="_blank"><img src="<?= e(file_url($f['evidence_path'])) ?>" alt="Evidence photo" style="width:3.5rem;height:2.6rem;object-fit:cover;border-radius:.4rem"></a><?php else: ?><span class="text-muted small">Missing</span><?php endif; ?></td>
                    <td><span class="code-tag"><?= e($f['report_code']) ?></span><div class="small"><?= e($f['title']) ?></div></td>
                    <td class="small"><?= e($f['reporter']) ?></td>
                    <td class="small text-nowrap"><?= e(fmt_dt($f['created_at'])) ?></td>
                    <td class="small text-nowrap"><?= e(strtoupper(pathinfo((string)$f['evidence_path'], PATHINFO_EXTENSION))) ?><?= $exists ? ' · ' . e(human_size((int)filesize($path))) : '' ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($exists): ?>
                            <a class="btn btn-xs btn-outline-primary" title="View" href="<?= e(file_url($f['evidence_path'])) ?>" target="_blank"><i class="bi bi-eye"></i></a>
                            <a class="btn btn-xs btn-outline-secondary" title="Download" href="<?= e(file_url($f['evidence_path'], true)) ?>"><i class="bi bi-download"></i></a>
                        <?php endif; ?>
                        <?php if ($isSys): ?>
                            <button class="btn btn-xs btn-outline-success" title="Replace photo" data-file-replace data-id="<?= (int)$f['id'] ?>" data-name="<?= e($f['report_code']) ?>"><i class="bi bi-arrow-repeat"></i></button>
                            <button class="btn btn-xs btn-outline-danger" title="Delete photo" data-delete-url="files.php" data-delete-id="<?= (int)$f['id'] ?>"
                                    data-delete-name="the photo of <?= e($f['report_code']) ?>" data-delete-note="The picture file is permanently removed. The report itself is kept."><i class="bi bi-trash3"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No uploaded photos<?= $search !== '' ? ' match your search' : ' yet' ?>.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($isSys): ?>
<div class="modal fade" id="fileReplaceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="fileReplaceForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <input type="hidden" name="report_id" value="">
            <input type="hidden" name="return" value="<?= e(current_return()) ?>">
            <div class="modal-header"><h5 class="modal-title">Replace photo</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="mb-2">Choose the new picture for <strong id="fileReplaceName"></strong>. The old file is removed.</p>
                <input type="file" class="form-control" name="evidence_file" accept="image/jpeg,image/png,image/webp,image/gif" required aria-label="New photo">
                <div class="form-text">JPG, PNG, WEBP or GIF, up to 3 MB.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-brand"><i class="bi bi-upload me-1"></i>Replace</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
