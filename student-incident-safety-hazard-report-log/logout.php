<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

/*
 * Secure logout + outro.
 * 1. The session is terminated on the server FIRST (data cleared, cookie expired, session destroyed) - before any
 *    HTML is sent - so nothing about the account survives, even if the visitor closes the tab during the animation.
 * 2. Only then is the goodbye screen shown, and it forwards to the login page when the animation completes.
 */
$wasAdmin = false;
$roleName  = '';
$name     = '';
try {
    $u = current_user();
    $name     = $u ? (string)$u['full_name'] : '';
    $wasAdmin = $u !== null && $u['role'] !== ROLE_STUDENT;
    $roleName = $u ? role_label($u['role']) : '';
} catch (Throwable $e) { /* name and role are cosmetic */ }

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $c = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $c['path'],
        'domain'   => $c['domain'],
        'secure'   => $c['secure'],
        'httponly' => $c['httponly'],
        'samesite' => 'Lax',
    ]);
}
session_destroy();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$delay = 3800; // ms the outro stays on screen
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="<?= (int)ceil($delay / 1000) + 2 ?>;url=login.php">
    <title>Signed out · <?= e(APP_SHORT) ?></title>
    <script src="assets/js/theme.js"></script>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="app logout-body">
<main class="logout-stage" role="status" aria-live="polite">
    <div class="logout-orb" aria-hidden="true"></div>
    <div class="logout-card">
        <div class="logout-mark" aria-hidden="true">
            <svg viewBox="0 0 96 96" width="96" height="96">
                <circle class="lm-ring" cx="48" cy="48" r="42" fill="none" stroke-width="4" stroke-linecap="round"/>
                <path class="lm-check" d="M30 49l13 13 24-27" fill="none" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <span class="logout-role"><i class="bi <?= $wasAdmin ? 'bi-shield-lock' : 'bi-person-check' ?> me-1"></i><?= $wasAdmin ? e($roleName) . ' session ended' : 'Session ended' ?></span>
        <h1 class="logout-title">Thank you for using our system.</h1>
        <p class="logout-msg">You have successfully logged out!</p>
        <?php if ($name !== ''): ?><p class="logout-name">See you soon, <?= e($name) ?>.</p><?php endif; ?>
        <div class="logout-bar" aria-hidden="true"><span style="animation-duration: <?= $delay ?>ms"></span></div>
        <a class="logout-skip" href="login.php">Return to login <i class="bi bi-arrow-right ms-1"></i></a>
    </div>
</main>
<script>
(function () {
    // The server session is already gone; this just forwards to the login page after the animation.
    var go = function () { location.replace('login.php'); };
    var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    setTimeout(go, reduce ? 1800 : <?= $delay ?>);
})();
</script>
</body>
</html>
