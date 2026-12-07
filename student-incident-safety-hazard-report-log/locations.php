<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$admin = has_perm($user, 'locations.manage');   // may add / edit / delete locations (everyone can read them)

/* ------------------------------------------------------------ POST: CRUD */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('locations.manage');
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add' || $action === 'edit') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim((string)($_POST['building_name'] ?? ''));
        $zone   = (string)($_POST['zone_type'] ?? '');
        $status = (string)($_POST['status'] ?? 'active');
        $desc   = trim((string)($_POST['description'] ?? ''));
        // Normalise the spot list: split on commas/new lines, trim, dedupe.
        $spots = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\r\n]+/', (string)($_POST['exact_spots'] ?? ''))))));
        $spotStr = implode(', ', $spots);

        $err = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $err[] = 'Building / zone name must be 2 to 100 characters.';
        if (!in_array($zone, ZONE_TYPES, true)) $err[] = 'Please choose a valid zone type.';
        if (!in_array($status, ['active', 'inactive'], true)) $err[] = 'Invalid status.';
        if (mb_strlen($spotStr) > 1000) $err[] = 'The list of exact spots is too long (max 1000 characters).';
        if (mb_strlen($desc) > 1000) $err[] = 'Description is too long (max 1000 characters).';
        if (!$err) {
            $dup = q('SELECT id FROM campus_locations WHERE building_name = ? AND id <> ?', [$name, $id])->fetch();
            if ($dup) $err[] = 'A location with that name already exists.';
        }
        if ($action === 'edit' && !q('SELECT 1 FROM campus_locations WHERE id = ?', [$id])->fetch()) $err[] = 'Location not found.';

        if ($err) {
            foreach ($err as $e1) flash('danger', $e1);
        } elseif ($action === 'add') {
            q('INSERT INTO campus_locations (building_name, zone_type, exact_spots, description, status) VALUES (?,?,?,?,?)',
              [$name, $zone, $spotStr ?: null, $desc ?: null, $status]);
            flash('success', 'Location "' . $name . '" added.');
        } else {
            q('UPDATE campus_locations SET building_name=?, zone_type=?, exact_spots=?, description=?, status=? WHERE id=?',
              [$name, $zone, $spotStr ?: null, $desc ?: null, $status, $id]);
            flash('success', 'Location "' . $name . '" updated.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $loc = q('SELECT building_name FROM campus_locations WHERE id = ?', [$id])->fetch();
        if (!$loc) {
            flash('danger', 'Location not found.');
        } else {
            $n = (int)q('SELECT COUNT(*) FROM incident_reports WHERE location_id = ?', [$id])->fetchColumn();
            if ($n > 0) {
                flash('warning', '"' . $loc['building_name'] . '" has ' . $n . ' report(s) and cannot be deleted. Mark it as inactive instead.');
            } else {
                q('DELETE FROM campus_locations WHERE id = ?', [$id]);
                flash('success', 'Location "' . $loc['building_name'] . '" deleted.');
            }
        }
    }
    redirect('locations.php');
}

