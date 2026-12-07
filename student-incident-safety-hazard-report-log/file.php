<?php
/**
 * Authenticated delivery of uploaded files (nothing in uploads/ is reachable by URL).
 *   file.php?f=<name>[&dl=1]
 * - Evidence photos (ev_*): the reporter, a System Administrator, or a Moderator with "View uploaded files".
 * - Profile pictures (av_*) and the author photo (author.*): any signed-in user (they appear across the app).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

function file_deny(int $code, string $msg): never
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $msg;
    exit;
}

$user = current_user();
if (!$user) {
    file_deny(401, 'Please sign in to view this file.');
}

$name = (string)($_GET['f'] ?? '');
if (!preg_match('/^(?:(ev|av)_[a-f0-9]{8,64}|author)\.(jpg|jpeg|png|webp|gif)$/', $name, $m)) {
    file_deny(404, 'File not found.');
}
$path = UPLOAD_DIR . $name;
if (!is_file($path)) {
    file_deny(404, 'File not found.');
}

if (($m[1] ?? '') === 'ev') {
    $r = q('SELECT id, reporter_id FROM incident_reports WHERE evidence_path = ? LIMIT 1', [$name])->fetch();
    if (!$r) {
        file_deny(404, 'File not found.');
    }
    if (!can_access_evidence($r, $user)) {
        file_deny(403, 'You do not have access to this file.');
    }
}

$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
$ext = strtolower($m[2]);
$download = !empty($_GET['dl']);

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($path);
exit;
