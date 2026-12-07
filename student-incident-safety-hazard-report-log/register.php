<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$errors = [];
$in = ['full_name' => '', 'student_id' => '', 'email' => '', 'phone' => '', 'department' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($in as $k => $_) $in[$k] = trim((string)($_POST[$k] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $conf = (string)($_POST['password_confirm'] ?? '');

    if (mb_strlen($in['full_name']) < 2 || mb_strlen($in['full_name']) > 100) $errors[] = 'Full name must be 2 to 100 characters.';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || strlen($in['email']) > 120) $errors[] = 'Enter a valid email address.';
    if ($in['student_id'] !== '' && !preg_match('/^[A-Za-z0-9\-]{3,30}$/', $in['student_id'])) $errors[] = 'Student ID may contain letters, numbers and dashes only (3 to 30).';
    if (mb_strlen($in['phone']) > 30) $errors[] = 'Phone number is too long.';
    if (mb_strlen($in['department']) > 100) $errors[] = 'Department is too long.';
    $errors = array_merge($errors, password_errors($pass));
    if ($pass !== $conf) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        if (q('SELECT 1 FROM users WHERE email = ?', [$in['email']])->fetch()) $errors[] = 'That email is already registered.';
        if ($in['student_id'] !== '' && q('SELECT 1 FROM users WHERE student_id = ?', [$in['student_id']])->fetch()) $errors[] = 'That student ID is already registered.';
    }
    if (!$errors) {
        q("INSERT INTO users (student_id, full_name, email, password_hash, role, phone, department) VALUES (?,?,?,?, 'student', ?, ?)", [
            $in['student_id'] ?: null, $in['full_name'], $in['email'], password_hash($pass, PASSWORD_DEFAULT),
            $in['phone'] ?: null, $in['department'] ?: null,
        ]);
        flash('success', 'Registration successful. You can now log in.');
        redirect('login.php');
    }
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="assets/js/theme.js"></script>
    <title>Register · <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth">
<div class="auth-card wide">
    <div class="auth-head">
        <div class="brand-mark"><i class="bi bi-person-plus"></i></div>
        <h1>Student Registration</h1>
        <p>Create an account to report incidents and track their resolution.</p>
    </div>
    <div class="auth-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger py-2"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post" class="needs-validation" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-7">
                    <label class="form-label fw-semibold" for="full_name">Full Name *</label>
                    <input class="form-control" id="full_name" name="full_name" required minlength="2" maxlength="100" value="<?= e($in['full_name']) ?>">
                    <div class="invalid-feedback">Enter your full name.</div>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold" for="student_id">Student ID</label>
                    <input class="form-control" id="student_id" name="student_id" maxlength="30" pattern="[A-Za-z0-9\-]{3,30}" value="<?= e($in['student_id']) ?>" placeholder="2024-0001">
                    <div class="invalid-feedback">Letters, numbers and dashes only.</div>
                </div>
                <div class="col-md-7">
                    <label class="form-label fw-semibold" for="email">Email *</label>
                    <input type="email" class="form-control" id="email" name="email" required maxlength="120" value="<?= e($in['email']) ?>">
                    <div class="invalid-feedback">Enter a valid email address.</div>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold" for="phone">Phone</label>
                    <input class="form-control" id="phone" name="phone" maxlength="30" value="<?= e($in['phone']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold" for="department">College / Department</label>
                    <input class="form-control" id="department" name="department" maxlength="100" value="<?= e($in['department']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="password">Password *</label>
                    <input type="password" class="form-control" id="password" name="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}">
                    <div class="invalid-feedback">At least 8 characters with letters and numbers.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="password_confirm">Confirm Password *</label>
                    <input type="password" class="form-control" id="password_confirm" name="password_confirm" required data-match="#password">
                    <div class="invalid-feedback">Passwords must match.</div>
                </div>
            </div>
            <button class="btn btn-brand w-100 py-2 mt-4" type="submit"><i class="bi bi-person-check me-1"></i>Create Account</button>
        </form>
        <p class="text-center mt-3 mb-0 small">Already registered? <a href="login.php">Log in</a></p>
    </div>
</div>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
