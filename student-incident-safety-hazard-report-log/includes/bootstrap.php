<?php
/**
 * Shared bootstrap: session, database connection, security and helper functions.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/schema_extra.php';
require_once __DIR__ . '/pager.php';

date_default_timezone_set(APP_TIMEZONE);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_name('INCIDENTLOGSESS');
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
// Signed-in pages must never be served from the browser cache (so Back after logout cannot show them).
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

const SEVERITIES = ['Low', 'Medium', 'High'];
const STATUSES   = ['Reported', 'Assessed', 'Action Taken', 'Closed'];
/* ---------------------------------------------------------------- Roles & permissions (RBAC)
 * sysadmin  : System Administrator - full control of everything (implicit access to every permission).
 * moderator : limited access - only the permissions the System Administrator ticked for that account.
 * student   : student features only (submit and follow their own reports, read news, locations, about...).
 */
const ROLE_SYSADMIN  = 'sysadmin';
const ROLE_MODERATOR = 'moderator';
const ROLE_STUDENT   = 'student';
const ROLE_LABELS = [ROLE_SYSADMIN => 'System Administrator', ROLE_MODERATOR => 'Moderator', ROLE_STUDENT => 'Student'];

/** Permissions a System Administrator can grant to a Moderator: key => [label, description]. */
const PERMISSIONS = [
    'reports.view'     => ['View all reports',        'See every report on campus, the dashboard analytics and report details.'],
    'reports.manage'   => ['Assess & manage reports', 'Assign reports, change their status and post updates or comments on any report.'],
    'reports.edit'     => ['Edit / delete reports',   'Edit or delete any report, whatever its stage.'],
    'locations.manage' => ['Manage locations',        'Add, edit and delete campus locations.'],
    'news.manage'      => ['Manage news',             'Post, edit, pin and delete news and see drafts.'],
    'logs.view'        => ['View logs & history',     'Open the activity log and complete incident history for all reports, and export them.'],
    'updates.manage'   => ['Moderate comments',       'Delete comments from the Report Updates feed.'],
    'files.access'     => ['View uploaded files',     'View and download the evidence photos attached to any report.'],
];
/** Permissions that only make sense together with "View all reports". */
const PERMISSIONS_NEED_VIEW = ['reports.manage', 'reports.edit', 'logs.view', 'updates.manage', 'files.access'];

const ZONE_TYPES = ['Academic Building', 'Administrative', 'Laboratory', 'Library', 'Dormitory',
                    'Cafeteria', 'Sports & Recreation', 'Outdoor / Grounds', 'Parking', 'Other'];

/* ------------------------------------------------------------------ DB */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '" . date('P') . "'");
            ensure_schema($pdo);
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<!doctype html><meta charset="utf-8"><title>Database error</title>'
               . '<body style="font-family:sans-serif;max-width:640px;margin:60px auto">'
               . '<h2>Cannot connect to the database</h2>'
               . '<p>Check the credentials in <code>config/config.php</code> and make sure you imported '
               . '<code>database/schema.sql</code> (see README.md).</p></body>';
            exit;
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ------------------------------------------------------------- Helpers */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Relative URL of the current page including its query string (used for "return to" fields). */
function current_return(): string
{
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    return basename($_SERVER['PHP_SELF']) . ($qs !== '' ? '?' . $qs : '');
}

/** Same, but derived from the Referer header (for AJAX fragments rendered inside another page). */
function referer_return(): string
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $p = $ref ? parse_url($ref) : false;
    if (!$p || empty($p['path'])) {
        return 'reports.php';
    }
    return basename($p['path']) . (!empty($p['query']) ? '?' . $p['query'] : '');
}

/** Only allow redirects to local page URLs like "reports.php?severity=High". */
function safe_return($v, string $default = 'reports.php'): string
{
    $v = is_string($v) ? $v : '';
    return preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_=&%.\-+:\[\]]*)?$/', $v) ? $v : $default;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function pull_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function old(string $key, $default = '')
{
    return $_SESSION['old'][$key] ?? $default;
}

function fmt_dt(?string $d, string $f = 'M j, Y g:i A'): string
{
    return $d ? date($f, strtotime($d)) : '—';
}

/* ---------------------------------------------------------------- CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['csrf_token'] ?? '';
    $s = $_SESSION['csrf'] ?? '';
    // Both tokens must be present and non-empty (hash_equals('', '') would otherwise pass).
    if (!is_string($t) || $t === '' || $s === '' || !hash_equals($s, $t)) {
        http_response_code(419);
        flash('danger', 'Your session expired or the form was invalid. Please try again.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'dashboard.php');
    }
}

/* ---------------------------------------------------------------- Auth */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $st = q('SELECT id, student_id, full_name, email, role, permissions, phone, department, avatar_path, status FROM users WHERE id = ?', [$_SESSION['uid']]);
            $u = $st->fetch();
            if ($u && $u['status'] === 'active') {
                $user = $u;
            } else {
                unset($_SESSION['uid']);
            }
        }
    }
    return $user;
}

