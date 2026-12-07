<?php
/**
 * Closes the page chrome and renders the shared modals + scripts.
 * Optional: $extraScripts (array of script paths) and $inlineScript (string of JS).
 */
declare(strict_types=1);
require_once __DIR__ . '/forms.php';
?>
    </main>
    <footer class="app-footer">
        &copy; <?= date('Y') ?> <?= e(APP_NAME) ?> · Built for campus safety
    </footer>
</div>

<!-- Quick report modal (available on every page) -->
<div class="modal fade" id="quickReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-lightning-charge-fill me-2"></i>Quick Incident Report</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"><?php render_report_form('qr_', 'create'); ?></div>
        </div>
    </div>
</div>

<!-- Generic modal that loads server-rendered fragments -->
<div class="modal fade" id="fragmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="fragmentTitle">Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="fragmentBody"></div>
        </div>
    </div>
</div>

<!-- Generic delete confirmation modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content" id="deleteForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteId">
            <input type="hidden" name="return" value="<?= e(current_return()) ?>">
            <div class="modal-header">
                <h5 class="modal-title text-danger"><i class="bi bi-trash3 me-2"></i>Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1">Are you sure you want to delete <strong id="deleteName">this item</strong>?</p>
                <p class="text-muted small mb-0" id="deleteNote">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete</button>
            </div>
        </form>
    </div>
</div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<?php foreach (($extraScripts ?? []) as $s): ?><script src="<?= e($s) ?>"></script><?php endforeach; ?>
<script src="assets/js/app.js"></script>
<?php if (!empty($inlineScript)): ?><script><?= $inlineScript ?></script><?php endif; ?>
<?php unset($_SESSION['old']); ?>
</body>
</html>
