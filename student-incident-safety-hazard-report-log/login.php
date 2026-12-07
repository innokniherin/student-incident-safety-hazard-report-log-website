<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');

    $lockUntil = $_SESSION['lock_until'] ?? 0;
    if ($lockUntil > time()) {
        $error = 'Too many failed attempts. Please try again in ' . ceil(($lockUntil - time()) / 60) . ' minute(s).';
    } elseif ($email === '' || $pass === '') {
        $error = 'Please enter your email and password.';
    } else {
        $u = q('SELECT * FROM users WHERE email = ? LIMIT 1', [$email])->fetch();
        // Always run a hash check to keep timing similar for unknown emails. (The fallback is a well-formed bcrypt hash that matches nothing.)
        $hash = trim((string)($u['password_hash'] ?? '')) ?: '$2y$10$abcdefghijklmnopqrstuuWm9m5C0p3kq1o0pYk6b7s1xq2m4m1ZK';
        $ok = $u && password_verify($pass, $hash);
        if ($ok && $u['status'] !== 'active') {
            $error = 'This account has been deactivated. Please contact the administrator.';
        } elseif ($ok) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            unset($_SESSION['login_fails'], $_SESSION['lock_until']);
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            q('UPDATE users SET last_login = NOW() WHERE id = ?', [$u['id']]);
            redirect('dashboard.php');
        } else {
            $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;
            if ($_SESSION['login_fails'] >= LOGIN_MAX_ATTEMPTS) {
                $_SESSION['lock_until'] = time() + LOGIN_LOCK_SECONDS;
                $_SESSION['login_fails'] = 0;
                $error = 'Too many failed attempts. Login is locked for ' . (LOGIN_LOCK_SECONDS / 60) . ' minutes.';
            } else {
                $left = LOGIN_MAX_ATTEMPTS - $_SESSION['login_fails'];
                $error = 'Incorrect email or password. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left before a ' . (LOGIN_LOCK_SECONDS / 60) . '-minute lock.';
            }
        }
    }
}
$flashes = pull_flash();
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="assets/js/theme.js"></script>
    <script>
    /* Decide before first paint whether the intro plays (once per tab; ?intro=1 replays it). */
    (function () { var d = document.documentElement;
        try { if (/[?&]intro=1/.test(location.search)) sessionStorage.removeItem('csl-intro');
              if (sessionStorage.getItem('csl-intro') || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) d.classList.add('no-intro');
              else d.classList.add('intro-active');
        } catch (e) { d.classList.add('no-intro'); } })();
    </script>
    <noscript><style>.intro { display: none !important; } html.intro-active .auth-card { opacity: 1 !important; transform: none !important; }</style></noscript>
    <title>Login · <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth">
<div class="intro" id="intro" aria-label="Introduction">
    <div class="intro-words" aria-hidden="true"><div class="intro-word" id="introWord"></div></div>
    <div class="intro-title" role="img" aria-label="<?= e(APP_NAME) ?>">
        <div class="intro-mark"><i class="bi bi-shield-check"></i></div>
        <h1 aria-hidden="true">
            <?php foreach (preg_split('/\s+/', APP_NAME) as $i => $w): ?><span class="w"><span style="--d:<?= number_format(0.25 + $i * 0.09, 2) ?>s"><?= e($w) ?></span></span> <?php endforeach; ?>
        </h1>
        <div class="intro-rule"></div>
        <p class="intro-sub">Incident &amp; Hazard Desk</p>
        <p class="intro-tag"><?= e('Report campus hazards. Help keep everyone safe.') ?></p>
    </div>
    <button type="button" class="intro-skip" id="introSkip">Skip intro <i class="bi bi-chevron-right"></i></button>
</div>
<div class="auth-card">
    <div class="auth-head">
        <div class="brand-mark"><i class="bi bi-shield-check"></i></div>
        <h1><?= e(APP_NAME) ?></h1>
        <p>Report campus hazards. Help keep everyone safe.</p>
    </div>
    <div class="auth-body">
        <?php foreach ($flashes as $f): ?><div class="alert alert-<?= e($f['type']) ?> py-2"><?= e($f['msg']) ?></div><?php endforeach; ?>
        <?php if ($error): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?></div><?php endif; ?>

        <form method="post" class="needs-validation" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label small fw-semibold" for="email">Email</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control" id="email" name="email" required autofocus value="<?= e($email) ?>" placeholder="you@university.edu">
                    <div class="invalid-feedback">Enter a valid email address.</div>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold" for="password">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" class="form-control" id="password" name="password" required placeholder="Your password" autocomplete="current-password">
                    <button class="btn btn-outline-secondary pw-toggle" type="button" id="pwToggle" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
                    <div class="invalid-feedback">Password is required.</div>
                </div>
            </div>
            <button class="btn btn-brand w-100 py-2" type="submit"><i class="bi bi-box-arrow-in-right me-1"></i>Log In</button>
        </form>
        <p class="text-center mt-3 mb-2 small">New student? <a href="register.php">Create an account</a> · <a href="login.php?intro=1"><i class="bi bi-play-circle me-1"></i>Replay intro</a></p>
      <div class="demo-box">
            <strong>Your demo account is here!</strong><br>
            System Administrator: <code>sirtopet_26@university.edu.ph</code> / <code>Admin123@</code><br>
    </div>
</div>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/intro.js"></script>
<script>
(function () {
    var b = document.getElementById('pwToggle'), i = document.getElementById('password');
    if (!b || !i) return;
    b.addEventListener('click', function () {
        var show = i.type === 'password';
        i.type = show ? 'text' : 'password';
        b.setAttribute('aria-pressed', show ? 'true' : 'false');
        b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        b.firstElementChild.className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye');
    });
})();
</script>
</body>
</html>
