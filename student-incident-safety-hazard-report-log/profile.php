<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'profile') {
        $name  = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $dept  = trim((string)($_POST['department'] ?? ''));
        $err = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $err[] = 'Full name must be 2 to 100 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) $err[] = 'Enter a valid email address.';
        if (mb_strlen($phone) > 30 || mb_strlen($dept) > 100) $err[] = 'Phone or department is too long.';
        if (!$err && q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $user['id']])->fetch()) $err[] = 'That email is already used by another account.';
        if ($err) {
            foreach ($err as $x) flash('danger', $x);
        } else {
            q('UPDATE users SET full_name=?, email=?, phone=?, department=? WHERE id=?', [$name, $email, $phone ?: null, $dept ?: null, $user['id']]);
            flash('success', 'Profile updated.');
        }
    } elseif ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $con = (string)($_POST['confirm_password'] ?? '');
        $hash = q('SELECT password_hash FROM users WHERE id = ?', [$user['id']])->fetchColumn();
        $err = [];
        if (!password_verify($cur, (string)$hash)) $err[] = 'Your current password is incorrect.';
        $err = array_merge($err, password_errors($new));
        if ($new !== $con) $err[] = 'The new passwords do not match.';
        if ($err) {
            foreach ($err as $x) flash('danger', $x);
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('success', 'Password changed successfully.');
        }
    } elseif ($action === 'avatar') {
        [$upErr, $newFile] = handle_avatar_upload('avatar');
        if ($upErr) {
            flash('danger', $upErr);
        } elseif ($newFile === null) {
            flash('warning', 'Choose a picture first.');
        } else {
            $oldFile = q('SELECT avatar_path FROM users WHERE id = ?', [$user['id']])->fetchColumn();
            q('UPDATE users SET avatar_path = ? WHERE id = ?', [$newFile, $user['id']]);
            delete_avatar_file($oldFile ?: null);
            flash('success', 'Profile picture updated.');
        }
    } elseif ($action === 'avatar_remove') {
        $oldFile = q('SELECT avatar_path FROM users WHERE id = ?', [$user['id']])->fetchColumn();
        q('UPDATE users SET avatar_path = NULL WHERE id = ?', [$user['id']]);
        delete_avatar_file($oldFile ?: null);
        flash('success', 'Profile picture removed.');
    } elseif ($action === 'delete_account') {
        $hash = q('SELECT password_hash, avatar_path FROM users WHERE id = ?', [$user['id']])->fetch();
        $lastAdmin = $user['role'] === ROLE_SYSADMIN
            && (int)q("SELECT COUNT(*) FROM users WHERE role = 'sysadmin' AND status = 'active' AND id <> ?", [$user['id']])->fetchColumn() === 0;
        if (!password_verify((string)($_POST['confirm_pw'] ?? ''), (string)($hash['password_hash'] ?? ''))) {
            flash('danger', 'Your password is incorrect, so the account was not deleted.');
        } elseif ($lastAdmin) {
            flash('danger', 'You are the only active System Administrator. Create or activate another System Administrator first.');
        } else {
            $reports = (int)q('SELECT COUNT(*) FROM incident_reports WHERE reporter_id = ?', [$user['id']])->fetchColumn();
            if ($reports > 0) {
                // Reports are safety records, so they are kept; the account itself is closed.
                q("UPDATE users SET status = 'inactive' WHERE id = ?", [$user['id']]);
                $msg = 'Your account has been closed. Your ' . $reports . ' report(s) were kept for the safety record.';
            } else {
                q('DELETE FROM users WHERE id = ?', [$user['id']]);
                delete_avatar_file($hash['avatar_path'] ?: null);
                $msg = 'Your account has been deleted.';
            }
            $_SESSION = [];
            session_regenerate_id(true);
            flash('success', $msg);
            redirect('login.php');
        }
    }
    redirect('profile.php');
}

