<?php
/**
 * POST handler for incident report actions:
 *   create | update | delete | manage (needs "Assess & manage reports": status/assignee/comment) | comment
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('reports.php');
}
csrf_check();

$action = (string)($_POST['action'] ?? '');
$return = safe_return($_POST['return'] ?? '', 'reports.php');
$uid    = (int)$user['id'];

function load_report_or_fail(int $id, array $user, string $return): array
{
    $r = find_report($id);
    if (!$r || !can_view_report($r, $user)) {
        flash('danger', 'Report not found or you do not have access to it.');
        redirect($return);
    }
    return $r;
}

switch ($action) {

    /* ------------------------------------------------------------ CREATE */
    case 'create':
        [$errors, $d] = validate_report($_POST);
        [$upErr, $file] = handle_evidence_upload();
        if ($upErr) $errors[] = $upErr;

        if ($errors) {
            delete_evidence_file($file);
            $_SESSION['old'] = $_POST;
            foreach ($errors as $er) flash('danger', $er);
            redirect('submit_report.php');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q('INSERT INTO incident_reports (title, description, severity, status, location_id, exact_spot, incident_datetime, evidence_ref, evidence_path, remarks, reporter_id)
               VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                $d['title'], $d['description'], $d['severity'], 'Reported', $d['location_id'], $d['exact_spot'], $d['incident_datetime'],
                $d['evidence_ref'] ?: null, $file, $d['remarks'] ?: null, $uid,
            ]);
            $id = (int)$pdo->lastInsertId();
            set_report_code($id);
            add_update($id, $uid, 'Submitted', null, 'Reported', 'Report submitted by ' . $user['full_name'] . '.');
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            delete_evidence_file($file);
            flash('danger', 'The report could not be saved. Please try again.');
            redirect('submit_report.php');
        }
        flash('success', 'Report submitted successfully. Reference: ' . sprintf('IR-%d-%04d', (int)date('Y'), $id) . '.');
        redirect($return === 'submit_report.php' ? 'reports.php' : $return);

    /* ------------------------------------------------------------ UPDATE */
    case 'update':
        $r = load_report_or_fail((int)($_POST['id'] ?? 0), $user, $return);
        if (!can_modify_report($r, $user)) {
            flash('danger', 'You can only edit your own reports while they are still in the "Reported" stage.');
            redirect($return);
        }
        [$errors, $d] = validate_report($_POST);
        [$upErr, $file] = handle_evidence_upload();
        if ($upErr) $errors[] = $upErr;
        if ($errors) {
            delete_evidence_file($file);
            foreach ($errors as $er) flash('danger', $er);
            redirect($return);
        }
        $labels = ['title' => 'title', 'description' => 'description', 'severity' => 'severity', 'location_id' => 'building/zone',
                   'exact_spot' => 'exact spot', 'incident_datetime' => 'incident date/time', 'evidence_ref' => 'evidence reference', 'remarks' => 'remarks'];
        $changed = [];
        foreach ($labels as $k => $label) {
            if ((string)($r[$k] ?? '') !== (string)($d[$k] ?? '')) $changed[] = $label;
        }
        if ($file) $changed[] = 'photo';

        $newPath = $file ?: $r['evidence_path'];
        q('UPDATE incident_reports SET title=?, description=?, severity=?, location_id=?, exact_spot=?, incident_datetime=?, evidence_ref=?, evidence_path=?, remarks=? WHERE id=?', [
            $d['title'], $d['description'], $d['severity'], $d['location_id'], $d['exact_spot'], $d['incident_datetime'],
            $d['evidence_ref'] ?: null, $newPath, $d['remarks'] ?: null, $r['id'],
        ]);
        if ($file) delete_evidence_file($r['evidence_path']);
        if ($changed) {
            add_update((int)$r['id'], $uid, 'Edited', null, null, 'Report details edited by ' . $user['full_name'] . ' (' . implode(', ', $changed) . ').');
        }
        flash('success', $changed ? 'Report updated successfully.' : 'No changes were made.');
        redirect($return);

    /* ------------------------------------------------------------ DELETE */
    case 'delete':
        $r = load_report_or_fail((int)($_POST['id'] ?? 0), $user, $return);
        if (!can_modify_report($r, $user)) {
            flash('danger', 'You can only delete your own reports while they are still in the "Reported" stage.');
            redirect($return);
        }
        delete_evidence_file($r['evidence_path']);
        q('DELETE FROM incident_reports WHERE id = ?', [$r['id']]);
        flash('success', 'Report ' . $r['report_code'] . ' was deleted.');
        redirect($return);

    /* ------------------------------------------- MANAGE (staff workflow) */
    case 'manage':
        require_perm('reports.manage');
        $r = find_report((int)($_POST['id'] ?? 0));
        if (!$r) {
            flash('danger', 'Report not found.');
            redirect($return);
        }
        $newStatus = (string)($_POST['status'] ?? '');
        $assignTo  = (int)($_POST['assigned_to'] ?? 0);
        $comment   = trim((string)($_POST['comment'] ?? ''));
        if (!in_array($newStatus, STATUSES, true)) {
            flash('danger', 'Please choose a valid status.');
            redirect($return);
        }
        if (mb_strlen($comment) > 1000) {
            flash('danger', 'The comment is too long (max 1000 characters).');
            redirect($return);
        }
        $assignee = null;
        if ($assignTo > 0) {
            $assignee = q("SELECT id, full_name FROM users WHERE id = ? AND status = 'active'
                                 AND (role = 'sysadmin' OR (role = 'moderator' AND FIND_IN_SET('reports.manage', permissions) > 0))", [$assignTo])->fetch();
            if (!$assignee) {
                flash('danger', 'The selected assignee is not a staff member who can manage reports.');
                redirect($return);
            }
        }
        $statusChanged = $newStatus !== $r['status'];
        $assignChanged = (int)($r['assigned_to'] ?? 0) !== (int)($assignee['id'] ?? 0);
        if (!$statusChanged && !$assignChanged && $comment === '') {
            flash('info', 'Nothing to update: no change in status, assignee or comment.');
            redirect($return);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($assignChanged) {
                q('UPDATE incident_reports SET assigned_to = ? WHERE id = ?', [$assignee['id'] ?? null, $r['id']]);
                add_update((int)$r['id'], $uid, 'Assignment', null, null,
                    $assignee ? 'Assigned to ' . $assignee['full_name'] . '.' : 'Assignment removed.');
            }
            if ($statusChanged) {
                q('UPDATE incident_reports SET status = ?, closed_at = ? WHERE id = ?',
                  [$newStatus, $newStatus === 'Closed' ? date('Y-m-d H:i:s') : null, $r['id']]);
                add_update((int)$r['id'], $uid, 'Status Change', $r['status'], $newStatus, $comment);
            } elseif ($comment !== '') {
                add_update((int)$r['id'], $uid, 'Comment', null, null, $comment);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('danger', 'The update could not be saved. Please try again.');
            redirect($return);
        }
        flash('success', 'Report ' . $r['report_code'] . ' updated' . ($statusChanged ? ' — status is now "' . $newStatus . '"' : '') . '.');
        redirect($return);

    /* ----------------------------------------------------------- COMMENT */
    case 'comment':
        $r = load_report_or_fail((int)($_POST['id'] ?? 0), $user, $return);
        $comment = trim((string)($_POST['comment'] ?? ''));
        if (mb_strlen($comment) < 2 || mb_strlen($comment) > 1000) {
            flash('danger', 'Comment must be 2 to 1000 characters.');
            redirect($return);
        }
        add_update((int)$r['id'], $uid, 'Comment', null, null, $comment);
        flash('success', 'Comment added to ' . $r['report_code'] . '.');
        redirect($return);

    default:
        flash('danger', 'Unknown action.');
        redirect($return);
}