function is_sysadmin(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === ROLE_SYSADMIN;
}

/** System Administrator or Moderator. */
function is_staff(): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], [ROLE_SYSADMIN, ROLE_MODERATOR], true);
}

function role_label(string $role): string
{
    return ROLE_LABELS[$role] ?? ucfirst($role);
}

/** "a,b,c" -> ['a','b','c'] (only known permission keys). */
function perm_list(?string $csv): array
{
    $out = [];
    foreach (explode(',', (string)$csv) as $k) {
        $k = trim($k);
        if (isset(PERMISSIONS[$k])) {
            $out[$k] = $k;
        }
    }
    return array_values($out);
}

/** Whitelist + dependency rule + stable order, ready to store. @param mixed $input array of permission keys from a form */
function sanitize_perms($input): string
{
    $picked = [];
    foreach ((array)$input as $k) {
        if (is_string($k) && isset(PERMISSIONS[$k])) {
            $picked[$k] = true;
        }
    }
    foreach (PERMISSIONS_NEED_VIEW as $k) {
        if (isset($picked[$k])) {
            $picked['reports.view'] = true;
        }
    }
    $ordered = array_values(array_filter(array_keys(PERMISSIONS), fn($k) => isset($picked[$k])));
    return implode(',', $ordered);
}

/** Does this user hold a permission? System Administrators hold all of them; Moderators only what they were given. */
function has_perm(?array $u, string $perm): bool
{
    if (!$u) {
        return false;
    }
    if ($u['role'] === ROLE_SYSADMIN) {
        return true;
    }
    return $u['role'] === ROLE_MODERATOR && in_array($perm, perm_list($u['permissions'] ?? ''), true);
}

/** " (Moderator)" / " (System Admin)" tag shown next to staff names in feeds and logs; empty for students. */
function role_suffix(?string $role): string
{
    return $role === ROLE_SYSADMIN ? ' (System Admin)' : ($role === ROLE_MODERATOR ? ' (Moderator)' : '');
}

