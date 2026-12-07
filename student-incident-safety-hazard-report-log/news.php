<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user  = require_login();
$admin = has_perm($user, 'news.manage');   // may post / edit / delete news and see drafts

/* ------------------------------------------------------------ POST: CRUD (admins only) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$admin) {
        flash('danger', 'You do not have permission to manage news.');
        redirect('news.php');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add' || $action === 'edit') {
        $id      = (int)($_POST['id'] ?? 0);
        $title   = trim((string)($_POST['title'] ?? ''));
        $cat     = (string)($_POST['category'] ?? '');
        $summary = trim((string)($_POST['summary'] ?? ''));
        $body    = trim((string)($_POST['body'] ?? ''));
        $status  = ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'published';
        $pinned  = !empty($_POST['is_pinned']) ? 1 : 0;

        $err = [];
        if (mb_strlen($title) < 5 || mb_strlen($title) > 150) $err[] = 'The title must be 5 to 150 characters.';
        if (!in_array($cat, NEWS_CATEGORIES, true)) $err[] = 'Choose a category.';
        if (mb_strlen($summary) > 255) $err[] = 'The short summary is too long (max 255 characters).';
        if (mb_strlen($body) < 10 || mb_strlen($body) > 5000) $err[] = 'The article text must be 10 to 5000 characters.';
        if ($action === 'edit' && !q('SELECT 1 FROM news WHERE id = ?', [$id])->fetch()) $err[] = 'That post no longer exists.';

        if ($err) {
            foreach ($err as $x) flash('danger', $x);
            $_SESSION['old'] = $_POST;
        } elseif ($action === 'add') {
            q('INSERT INTO news (title, category, summary, body, status, is_pinned, author_id) VALUES (?,?,?,?,?,?,?)',
              [$title, $cat, $summary ?: null, $body, $status, $pinned, $user['id']]);
            flash('success', $status === 'draft' ? 'Draft saved. It is only visible to staff who can manage news.' : 'News posted.');
        } else {
            q('UPDATE news SET title=?, category=?, summary=?, body=?, status=?, is_pinned=? WHERE id=?',
              [$title, $cat, $summary ?: null, $body, $status, $pinned, $id]);
            flash('success', 'News updated.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $n = q('DELETE FROM news WHERE id = ?', [$id])->rowCount();
        flash($n ? 'success' : 'danger', $n ? 'News deleted.' : 'Post not found.');
    }
    redirect('news.php');
}

/* ------------------------------------------------------------ Reading */
$visible = $admin ? '1=1' : "n.status = 'published'";
$baseSql = 'SELECT n.*, u.full_name AS author FROM news n LEFT JOIN users u ON u.id = n.author_id';

$viewId = (int)($_GET['id'] ?? 0);
$post = null;
if ($viewId > 0) {
    $post = q($baseSql . " WHERE n.id = ? AND $visible", [$viewId])->fetch() ?: null;
    if (!$post) {
        flash('warning', 'That news post was not found.');
        redirect('news.php');
    }
}