/* ------------------------------------------------------------- Listing */
$pageTitle = 'Campus Locations';
$active = 'locations';
$locs = q("SELECT l.*, COUNT(r.id) total_reports,
                  SUM(r.status <> 'Closed') open_reports,
                  SUM(r.severity = 'High' AND r.status <> 'Closed') open_high
           FROM campus_locations l LEFT JOIN incident_reports r ON r.location_id = l.id
           GROUP BY l.id ORDER BY l.building_name")->fetchAll();

$inlineScript = <<<'JS'
(function () {
    var modalEl = document.getElementById('locModal');
    if (!modalEl) return;
    var form = document.getElementById('locForm');
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-loc-edit], [data-loc-add]');
        if (!b) return;
        var editing = b.hasAttribute('data-loc-edit');
        form.classList.remove('was-validated');
        form.reset();
        form.querySelector('[name=action]').value = editing ? 'edit' : 'add';
        document.getElementById('locModalTitle').textContent = editing ? 'Edit Location' : 'Add Campus Location';
        form.querySelector('[name=id]').value = editing ? b.dataset.id : '';
        if (editing) {
            form.building_name.value = b.dataset.name;
            form.zone_type.value = b.dataset.zone;
            form.exact_spots.value = b.dataset.spots;
            form.description.value = b.dataset.desc;
            form.status.value = b.dataset.status;
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
})();
JS;

require __DIR__ . '/includes/header.php';
?>
<div class="card-box">
    <div class="card-head">
        <i class="bi bi-geo-alt text-danger"></i><h2>Buildings &amp; Campus Zones (<?= count($locs) ?>)</h2>
        <div class="ms-auto d-flex gap-2 align-items-center">
            <div class="input-group input-group-sm" style="max-width:240px">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" class="form-control" placeholder="Filter locations…" data-filter-table="#locTable">
            </div>
            <?php if ($admin): ?><button class="btn btn-brand btn-sm" data-loc-add><i class="bi bi-plus-lg me-1"></i>Add Location</button><?php endif; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-modern align-middle" id="locTable">
            <thead><tr><th>Building / Zone</th><th>Type</th><th>Exact Spots</th><th class="text-center">Reports</th><th class="text-center">Open</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($locs as $l): $lid = (int)$l['id']; ?>
                <tr>
                    <td><div class="cell-title"><?= e($l['building_name']) ?></div><div class="small text-muted"><?= e(mb_strimwidth((string)$l['description'], 0, 70, '…')) ?></div></td>
                    <td><?= e($l['zone_type']) ?></td>
                    <td style="max-width:280px">
                        <?php foreach (array_filter(array_map('trim', explode(',', (string)$l['exact_spots']))) as $s): ?><span class="spot-chip"><?= e($s) ?></span><?php endforeach; ?>
                        <?php if (!$l['exact_spots']): ?><span class="text-muted">—</span><?php endif; ?>
                    </td>
                    <td class="text-center"><span class="badge text-bg-light border"><?= (int)$l['total_reports'] ?></span></td>
                    <td class="text-center">
                        <?php if ((int)$l['open_reports'] > 0): ?><span class="badge text-bg-warning"><?= (int)$l['open_reports'] ?></span><?php else: ?><span class="text-muted">0</span><?php endif; ?>
                        <?php if ((int)$l['open_high'] > 0): ?><span class="badge sev-high" title="Open high-severity"><i class="bi bi-exclamation-triangle-fill"></i> <?= (int)$l['open_high'] ?></span><?php endif; ?>
                    </td>
                    <td><?= $l['status'] === 'active' ? '<span class="badge sev-low badge-pill-soft">Active</span>' : '<span class="badge st-closed badge-pill-soft">Inactive</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-xs btn-outline-primary" title="View" data-fragment="location_view.php?id=<?= $lid ?>" data-title="<?= e($l['building_name']) ?>" data-size="xl"><i class="bi bi-eye"></i></button>
                        <?php if ($admin): ?>
                            <button class="btn btn-xs btn-outline-success" title="Edit" data-loc-edit data-id="<?= $lid ?>" data-name="<?= e($l['building_name']) ?>"
                                    data-zone="<?= e($l['zone_type']) ?>" data-spots="<?= e($l['exact_spots']) ?>" data-desc="<?= e($l['description']) ?>" data-status="<?= e($l['status']) ?>"><i class="bi bi-pencil-square"></i></button>
                            <button class="btn btn-xs btn-outline-danger" title="Delete" data-delete-url="locations.php" data-delete-id="<?= $lid ?>" data-delete-name="<?= e($l['building_name']) ?>"
                                    data-delete-note="Locations that already have reports cannot be deleted; mark them inactive instead."><i class="bi bi-trash3"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$locs): ?><tr class="no-filter"><td colspan="7"><div class="empty-state"><i class="bi bi-geo"></i>No locations yet.</div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($admin): ?>
<div class="modal fade" id="locModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form method="post" class="modal-content needs-validation" id="locForm" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="locModalTitle">Add Campus Location</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="lc_name">Building / Zone Name *</label>
                    <input class="form-control" id="lc_name" name="building_name" required minlength="2" maxlength="100">
                    <div class="invalid-feedback">Enter a name of 2 to 100 characters.</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-7">
                        <label class="form-label fw-semibold" for="lc_zone">Zone Type *</label>
                        <select class="form-select" id="lc_zone" name="zone_type" required>
                            <?php foreach (ZONE_TYPES as $z): ?><option><?= e($z) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label fw-semibold" for="lc_status">Status</label>
                        <select class="form-select" id="lc_status" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="lc_spots">Exact Spots</label>
                    <textarea class="form-control" id="lc_spots" name="exact_spots" rows="2" maxlength="1000" placeholder="Main Stairs, Room 201, Hallway 2F"></textarea>
                    <div class="form-text">Separate with commas. These appear as suggestions when students report an incident.</div>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="lc_desc">Description</label>
                    <textarea class="form-control" id="lc_desc" name="description" rows="2" maxlength="1000"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Save Location</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