function can(string $perm): bool
{
    return has_perm(current_user(), $perm);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

/** Page / POST guard: System Administrator only. */
function require_sysadmin(): array
{
    $u = require_login();
    if ($u['role'] !== ROLE_SYSADMIN) {
        flash('danger', 'Access denied. This area is only for the System Administrator.');
        redirect('dashboard.php');
    }
    return $u;
}

/** Page / POST guard: needs one specific permission (System Administrators always pass). */
function require_perm(string $perm): array
{
    $u = require_login();
    if (!has_perm($u, $perm)) {
        flash('danger', 'Access denied. You do not have permission to do that.');
        redirect('dashboard.php');
    }
    return $u;
}

/** Fragment endpoints (AJAX) answer with a short HTML message instead of redirecting. */
function fragment_fail(int $code, string $msg): never
{
    http_response_code($code);
    echo '<div class="alert alert-danger m-3">' . e($msg) . '</div>';
    exit;
}

/* ------------------------------------------------------ Report helpers */
function can_view_report(array $r, array $u): bool
{
    return has_perm($u, 'reports.view') || (int)$r['reporter_id'] === (int)$u['id'];
}

/** Owners may edit/delete their own report only while it is still "Reported"; staff need "Edit / delete reports". */
function can_modify_report(array $r, array $u): bool
{
    if (has_perm($u, 'reports.edit')) {
        return true;
    }
    return (int)$r['reporter_id'] === (int)$u['id'] && $r['status'] === 'Reported';
}

/**
 * Who may open an uploaded file (used by file.php and for showing photo links).
 * Evidence photo: its reporter, a System Administrator, or a Moderator holding "View uploaded files".
 */
function can_access_evidence(array $r, array $u): bool
{
    return (int)$r['reporter_id'] === (int)$u['id'] || has_perm($u, 'files.access');
}

/** URL of an uploaded file; every file is served through file.php so access is always checked. */
function file_url(string $name, bool $download = false): string
{
    return 'file.php?f=' . rawurlencode($name) . ($download ? '&dl=1' : '');
}

function find_report(int $id): ?array
{
    $st = q('SELECT r.*, l.building_name, l.zone_type, u.full_name AS reporter_name, u.email AS reporter_email,
                    u.student_id AS reporter_student_id, u.department AS reporter_department, u.phone AS reporter_phone,
                    a.full_name AS assignee_name
             FROM incident_reports r
             JOIN campus_locations l ON l.id = r.location_id
             JOIN users u ON u.id = r.reporter_id
             LEFT JOIN users a ON a.id = r.assigned_to
             WHERE r.id = ?', [$id]);
    return $st->fetch() ?: null;
}

function add_update(int $reportId, ?int $userId, string $type, ?string $old, ?string $new, ?string $comment): void
{
    q('INSERT INTO report_updates (report_id, user_id, update_type, old_status, new_status, comment) VALUES (?,?,?,?,?,?)',
      [$reportId, $userId, $type, $old, $new, $comment !== null && $comment !== '' ? $comment : null]);
}

function active_locations(): array
{
    return q("SELECT id, building_name, zone_type, exact_spots FROM campus_locations WHERE status='active' ORDER BY building_name")->fetchAll();
}

/** Staff who can be given a report to work on: System Administrators and Moderators who may manage reports. */
function assignable_staff(): array
{
    return q("SELECT id, full_name FROM users WHERE status='active'
              AND (role = 'sysadmin' OR (role = 'moderator' AND FIND_IN_SET('reports.manage', permissions) > 0))
              ORDER BY full_name")->fetchAll();
}

/* ---------------------------------------------------- Badge rendering */
function sev_badge(string $s): string
{
    $cls = ['Low' => 'sev-low', 'Medium' => 'sev-medium', 'High' => 'sev-high'][$s] ?? 'bg-secondary';
    $ico = ['Low' => 'bi-arrow-down-circle-fill', 'Medium' => 'bi-dash-circle-fill', 'High' => 'bi-exclamation-triangle-fill'][$s] ?? 'bi-circle';
    return '<span class="badge badge-pill-soft ' . $cls . '"><i class="bi ' . $ico . ' me-1"></i>' . e($s) . '</span>';
}

function status_badge(string $s): string
{
    $cls = ['Reported' => 'st-reported', 'Assessed' => 'st-assessed', 'Action Taken' => 'st-action', 'Closed' => 'st-closed'][$s] ?? 'bg-secondary';
    return '<span class="badge badge-pill-soft ' . $cls . '">' . e($s) . '</span>';
}

/** Four-step visual progress tracker. */
function progress_tracker(string $status): string
{
    $current = array_search($status, STATUSES, true);
    $icons   = ['bi-flag-fill', 'bi-clipboard2-check-fill', 'bi-tools', 'bi-lock-fill'];
    $h = '<ol class="tracker">';
    foreach (STATUSES as $i => $s) {
        $cls = $i < $current ? 'done' : ($i === $current ? 'current' : '');
        $h .= '<li class="' . $cls . '"><span class="dot"><i class="bi ' . ($i < $current ? 'bi-check-lg' : $icons[$i]) . '"></i></span><span class="lbl">' . e($s) . '</span></li>';
    }
    return $h . '</ol>';
}

/* --------------------------------------------------------- Validation */
/** Shared password rule (register, profile and user management). */
function password_errors(string $p): array
{
    $e = [];
    if (strlen($p) < 8) $e[] = 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) $e[] = 'Password must contain letters and numbers.';
    return $e;
}

/**
 * Validate report form input. Returns [errors, cleanData].
 */
function validate_report(array $in): array
{
    $err = [];
    $d = [
        'title'             => trim((string)($in['title'] ?? '')),
        'description'       => trim((string)($in['description'] ?? '')),
        'severity'          => (string)($in['severity'] ?? ''),
        'location_id'       => (int)($in['location_id'] ?? 0),
        'exact_spot'        => trim((string)($in['exact_spot'] ?? '')),
        'incident_datetime' => trim((string)($in['incident_datetime'] ?? '')),
        'evidence_ref'      => trim((string)($in['evidence_ref'] ?? '')),
        'remarks'           => trim((string)($in['remarks'] ?? '')),
    ];
    $len = fn(string $s) => mb_strlen($s);

    if ($len($d['title']) < 5 || $len($d['title']) > 150) $err[] = 'Title must be 5 to 150 characters.';
    if ($len($d['description']) < 10 || $len($d['description']) > 3000) $err[] = 'Description must be 10 to 3000 characters.';
    if (!in_array($d['severity'], SEVERITIES, true)) $err[] = 'Please choose a valid severity level.';
    if ($d['location_id'] <= 0 || !q('SELECT 1 FROM campus_locations WHERE id = ?', [$d['location_id']])->fetch()) $err[] = 'Please choose a valid building or campus zone.';
    if ($len($d['exact_spot']) < 2 || $len($d['exact_spot']) > 150) $err[] = 'Exact location/spot must be 2 to 150 characters.';

    $ts = strtotime(str_replace('T', ' ', $d['incident_datetime']));
    if ($ts === false || $d['incident_datetime'] === '') {
        $err[] = 'Please enter a valid date and time of the incident.';
    } elseif ($ts > time() + 300) {
        $err[] = 'Date and time of the incident cannot be in the future.';
    } else {
        $d['incident_datetime'] = date('Y-m-d H:i:s', $ts);
    }
    if ($len($d['evidence_ref']) > 255) $err[] = 'Evidence reference is too long (max 255 characters).';
    if ($len($d['remarks']) > 1000) $err[] = 'Additional remarks are too long (max 1000 characters).';

    return [$err, $d];
}

/**
 * Handle an optional evidence photo upload. Returns [error|null, storedFileName|null].
 */
function handle_evidence_upload(string $field = 'evidence_file'): array
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['The photo could not be uploaded (error code ' . (int)$f['error'] . ').', null];
    }
    if ($f['size'] > UPLOAD_MAX_BYTES) {
        return ['The photo is larger than 3 MB.', null];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime]) || @getimagesize($f['tmp_name']) === false) {
        return ['Only JPG, PNG, WEBP or GIF images are allowed.', null];
    }
    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0755, true);
    }
    $name = 'ev_' . bin2hex(random_bytes(10)) . '.' . UPLOAD_TYPES[$mime];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) {
        return ['The photo could not be saved on the server.', null];
    }
    return [null, $name];
}