$catF = in_array($_GET['cat'] ?? '', NEWS_CATEGORIES, true) ? $_GET['cat'] : '';
$qF   = trim((string)($_GET['q'] ?? ''));
$items = [];
if (!$post) {
    $where = [$visible]; $params = [];
    if ($catF !== '') { $where[] = 'n.category = ?'; $params[] = $catF; }
    if ($qF !== '')   { $where[] = '(n.title LIKE ? OR n.summary LIKE ? OR n.body LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $qF) . '%'; array_push($params, $like, $like, $like); }
    $items = q($baseSql . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY n.is_pinned DESC, n.created_at DESC, n.id DESC LIMIT 60', $params)->fetchAll();
}

function news_cat_class(string $c): string
{
    return ['Announcement' => 'st-reported', 'Safety Alert' => 'sev-high', 'Advisory' => 'sev-medium', 'Update' => 'st-action'][$c] ?? 'st-closed';
}
function news_icon(string $c): string
{
    return ['Announcement' => 'bi-megaphone', 'Safety Alert' => 'bi-exclamation-triangle', 'Advisory' => 'bi-cloud-rain', 'Update' => 'bi-tools'][$c] ?? 'bi-newspaper';
}
/** Edit/delete buttons for one post (admins only). */
function news_admin_buttons(array $p): string
{
    return '<button type="button" class="btn btn-xs btn-outline-success" title="Edit" data-news-edit'
        . ' data-id="' . (int)$p['id'] . '" data-title="' . e($p['title']) . '" data-category="' . e($p['category']) . '"'
        . ' data-summary="' . e($p['summary']) . '" data-body="' . e($p['body']) . '" data-status="' . e($p['status']) . '" data-pinned="' . (int)$p['is_pinned'] . '"><i class="bi bi-pencil-square"></i></button> '
        . '<button type="button" class="btn btn-xs btn-outline-danger" title="Delete" data-delete-url="news.php" data-delete-id="' . (int)$p['id'] . '"'
        . ' data-delete-name="' . e($p['title']) . '" data-delete-note="The post is removed for everyone. This action cannot be undone."><i class="bi bi-trash3"></i></button>';
}

$pageTitle = 'News';
$active = 'news';
if ($post) $pageSubtitle = '';
require __DIR__ . '/includes/header.php';
$old = $_SESSION['old'] ?? [];
?>

<?php if ($post): ?>
    <div class="mb-3"><a href="news.php" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left me-1"></i>All news</a></div>
    <article class="card-box news-article reveal">
        <div class="card-body-pad">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <span class="badge badge-pill-soft <?= news_cat_class($post['category']) ?>"><i class="bi <?= news_icon($post['category']) ?> me-1"></i><?= e($post['category']) ?></span>
                <?php if ($post['is_pinned']): ?><span class="badge badge-pill-soft st-assessed"><i class="bi bi-pin-angle-fill me-1"></i>Pinned</span><?php endif; ?>
                <?php if ($post['status'] === 'draft'): ?><span class="badge badge-pill-soft st-closed">Draft</span><?php endif; ?>
                <?php if ($admin): ?><span class="ms-auto text-nowrap"><?= news_admin_buttons($post) ?></span><?php endif; ?>
            </div>
            <h2 class="news-title"><?= e($post['title']) ?></h2>
            <div class="text-muted small mb-3"><?= e(fmt_dt($post['created_at'], 'F j, Y')) ?> · <?= e($post['author'] ?: 'Campus Safety Office') ?></div>
            <?php if ($post['summary']): ?><p class="lead fs-6 fw-medium"><?= e($post['summary']) ?></p><?php endif; ?>
            <div class="news-body"><?= nl2br(e($post['body'])) ?></div>
        </div>
    </article>
<?php else: ?>
    <div class="card-box mb-3 reveal">
        <div class="card-body-pad news-toolbar">
            <div class="pill-group">
                <a class="pill <?= $catF === '' ? 'active' : '' ?>" href="news.php<?= $qF !== '' ? '?q=' . urlencode($qF) : '' ?>">All</a>
                <?php foreach (NEWS_CATEGORIES as $c): ?>
                    <a class="pill <?= $catF === $c ? 'active' : '' ?>" href="news.php?cat=<?= urlencode($c) ?><?= $qF !== '' ? '&amp;q=' . urlencode($qF) : '' ?>"><?= e($c) ?></a>
                <?php endforeach; ?>
            </div>
            <form class="news-search" method="get" role="search">
                <?php if ($catF !== ''): ?><input type="hidden" name="cat" value="<?= e($catF) ?>"><?php endif; ?>
                <div class="input-group search-glass">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" name="q" class="form-control" placeholder="Search news…" value="<?= e($qF) ?>" aria-label="Search news">
                    <button type="submit" class="btn btn-glass" aria-label="Search news"><i class="bi bi-search"></i><span class="d-none d-sm-inline ms-2">Search</span></button>
                </div>
            </form>
            <?php if ($admin): ?><button type="button" class="btn btn-brand btn-post-news" data-news-add><i class="bi bi-plus-lg me-2"></i>Post News</button><?php endif; ?>
        </div>
    </div>

    <?php if (!$items): ?>
        <div class="card-box"><div class="empty-state"><i class="bi bi-newspaper"></i>No news found<?= ($catF || $qF !== '') ? ' for this filter' : ' yet' ?>.</div></div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($items as $n): ?>
                <div class="col-md-6 col-xl-4">
                    <div class="card-box news-card h-100 reveal <?= $n['status'] === 'draft' ? 'is-draft' : '' ?>">
                        <div class="card-body-pad d-flex flex-column h-100">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="badge badge-pill-soft <?= news_cat_class($n['category']) ?>"><i class="bi <?= news_icon($n['category']) ?> me-1"></i><?= e($n['category']) ?></span>
                                <?php if ($n['is_pinned']): ?><span class="badge badge-pill-soft st-assessed" title="Pinned"><i class="bi bi-pin-angle-fill"></i></span><?php endif; ?>
                                <?php if ($n['status'] === 'draft'): ?><span class="badge badge-pill-soft st-closed">Draft</span><?php endif; ?>
                            </div>
                            <h3 class="news-card-title"><a href="news.php?id=<?= (int)$n['id'] ?>" class="stretched-link-soft"><?= e($n['title']) ?></a></h3>
                            <p class="text-muted small mb-3 flex-grow-1"><?= e($n['summary'] ?: mb_strimwidth((string)$n['body'], 0, 140, '…')) ?></p>
                            <div class="d-flex align-items-center gap-2 small text-muted">
                                <i class="bi bi-calendar3"></i><?= e(fmt_dt($n['created_at'], 'M j, Y')) ?>
                                <?php if ($admin): ?><span class="ms-auto text-nowrap news-actions"><?= news_admin_buttons($n) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($admin): ?>
<div class="modal fade" id="newsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" action="news.php" class="modal-content needs-validation" id="newsForm" novalidate autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="newsModalTitle"><i class="bi bi-newspaper me-2"></i>Post News</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8"><label class="form-label fw-semibold" for="nw_title">Title *</label>
                        <input class="form-control" id="nw_title" name="title" required minlength="5" maxlength="150"><div class="invalid-feedback">Enter a title (5 to 150 characters).</div></div>
                    <div class="col-md-4"><label class="form-label fw-semibold" for="nw_cat">Category *</label>
                        <select class="form-select" id="nw_cat" name="category" required>
                            <?php foreach (NEWS_CATEGORIES as $c): ?><option><?= e($c) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="col-12"><label class="form-label fw-semibold" for="nw_sum">Short summary</label>
                        <input class="form-control" id="nw_sum" name="summary" maxlength="255" placeholder="One line shown on the news card"></div>
                    <div class="col-12"><label class="form-label fw-semibold" for="nw_body">Article *</label>
                        <textarea class="form-control" id="nw_body" name="body" rows="8" required minlength="10" maxlength="5000"></textarea><div class="invalid-feedback">Write at least 10 characters.</div></div>
                    <div class="col-md-6"><label class="form-label fw-semibold" for="nw_status">Visibility</label>
                        <select class="form-select" id="nw_status" name="status"><option value="published">Published (everyone)</option><option value="draft">Draft (admins only)</option></select></div>
                    <div class="col-md-6 d-flex align-items-end"><div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="nw_pin" name="is_pinned" value="1"><label class="form-check-label" for="nw_pin">Pin to the top</label></div></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Save</button>
            </div>
        </form>
    </div>
</div>
<?php
$reopen = $old && in_array($old['action'] ?? '', ['add', 'edit'], true) ? json_encode($old, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 'null';
$inlineScript = <<<JS
(function () {
    var modalEl = document.getElementById('newsModal');
    var form = document.getElementById('newsForm');
    if (!modalEl || !form) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    function fill(d, editing) {
        form.classList.remove('was-validated');
        form.reset();
        form.querySelector('[name=action]').value = editing ? 'edit' : 'add';
        form.querySelector('[name=id]').value = d.id || '';
        form.elements.title.value = d.title || '';
        form.elements.category.value = d.category || 'Announcement';
        form.elements.summary.value = d.summary || '';
        form.elements.body.value = d.body || '';
        form.elements.status.value = d.status === 'draft' ? 'draft' : 'published';
        form.elements.is_pinned.checked = String(d.is_pinned || d.pinned) === '1';
        document.getElementById('newsModalTitle').innerHTML = '<i class="bi bi-newspaper me-2"></i>' + (editing ? 'Edit News' : 'Post News');
        modal.show();
    }
    document.addEventListener('click', function (ev) {
        var add = ev.target.closest('[data-news-add]');
        var edit = ev.target.closest('[data-news-edit]');
        if (add) fill({}, false);
        if (edit) fill({ id: edit.dataset.id, title: edit.dataset.title, category: edit.dataset.category, summary: edit.dataset.summary,
                         body: edit.dataset.body, status: edit.dataset.status, pinned: edit.dataset.pinned }, true);
    });
    var again = $reopen;   // a failed save re-opens the form with what was typed
    if (again) fill(again, again.action === 'edit');
})();
JS;
endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
