<?php
/** AJAX fragment: one campus location with the reports assigned to it. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (!$user) fragment_fail(401, 'Your session has expired. Please log in again.');
$l = q('SELECT * FROM campus_locations WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
if (!$l) fragment_fail(404, 'Location not found.');
$admin = has_perm($user, 'reports.view');

$sql = 'SELECT r.id, r.report_code, r.title, r.severity, r.status, r.exact_spot, r.incident_datetime FROM incident_reports r WHERE r.location_id = ?';
$p = [$l['id']];
if (!$admin) { $sql .= ' AND r.reporter_id = ?'; $p[] = $user['id']; }
$reports = q($sql . ' ORDER BY r.incident_datetime DESC LIMIT 100', $p)->fetchAll();
?>
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <dl class="detail-grid mb-0">
            <dt>Zone Type</dt><dd><?= e($l['zone_type']) ?> · <?= $l['status'] === 'active' ? 'Active' : 'Inactive' ?></dd>
            <dt>Description</dt><dd><?= $l['description'] ? nl2br(e($l['description'])) : '<span class="text-muted">—</span>' ?></dd>
        </dl>
    </div>
    <div class="col-md-6">
        <dl class="detail-grid mb-0">
            <dt>Known Exact Spots</dt>
            <dd><?php foreach (array_filter(array_map('trim', explode(',', (string)$l['exact_spots']))) as $s): ?><span class="spot-chip"><?= e($s) ?></span><?php endforeach; ?>
                <?php if (!$l['exact_spots']): ?><span class="text-muted">—</span><?php endif; ?></dd>
        </dl>
    </div>
</div>

<h6 class="text-uppercase text-muted small fw-bold">Reports at this location (<?= count($reports) ?>)<?= $admin ? '' : ' · yours only' ?></h6>
<div class="table-responsive border rounded">
    <table class="table table-modern table-sm align-middle mb-0">
        <thead><tr><th>Code</th><th>Title</th><th>Exact Spot</th><th>Severity</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
        <?php foreach ($reports as $r): ?>
            <tr class="row-<?= strtolower($r['severity']) ?>">
                <td class="code-tag"><?= e($r['report_code']) ?></td>
                <td class="cell-title"><?= e($r['title']) ?></td>
                <td><?= e($r['exact_spot']) ?></td>
                <td><?= sev_badge($r['severity']) ?></td>
                <td><?= status_badge($r['status']) ?></td>
                <td class="text-nowrap"><?= e(fmt_dt($r['incident_datetime'], 'M j, Y')) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$reports): ?><tr><td colspan="6"><div class="empty-state py-4"><i class="bi bi-check2-circle"></i>No reports for this location.</div></td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