function delete_evidence_file(?string $name): void
{
    if ($name && preg_match('/^ev_[a-f0-9]+\.(jpg|png|webp|gif)$/', $name)) {
        @unlink(UPLOAD_DIR . $name);
    }
}

/** Assign the human-friendly report code once the row id is known. */
function set_report_code(int $id): void
{
    q('UPDATE incident_reports SET report_code = ? WHERE id = ?', [sprintf('IR-%d-%04d', (int)date('Y'), $id), $id]);
}

/* ------------------------------------------------------ Profile pictures */
/** Avatar circle: the uploaded picture if there is one, otherwise the initials. */
function avatar_html(array $u, string $initials, string $style = ''): string
{
    $f = (string)($u['avatar_path'] ?? '');
    $st = $style !== '' ? ' style="' . e($style) . '"' : '';
    if ($f !== '' && preg_match('/^av_[a-f0-9]+\.(jpg|png)$/', $f) && is_file(UPLOAD_DIR . $f)) {
        return '<span class="avatar has-img"' . $st . '><img src="' . e(file_url($f)) . '" alt=""></span>';
    }
    return '<span class="avatar"' . $st . '>' . e($initials) . '</span>';
}

function initials_of(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    return strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
}

/**
 * Optional profile picture upload: validated, centre-cropped to a 256x256 square (when GD is available)
 * and stored as av_<random>.jpg|png. Returns [error|null, storedFileName|null].
 */
function handle_avatar_upload(string $field = 'avatar'): array
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['The picture could not be uploaded (error code ' . (int)$f['error'] . ').', null];
    }
    if ($f['size'] > UPLOAD_MAX_BYTES) {
        return ['The picture is larger than 3 MB.', null];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime]) || @getimagesize($f['tmp_name']) === false) {
        return ['Only JPG, PNG, WEBP or GIF images are allowed.', null];
    }
    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0755, true);
    }
    $base = 'av_' . bin2hex(random_bytes(10));

    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
        if ($src !== false) {
            $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
            $dst = imagecreatetruecolor(256, 256);
            $keepAlpha = $mime !== 'image/jpeg';
            if ($keepAlpha) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            }
            imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 256, 256, $side, $side);
            $name = $base . ($keepAlpha ? '.png' : '.jpg');
            $ok = $keepAlpha ? imagepng($dst, UPLOAD_DIR . $name, 6) : imagejpeg($dst, UPLOAD_DIR . $name, 88);
            imagedestroy($src); imagedestroy($dst);
            return $ok ? [null, $name] : ['The picture could not be saved on the server.', null];
        }
    }
    // No GD: keep the file as uploaded (only JPG/PNG are displayed).
    if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
        return ['This server can only accept JPG or PNG pictures.', null];
    }
    $name = $base . '.' . UPLOAD_TYPES[$mime];
    return move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name) ? [null, $name] : ['The picture could not be saved on the server.', null];
}

function delete_avatar_file(?string $name): void
{
    if ($name && preg_match('/^av_[a-f0-9]+\.(jpg|png)$/', $name)) {
        @unlink(UPLOAD_DIR . $name);
    }
}

/** Public URL of the author's photo (uploads/author.jpg|png), or null when none has been added yet. */
function author_photo_url(): ?string
{
    foreach (['jpg', 'png'] as $ext) {
        $f = UPLOAD_DIR . 'author.' . $ext;
        if (is_file($f)) {
            return file_url('author.' . $ext) . '&v=' . filemtime($f);
        }
    }
    return null;
}
