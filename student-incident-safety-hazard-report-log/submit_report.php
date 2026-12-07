<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/forms.php';

$user = require_login();
$pageTitle = 'Submit Incident Report';
$active = 'submit';
require __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
    <div class="col-xl-8">
        <div class="card-box">
            <div class="card-head"><i class="bi bi-plus-circle text-primary"></i><h2>New Incident / Hazard Report</h2></div>
            <div class="card-body-pad">
                <?php render_report_form('pg_', 'create', null, false, 'reports.php'); ?>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-box mb-3">
            <div class="card-head"><i class="bi bi-lightbulb text-warning"></i><h2>Reporting Tips</h2></div>
            <div class="card-body-pad small">
                <ul class="ps-3 mb-0">
                    <li class="mb-2">Be specific: say exactly <strong>where</strong> the hazard is (room, floor, nearest landmark).</li>
                    <li class="mb-2">Choose <strong>High</strong> severity only for immediate danger such as exposed wiring, fire exits blocked or structural failure.</li>
                    <li class="mb-2">Attach a clear photo when possible. It speeds up assessment.</li>
                    <li>You can edit or delete your report only while it is still in the <em>Reported</em> stage.</li>
                </ul>
            </div>
        </div>
        <div class="card-box">
            <div class="card-head"><i class="bi bi-diagram-3 text-info"></i><h2>What Happens Next</h2></div>
            <div class="card-body-pad">
                <?= progress_tracker('Reported') ?>
                <p class="small text-muted mt-3 mb-0">Every report moves through four stages. You can follow each step in the incident timeline.</p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