$pageTitle = 'My Profile';
$active = '';
$me = q('SELECT * FROM users WHERE id = ?', [$user['id']])->fetch();
$myCount = (int)q('SELECT COUNT(*) FROM incident_reports WHERE reporter_id = ?', [$user['id']])->fetchColumn();
require __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card-box mb-3">
            <div class="card-head"><i class="bi bi-person-circle text-primary"></i><h2>Profile Picture</h2></div>
            <div class="card-body-pad">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <?= avatar_html($me, initials_of((string)$me['full_name']), 'width:6.5rem;height:6.5rem;font-size:2rem;border-width:2px') ?>
                    <div class="flex-grow-1">
                        <form method="post" enctype="multipart/form-data" class="needs-validation" novalidate>
                            <?= csrf_field() ?><input type="hidden" name="action" value="avatar">
                            <label class="form-label fw-semibold small" for="pf_avatar">Upload a new picture</label>
                            <div class="input-group input-group-sm">
                                <input type="file" class="form-control" id="pf_avatar" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required>
                                <button class="btn btn-brand" type="submit"><i class="bi bi-upload me-1"></i>Upload</button>
                            </div>
                            <div class="form-text">JPG, PNG, WEBP or GIF, up to 3 MB. It is cropped to a square.</div>
                        </form>
                        <?php if (!empty($me['avatar_path'])): ?>
                            <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="avatar_remove">
                                <button class="btn btn-xs btn-outline-danger" type="submit"><i class="bi bi-x-circle me-1"></i>Remove picture</button></form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-box">
            <div class="card-head"><i class="bi bi-person-gear text-primary"></i><h2>Profile Information</h2></div>
            <div class="card-body-pad">
                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label fw-semibold" for="pf_name">Full Name *</label>
                            <input class="form-control" id="pf_name" name="full_name" required minlength="2" maxlength="100" value="<?= e($me['full_name']) ?>"><div class="invalid-feedback">Enter your full name.</div></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Student ID</label>
                            <input class="form-control" value="<?= e($me['student_id'] ?: '—') ?>" disabled></div>
                        <div class="col-md-8"><label class="form-label fw-semibold" for="pf_email">Email *</label>
                            <input type="email" class="form-control" id="pf_email" name="email" required maxlength="120" value="<?= e($me['email']) ?>"><div class="invalid-feedback">Enter a valid email.</div></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="pf_phone">Phone</label>
                            <input class="form-control" id="pf_phone" name="phone" maxlength="30" value="<?= e($me['phone']) ?>"></div>
                        <div class="col-12"><label class="form-label fw-semibold" for="pf_dept">College / Department</label>
                            <input class="form-control" id="pf_dept" name="department" maxlength="100" value="<?= e($me['department']) ?>"></div>
                    </div>
                    <button class="btn btn-brand mt-3" type="submit"><i class="bi bi-save me-1"></i>Save Profile</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card-box mb-3">
            <div class="card-head"><i class="bi bi-key text-warning"></i><h2>Change Password</h2></div>
            <div class="card-body-pad">
                <form method="post" class="needs-validation" novalidate autocomplete="off">
                    <?= csrf_field() ?><input type="hidden" name="action" value="password">
                    <div class="mb-3"><label class="form-label fw-semibold" for="pw_cur">Current Password</label>
                        <input type="password" class="form-control" id="pw_cur" name="current_password" required autocomplete="current-password"><div class="invalid-feedback">Required.</div></div>
                    <div class="mb-3"><label class="form-label fw-semibold" for="pw_new">New Password</label>
                        <input type="password" class="form-control" id="pw_new" name="new_password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" autocomplete="new-password"><div class="invalid-feedback">At least 8 characters with letters and numbers.</div></div>
                    <div class="mb-3"><label class="form-label fw-semibold" for="pw_con">Confirm New Password</label>
                        <input type="password" class="form-control" id="pw_con" name="confirm_password" required data-match="#pw_new" autocomplete="new-password"><div class="invalid-feedback">Passwords must match.</div></div>
                    <button class="btn btn-brand" type="submit"><i class="bi bi-shield-lock me-1"></i>Update Password</button>
                </form>
            </div>
        </div>
        <div class="card-box mb-3"><div class="card-body-pad small">
            <div><strong>Role:</strong> <?= e(role_label($me['role'])) ?></div>
            <div><strong>Member since:</strong> <?= e(fmt_dt($me['created_at'], 'M j, Y')) ?></div>
            <div><strong>Reports submitted:</strong> <?= $myCount ?></div>
        </div></div>
        <div class="card-box">
            <div class="card-head"><i class="bi bi-exclamation-octagon text-danger"></i><h2>Delete My Account</h2></div>
            <div class="card-body-pad">
                <p class="small text-muted">This logs you out and removes your account. If you have submitted reports they are kept for the safety record and your account is closed instead.</p>
                <button class="btn btn-outline-danger btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#deleteAccountModal"><i class="bi bi-person-x me-1"></i>Delete my account</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="deleteAccountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content needs-validation" novalidate autocomplete="off">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_account">
            <div class="modal-header"><h5 class="modal-title text-danger"><i class="bi bi-person-x me-2"></i>Delete your account?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="small">Type your password to confirm. You will be logged out right away.</p>
                <input type="password" class="form-control" name="confirm_pw" required autocomplete="current-password" placeholder="Your password">
                <div class="invalid-feedback">Enter your password.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete my account</button></div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
