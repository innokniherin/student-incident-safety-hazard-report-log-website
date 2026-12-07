<?php
/**
 * Reusable incident report form (used by the full page, the quick-report modal and the edit modal).
 */
declare(strict_types=1);

function render_report_form(string $prefix, string $action, ?array $r = null, bool $isEdit = false, ?string $return = null): void
{
    $return = $return ?? current_return();
    $locs = active_locations();
    $user = current_user();
    $val  = fn(string $k, $def = '') => $r[$k] ?? old($k, $def);
    $selSev = $val('severity', 'Low');
    $dtVal  = $val('incident_datetime', date('Y-m-d H:i'));
    $dtVal  = $dtVal ? date('Y-m-d\TH:i', strtotime((string)$dtVal)) : date('Y-m-d\TH:i');
    $selLoc = (int)$val('location_id', 0);
    // Make sure the report's current location is selectable even if it was deactivated.
    if ($r && $selLoc && !in_array($selLoc, array_column($locs, 'id'), true)) {
        $extra = q('SELECT id, building_name, zone_type, exact_spots FROM campus_locations WHERE id = ?', [$selLoc])->fetch();
        if ($extra) $locs[] = $extra;
    }
    $reporter = $r ? ['full_name' => $r['reporter_name'], 'email' => $r['reporter_email'], 'student_id' => $r['reporter_student_id']] : $user;
    ?>
    <form method="post" action="report_actions.php" enctype="multipart/form-data" class="needs-validation report-form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <?php if ($isEdit && $r): ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?php endif; ?>
        <input type="hidden" name="return" value="<?= e($return) ?>">

        <div class="row g-3">
            <div class="col-12">
                <label class="form-label fw-semibold" for="<?= $prefix ?>title">Report Title <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="<?= $prefix ?>title" name="title" required minlength="5" maxlength="150"
                       placeholder="e.g. Broken step on east stairwell" value="<?= e($val('title')) ?>">
                <div class="invalid-feedback">Enter a title of 5 to 150 characters.</div>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="<?= $prefix ?>description">Incident / Hazard Description <span class="text-danger">*</span></label>
                <textarea class="form-control" id="<?= $prefix ?>description" name="description" rows="3" required minlength="10" maxlength="3000"
                          placeholder="Describe what happened or what the hazard is and who could be affected."><?= e($val('description')) ?></textarea>
                <div class="invalid-feedback">Please describe the issue (at least 10 characters).</div>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold d-block">Severity Level <span class="text-danger">*</span></label>
                <div class="sev-picker">
                    <?php foreach (SEVERITIES as $s): $id = $prefix . 'sev' . $s; ?>
                        <input type="radio" class="btn-check" name="severity" id="<?= $id ?>" value="<?= $s ?>" required <?= $selSev === $s ? 'checked' : '' ?>>
                        <label class="btn sev-btn sev-btn-<?= strtolower($s) ?>" for="<?= $id ?>"><?= $s ?></label>
                    <?php endforeach; ?>
                </div>
                <div class="form-text">High = immediate danger to people; Medium = likely to cause injury or damage; Low = minor or cosmetic.</div>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="<?= $prefix ?>location_id">Building / Campus Zone <span class="text-danger">*</span></label>
                <select class="form-select loc-select" id="<?= $prefix ?>location_id" name="location_id" required data-spot-list="<?= $prefix ?>spots">
                    <option value="">Select a building or zone…</option>
                    <?php foreach ($locs as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-spots="<?= e($l['exact_spots']) ?>" <?= $selLoc === (int)$l['id'] ? 'selected' : '' ?>>
                            <?= e($l['building_name']) ?> (<?= e($l['zone_type']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Please choose a building or zone.</div>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="<?= $prefix ?>exact_spot">Exact Location / Spot <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="<?= $prefix ?>exact_spot" name="exact_spot" required minlength="2" maxlength="150"
                       list="<?= $prefix ?>spots" placeholder="e.g. 2nd-floor east stairs" value="<?= e($val('exact_spot')) ?>">
                <datalist id="<?= $prefix ?>spots"></datalist>
                <div class="invalid-feedback">Tell us the exact spot (2 to 150 characters).</div>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="<?= $prefix ?>incident_datetime">Date and Time of Incident <span class="text-danger">*</span></label>
                <input type="datetime-local" class="form-control" id="<?= $prefix ?>incident_datetime" name="incident_datetime" required
                       max="<?= date('Y-m-d\TH:i') ?>" value="<?= e($dtVal) ?>">
                <div class="invalid-feedback">Enter a valid date/time that is not in the future.</div>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="<?= $prefix ?>evidence_ref">Photo / Evidence Reference</label>
                <input type="text" class="form-control" id="<?= $prefix ?>evidence_ref" name="evidence_ref" maxlength="255"
                       placeholder="File name, link or short note" value="<?= e($val('evidence_ref')) ?>">
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="<?= $prefix ?>evidence_file">Upload Photo (optional)</label>
                <input type="file" class="form-control" id="<?= $prefix ?>evidence_file" name="evidence_file" accept="image/jpeg,image/png,image/webp,image/gif">
                <div class="form-text">JPG, PNG, WEBP or GIF, up to 3 MB.
                    <?php if ($isEdit && !empty($r['evidence_path'])): ?>
                        Current photo: <?php if (can_access_evidence($r, $user)): ?><a href="<?= e(file_url($r['evidence_path'])) ?>" target="_blank">view</a><?php else: ?>attached (restricted)<?php endif; ?>. Choosing a new file replaces it.
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="<?= $prefix ?>remarks">Additional Remarks</label>
                <textarea class="form-control" id="<?= $prefix ?>remarks" name="remarks" rows="2" maxlength="1000"
                          placeholder="Anything else the safety office should know?"><?= e($val('remarks')) ?></textarea>
            </div>

            <div class="col-12">
                <div class="reporter-box">
                    <div class="small text-uppercase text-muted fw-semibold mb-1"><i class="bi bi-person-badge me-1"></i>Reporter Information</div>
                    <div><strong><?= e($reporter['full_name']) ?></strong>
                        <?php if (!empty($reporter['student_id'])): ?><span class="text-muted">· ID <?= e($reporter['student_id']) ?></span><?php endif; ?>
                    </div>
                    <div class="text-muted small"><?= e($reporter['email']) ?></div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-brand"><i class="bi bi-send me-1"></i><?= $isEdit ? 'Save Changes' : 'Submit Report' ?></button>
        </div>
    </form>
    <?php
}
