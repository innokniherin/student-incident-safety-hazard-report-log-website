<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pageTitle = 'About the System';
$active = 'about';
require __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card-box mb-3">
            <div class="card-head"><i class="bi bi-info-circle text-primary"></i><h2>About the System</h2></div>
            <div class="card-body-pad">
                <p>The <strong><?= e(APP_NAME) ?></strong> is a campus reporting and monitoring portal. Students and authorized personnel use it to report broken stairs, exposed wiring, poor lighting, wet floors, damaged facilities and other safety concerns, and the Office of Campus Safety uses it to assess, assign, resolve and document each case.</p>
                <p class="mb-0">Every report follows a clear four-stage workflow, and each change is written to an audit trail so that reporters can see what happened to their report and administrators can show what was done.</p>
            </div>
        </div>

        <div class="card-box mb-3">
            <div class="card-head"><i class="bi bi-bullseye text-danger"></i><h2>Purpose and Objectives</h2></div>
            <div class="card-body-pad">
                <p>The purpose of the system is to make it fast and easy to flag campus hazards, and to make sure that every flagged hazard is seen, assessed and resolved.</p>
                <div class="row g-3">
                    <?php foreach ([
                        ['bi-megaphone', 'Accessible reporting', 'Give students a simple platform for reporting incidents and safety hazards.'],
                        ['bi-clipboard2-check', 'Effective management', 'Let the System Administrator and moderators monitor, assess, assign and manage submitted reports.'],
                        ['bi-diagram-3', 'Transparent resolution', 'Track the progress of every report from Reported to Closed.'],
                        ['bi-archive', 'Organized records', 'Keep a searchable, printable history of campus safety concerns.'],
                        ['bi-shield-check', 'Safer campus', 'Improve safety through proper documentation and timely action.'],
                    ] as [$ic, $t, $d]): ?>
                        <div class="col-md-6"><div class="info-tile"><div class="ico"><i class="bi <?= $ic ?>"></i></div><div><div class="fw-semibold"><?= e($t) ?></div><div class="small text-muted"><?= e($d) ?></div></div></div></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card-box">
            <div class="card-head"><i class="bi bi-diagram-3 text-info"></i><h2>Resolution Workflow</h2></div>
            <div class="card-body-pad">
                <?= progress_tracker('Assessed') ?>
                <ol class="small text-muted mt-4 mb-0 ps-3">
                    <li><strong>Reported</strong> – a student submits the report.</li>
                    <li><strong>Assessed</strong> – the safety team verifies the hazard and assigns it.</li>
                    <li><strong>Action Taken</strong> – repair, replacement or mitigation is carried out.</li>
                    <li><strong>Closed</strong> – the area is re-checked and the case is closed.</li>
                </ol>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card-box mb-3">
            <div class="card-head"><i class="bi bi-palette text-secondary"></i><h2>Colour Guide</h2></div>
            <div class="card-body-pad">
                <div class="mb-2 small text-muted fw-semibold text-uppercase">Severity</div>
                <div class="mb-3"><?php foreach (SEVERITIES as $s) echo sev_badge($s) . ' '; ?></div>
                <div class="mb-2 small text-muted fw-semibold text-uppercase">Status</div>
                <div><?php foreach (STATUSES as $s) echo status_badge($s) . ' '; ?></div>
            </div>
        </div>
        <div class="card-box">
            <div class="card-head"><i class="bi bi-cpu text-secondary"></i><h2>Technology</h2></div>
            <div class="card-body-pad small">
                <ul class="mb-0 ps-3"><li>PHP 8 &amp; MySQL / MariaDB (PDO)</li><li>HTML5, CSS3, JavaScript</li><li>Bootstrap 5 &amp; Bootstrap Icons</li><li>Chart.js for analytics</li></ul>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
