<?php
/** AJAX fragment: edit form for one report (owner while "Reported", or admin). */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/forms.php';

$user = current_user();
if (!$user) fragment_fail(401, 'Your session has expired. Please log in again.');
$r = find_report((int)($_GET['id'] ?? 0));
if (!$r || !can_view_report($r, $user)) fragment_fail(404, 'Report not found or access denied.');
if (!can_modify_report($r, $user)) fragment_fail(403, 'You can only edit your own reports while they are in the "Reported" stage.');

render_report_form('ed' . $r['id'] . '_', 'update', $r, true, referer_return());
