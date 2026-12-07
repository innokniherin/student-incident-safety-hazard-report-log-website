<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

/* Only the System Administrator manages accounts, roles and moderator permissions. */
$me = require_sysadmin();

/* ------------------------------------------------------------ POST: CRUD */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add' || $action === 'edit') {
        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $sid   = trim((string)($_POST['student_id'] ?? ''));
        $role  = (string)($_POST['role'] ?? 'student');
        $status = (string)($_POST['status'] ?? 'active');
        $phone = trim((string)($_POST['phone'] ?? ''));
        $dept  = trim((string)($_POST['department'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');

        $err = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $err[] = 'Full name must be 2 to 100 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) $err[] = 'Enter a valid email address.';
        if ($sid !== '' && !preg_match('/^[A-Za-z0-9\-]{3,30}$/', $sid)) $err[] = 'Student ID may contain letters, numbers and dashes only (3 to 30).';
        if (!isset(ROLE_LABELS[$role])) $err[] = 'Invalid role.';
        // Moderators get exactly the permissions ticked here; System Administrators have everything, students nothing.
        $perms = $role === ROLE_MODERATOR ? sanitize_perms($_POST['permissions'] ?? []) : '';
        if (!in_array($status, ['active', 'inactive'], true)) $err[] = 'Invalid status.';
        if (mb_strlen($phone) > 30 || mb_strlen($dept) > 100) $err[] = 'Phone or department is too long.';
        if ($action === 'add' || $pass !== '') $err = array_merge($err, password_errors($pass));

        $existing = null;
        if ($action === 'edit') {
            $existing = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
            if (!$existing) $err[] = 'User not found.';
            elseif ($id === (int)$me['id'] && ($role !== ROLE_SYSADMIN || $status !== 'active')) $err[] = 'You cannot change your own role or deactivate your own account.';
        }
        if (!$err) {
            if (q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $id])->fetch()) $err[] = 'That email is already used by another account.';
            if ($sid !== '' && q('SELECT 1 FROM users WHERE student_id = ? AND id <> ?', [$sid, $id])->fetch()) $err[] = 'That student ID is already used by another account.';
        }
        if ($err) {
            foreach ($err as $x) flash('danger', $x);
        } elseif ($action === 'add') {
            q('INSERT INTO users (student_id, full_name, email, password_hash, role, permissions, phone, department, status) VALUES (?,?,?,?,?,?,?,?,?)',
              [$sid ?: null, $name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, $perms ?: null, $phone ?: null, $dept ?: null, $status]);
            flash('success', 'User "' . $name . '" created.');
        } else {
            q('UPDATE users SET student_id=?, full_name=?, email=?, role=?, permissions=?, phone=?, department=?, status=? WHERE id=?',
              [$sid ?: null, $name, $email, $role, $perms ?: null, $phone ?: null, $dept ?: null, $status, $id]);
            if ($pass !== '') q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
            flash('success', 'User "' . $name . '" updated' . ($pass !== '' ? ' and password reset' : '') . '.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $u = q('SELECT id, full_name, avatar_path FROM users WHERE id = ?', [$id])->fetch();
        if (!$u) {
            flash('danger', 'User not found.');
        } elseif ($id === (int)$me['id']) {
            flash('danger', 'You cannot delete your own account.');
        } else {
            // Reports cannot exist without a reporter, so deleting a user also deletes the reports they submitted
            // (their update history is removed by the foreign-key cascade). Done in one transaction: all or nothing.
            $photos = q('SELECT evidence_path FROM incident_reports WHERE reporter_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
            $n = count($photos);
            try {
                db()->beginTransaction();
                if ($n > 0) q('DELETE FROM incident_reports WHERE reporter_id = ?', [$id]);
                q('DELETE FROM users WHERE id = ?', [$id]);
                db()->commit();
                foreach ($photos as $ph) delete_evidence_file($ph ?: null);
                delete_avatar_file($u['avatar_path'] ?? null);
                flash('success', 'User "' . $u['full_name'] . '" deleted' . ($n > 0 ? ' together with ' . $n . ' report(s) they submitted.' : '.'));
            } catch (Throwable $ex) {
                if (db()->inTransaction()) db()->rollBack();
                flash('danger', 'The user could not be deleted. Nothing was changed.');
            }
        }
    }
    redirect('users.php');
}

$pageTitle = 'User Management';
$active = 'users';
$roleF = isset(ROLE_LABELS[$_GET['role'] ?? '']) ? $_GET['role'] : '';
$users = q('SELECT u.*, (SELECT COUNT(*) FROM incident_reports r WHERE r.reporter_id = u.id) reports
            FROM users u' . ($roleF ? ' WHERE u.role = ?' : '') . ' ORDER BY FIELD(u.role, \'sysadmin\', \'moderator\', \'student\'), u.full_name', $roleF ? [$roleF] : [])->fetchAll();

$inlineScript = <<<'JS'
(function () {
    var modalEl = document.getElementById('userModal');
    var form = document.getElementById('userForm');
    var roleSel = document.getElementById('um_role');
    function syncRole() {
        var r = roleSel.value, box = document.getElementById('permList');
        document.getElementById('permNote').textContent = r === 'moderator'
            ? 'Tick what this Moderator may do. Anything not ticked stays hidden and blocked.'
            : (r === 'sysadmin' ? 'The System Administrator always has full access to everything.' : 'Students only get student features: their own reports, news, locations and about pages.');
        box.querySelectorAll('input').forEach(function (c) { c.disabled = r !== 'moderator'; });
        box.style.opacity = r === 'moderator' ? '1' : '.45';
    }
    roleSel.addEventListener('change', syncRole);
    // Anything that works on reports needs "View all reports" too.
    document.getElementById('permList').addEventListener('change', function (ev) {
        var c = ev.target;
        if (c.checked && ['reports.manage', 'reports.edit', 'logs.view', 'updates.manage', 'files.access'].indexOf(c.value) !== -1) {
            form.querySelector('.perm-cb[value="reports.view"]').checked = true;
        }
        if (!c.checked && c.value === 'reports.view') {
            ['reports.manage', 'reports.edit', 'logs.view', 'updates.manage', 'files.access'].forEach(function (k) { form.querySelector('.perm-cb[value="' + k + '"]').checked = false; });
        }
    });
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-user-edit], [data-user-add]');
        if (!b) return;
        var editing = b.hasAttribute('data-user-edit');
        form.classList.remove('was-validated');
        form.reset();
        form.querySelector('[name=action]').value = editing ? 'edit' : 'add';
        document.getElementById('userModalTitle').textContent = editing ? 'Edit User' : 'Add User';
        form.querySelector('[name=id]').value = editing ? b.dataset.id : '';
        var pw = form.password;
        pw.required = !editing;
        document.getElementById('pwHint').textContent = editing ? 'Leave blank to keep the current password.' : 'At least 8 characters with letters and numbers.';
        if (editing) {
            ['full_name', 'email', 'student_id', 'phone', 'department', 'role', 'status'].forEach(function (k) { form[k].value = b.dataset[k] || ''; });
            var have = (b.dataset.permissions || '').split(',');
            form.querySelectorAll('.perm-cb').forEach(function (c) { c.checked = have.indexOf(c.value) !== -1; });
        } else {
            ['reports.view', 'reports.manage'].forEach(function (k) { form.querySelector('.perm-cb[value="' + k + '"]').checked = true; });
        }
        syncRole();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
})();
JS;
require __DIR__ . '/includes/header.php';
?>
<div class="page-toolbar" role="toolbar" aria-label="User management actions">
    <div class="pill-group">
        <a class="pill <?= !$roleF ? 'active' : '' ?>" href="users.php">All</a>
        <a class="pill <?= $roleF === 'student' ? 'active' : '' ?>" href="users.php?role=student">Students</a>
        <a class="pill <?= $roleF === 'moderator' ? 'active' : '' ?>" href="users.php?role=moderator">Moderators</a>
        <a class="pill <?= $roleF === 'sysadmin' ? 'active' : '' ?>" href="users.php?role=sysadmin">System Admins</a>
    </div>
    <div class="input-group toolbar-search">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" placeholder="Search users…" aria-label="Search users" data-filter-table="#userTable">
    </div>
    <button class="btn btn-brand toolbar-add" data-user-add><i class="bi bi-person-plus me-1"></i>Add User</button>
</div>

<div class="card-box">
    <div class="card-head">
        <i class="bi bi-people text-primary"></i><h2>User Accounts (<?= count($users) ?>)</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-modern align-middle" id="userTable">
            <thead><tr><th>Name</th><th>Student ID</th><th>Email</th><th>Role</th><th>Department</th><th class="text-center">Reports</th><th>Status</th><th>Last Login</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): $uid = (int)$u['id']; ?>
                <tr>
                    <td class="cell-title"><span class="d-inline-flex align-items-center gap-2"><?= avatar_html($u, initials_of((string)$u['full_name']), 'width:1.8rem;height:1.8rem;font-size:.68rem') ?><?= e($u['full_name']) ?><?= $uid === (int)$me['id'] ? ' <span class="badge text-bg-light border">You</span>' : '' ?></span></td>
                    <td class="code-tag"><?= e($u['student_id'] ?: '—') ?></td>
                    <td class="small"><?= e($u['email']) ?></td>
                    <td><span class="badge badge-pill-soft <?= ['sysadmin' => 'st-action', 'moderator' => 'st-assessed'][$u['role']] ?? 'st-reported' ?>"><?= e(role_label($u['role'])) ?></span>
                        <?php if ($u['role'] === ROLE_MODERATOR): ?><div class="small text-muted"><?= count(perm_list($u['permissions'])) ?> of <?= count(PERMISSIONS) ?> permissions</div><?php endif; ?></td>
                    <td class="small"><?= e($u['department'] ?: '—') ?></td>
                    <td class="text-center"><?= (int)$u['reports'] ?></td>
                    <td><?= $u['status'] === 'active' ? '<span class="badge badge-pill-soft sev-low">Active</span>' : '<span class="badge badge-pill-soft st-closed">Inactive</span>' ?></td>
                    <td class="small text-nowrap"><?= e(fmt_dt($u['last_login'], 'M j, Y g:i A')) ?></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-xs btn-outline-success" title="Edit" data-user-edit data-id="<?= $uid ?>" data-full_name="<?= e($u['full_name']) ?>" data-email="<?= e($u['email']) ?>"
                                data-student_id="<?= e($u['student_id']) ?>" data-phone="<?= e($u['phone']) ?>" data-department="<?= e($u['department']) ?>" data-role="<?= e($u['role']) ?>" data-status="<?= e($u['status']) ?>" data-permissions="<?= e((string)$u['permissions']) ?>"><i class="bi bi-pencil-square"></i></button>
                        <?php if ($uid !== (int)$me['id']): ?>
                            <button class="btn btn-xs btn-outline-danger" title="Delete" data-delete-url="users.php" data-delete-id="<?= $uid ?>" data-delete-name="<?= e($u['full_name']) ?>"
                                    data-delete-note="<?= (int)$u['reports'] > 0 ? e('This also permanently deletes the ' . (int)$u['reports'] . ' report(s) this user submitted, with their history and photos. To keep the records, set the account to inactive instead.') : 'This action cannot be undone.' ?>"><i class="bi bi-trash3"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" class="modal-content needs-validation" id="userForm" novalidate autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">Add User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-7"><label class="form-label fw-semibold" for="um_name">Full Name *</label>
                        <input class="form-control" id="um_name" name="full_name" required minlength="2" maxlength="100"><div class="invalid-feedback">Enter the full name.</div></div>
                    <div class="col-md-5"><label class="form-label fw-semibold" for="um_sid">Student ID</label>
                        <input class="form-control" id="um_sid" name="student_id" maxlength="30" pattern="[A-Za-z0-9\-]{3,30}"><div class="invalid-feedback">Letters, numbers, dashes.</div></div>
                    <div class="col-md-7"><label class="form-label fw-semibold" for="um_email">Email *</label>
                        <input type="email" class="form-control" id="um_email" name="email" required maxlength="120"><div class="invalid-feedback">Enter a valid email.</div></div>
                    <div class="col-md-5"><label class="form-label fw-semibold" for="um_phone">Phone</label>
                        <input class="form-control" id="um_phone" name="phone" maxlength="30"></div>
                    <div class="col-md-6"><label class="form-label fw-semibold" for="um_dept">College / Department</label>
                        <input class="form-control" id="um_dept" name="department" maxlength="100"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold" for="um_role">Role</label>
                        <select class="form-select" id="um_role" name="role"><option value="student">Student</option><option value="moderator">Moderator</option><option value="sysadmin">System Administrator</option></select></div>
                    <div class="col-md-3"><label class="form-label fw-semibold" for="um_status">Status</label>
                        <select class="form-select" id="um_status" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    <div class="col-12" id="permBox">
                        <div class="fw-semibold mb-1">Permissions</div>
                        <div class="form-text mb-2" id="permNote"></div>
                        <div class="row g-2" id="permList">
                            <?php foreach (PERMISSIONS as $key => [$plabel, $pdesc]): ?>
                                <div class="col-md-6"><div class="form-check">
                                    <input class="form-check-input perm-cb" type="checkbox" name="permissions[]" value="<?= e($key) ?>" id="pm_<?= e(str_replace('.', '_', $key)) ?>">
                                    <label class="form-check-label" for="pm_<?= e(str_replace('.', '_', $key)) ?>"><strong><?= e($plabel) ?></strong><br><span class="small text-muted"><?= e($pdesc) ?></span></label>
                                </div></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-12"><label class="form-label fw-semibold" for="um_pw">Password</label>
                        <input type="password" class="form-control" id="um_pw" name="password" autocomplete="new-password" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}">
                        <div class="form-text" id="pwHint">At least 8 characters with letters and numbers.</div>
                        <div class="invalid-feedback">At least 8 characters with letters and numbers.</div></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Save User</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
