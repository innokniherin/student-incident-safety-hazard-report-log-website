<?php
/**
 * Command-line password recovery. Cannot be run from a browser.
 *
 *   php reset_password.php --demo                      Restore every demo account to its documented password
 *   php reset_password.php user@example.edu NewPass1   Set one account's password (and re-activate it)
 *
 * Passwords need 8+ characters with letters and numbers.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';

$demo = [
    'admin@university.edu'                    => 'Admin@123',
    'safety@university.edu'                   => 'Admin@123',
    'maria.santos@student.university.edu'     => 'Student@123',
    'juan.reyes@student.university.edu'       => 'Student@123',
    'angela.bautista@student.university.edu'  => 'Student@123',
    'paolo.garcia@student.university.edu'     => 'Student@123',
    'kristine.mendoza@student.university.edu' => 'Student@123',
];

function reset_one(string $email, string $pass): void
{
    $errs = password_errors($pass);
    if ($errs) { fwrite(STDERR, "  $email: " . implode(' ', $errs) . "\n"); return; }
    $n = q("UPDATE users SET password_hash = ?, status = 'active' WHERE email = ?", [password_hash($pass, PASSWORD_DEFAULT), $email])->rowCount();
    echo $n ? "  reset  $email\n" : "  (no such account)  $email\n";
}

if (($argv[1] ?? '') === '--demo') {
    foreach ($demo as $email => $pass) reset_one($email, $pass);
} elseif (isset($argv[1], $argv[2])) {
    reset_one(trim($argv[1]), $argv[2]);
} else {
    fwrite(STDERR, "Usage:\n  php reset_password.php --demo\n  php reset_password.php <email> <new-password>\n");
    exit(1);
}
