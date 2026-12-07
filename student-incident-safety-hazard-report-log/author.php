<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($user['role'] !== ROLE_SYSADMIN) {
        flash('danger', 'Only the System Administrator can change the author photo.');
    } elseif (($_POST['action'] ?? '') === 'photo_remove') {
        foreach (['jpg', 'png'] as $ext) @unlink(UPLOAD_DIR . 'author.' . $ext);
        flash('success', 'Author photo removed.');
    } elseif (($_POST['action'] ?? '') === 'photo') {
        [$upErr, $tmpName] = handle_avatar_upload('photo');
        if ($upErr) {
            flash('danger', $upErr);
        } elseif ($tmpName === null) {
            flash('warning', 'Choose a picture first.');
        } else {
            foreach (['jpg', 'png'] as $ext) @unlink(UPLOAD_DIR . 'author.' . $ext);
            rename(UPLOAD_DIR . $tmpName, UPLOAD_DIR . 'author.' . pathinfo($tmpName, PATHINFO_EXTENSION));
            flash('success', 'Author photo updated.');
        }
    }
    redirect('author.php');
}

$authorPhoto = author_photo_url();
$pageTitle = 'Author Information';
$active = 'author';
require __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card-box h-100">
            <div class="card-head"><i class="bi bi-person-lines-fill text-primary"></i><h2>Author Information</h2></div>
            <div class="card-body-pad">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="author-photo"><?php if ($authorPhoto): ?><img src="<?= e($authorPhoto) ?>" alt="Photo of <?= e(AUTHOR_NAME) ?>"><?php else: ?><?= e(strtoupper(mb_substr(AUTHOR_NAME, 0, 1))) ?><?php endif; ?></div>
                    <div><div class="h5 mb-0"><?= e(AUTHOR_NAME) ?></div><div class="text-muted"><?= e(AUTHOR_ROLE) ?></div></div>
                </div>
                <?php if ($user['role'] === ROLE_SYSADMIN): ?>
                    <form method="post" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center gap-2 mb-3 no-print">
                        <?= csrf_field() ?><input type="hidden" name="action" value="photo">
                        <input type="file" class="form-control form-control-sm" style="max-width:16rem" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" required aria-label="Author photo">
                        <button class="btn btn-brand btn-sm" type="submit"><i class="bi bi-image me-1"></i><?= $authorPhoto ? 'Replace photo' : 'Add photo' ?></button>
                        <?php if ($authorPhoto): ?><button class="btn btn-ghost btn-sm" type="submit" name="action" value="photo_remove" formnovalidate><i class="bi bi-x-circle me-1"></i>Remove</button><?php endif; ?>
                    </form>
                <?php endif; ?>
                <dl class="detail-grid mb-0">
                    <dt>Program</dt><dd><?= e(AUTHOR_COURSE) ?></dd>
                    <dt>Institution</dt><dd><?= e(AUTHOR_SCHOOL) ?></dd>
                    <dt>College</dt><dd><?= e(AUTHOR_COLLEGE) ?></dd>
                    <dt>Project</dt><dd><?= e(APP_NAME) ?></dd>
                    <dt>Year</dt><dd><?= e(date('Y')) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-box h-100">
            <div class="card-head"><i class="bi bi-telephone text-success"></i><h2>Contact Information</h2></div>
            <div class="card-body-pad">
                <div class="info-tile mb-3"><div class="ico"><i class="bi bi-envelope"></i></div><div><div class="fw-semibold">Email</div><a href="mailto:<?= e(AUTHOR_EMAIL) ?>"><?= e(AUTHOR_EMAIL) ?></a></div></div>
                <div class="info-tile mb-3"><div class="ico"><i class="bi bi-telephone"></i></div><div><div class="fw-semibold">Phone</div><?= e(AUTHOR_PHONE) ?></div></div>
                <div class="info-tile mb-3"><div class="ico"><i class="bi bi-geo-alt"></i></div><div><div class="fw-semibold">Office</div><?= e(AUTHOR_ADDRESS) ?></div></div>
                <div class="info-tile"><div class="ico"><i class="bi bi-clock"></i></div><div><div class="fw-semibold">Office Hours</div><?= e(OFFICE_HOURS) ?></div></div>
                <hr>
                <div class="alert alert-warning small mb-0"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong>Emergency?</strong> For fires, injuries or immediate danger, contact campus security or your local emergency number first, then file a report.</div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
