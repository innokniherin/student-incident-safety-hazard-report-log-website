<?php
/**
 * Page chrome (head, sidebar, top bar). Pages set $pageTitle and $active before including this file.
 */
declare(strict_types=1);

$user = require_login();
$pageTitle = $pageTitle ?? 'Dashboard';
$active    = $active ?? 'dashboard';

// [key, href, icon, label, required, section]  required: null = everyone, '!sysadmin' = System Administrator only, otherwise a permission key
$menu = [
    ['dashboard',  'dashboard.php',     'bi-grid-1x2',          'Dashboard',              null, 'Desk'],
    ['submit',     'submit_report.php', 'bi-plus-circle',       'Submit Incident Report', null, 'Desk'],
    ['reports',    'reports.php',       'bi-journal-text',      'All Incident Reports',   null, 'Desk'],
    ['locations',  'locations.php',     'bi-geo-alt',           'Campus Locations',       null, 'Desk'],
    ['updates',    'updates.php',       'bi-arrow-repeat',      'Report Updates',         null, 'Desk'],
    ['news',       'news.php',          'bi-newspaper',         'News',                   null, 'Desk'],
    ['logs',       'logs.php',          'bi-clock-history',     'Logs and History',       null, 'Desk'],
    ['files',      'files.php',         'bi-folder2-open',      'Files',                  'files.access', 'Desk'],
    ['users',      'users.php',         'bi-people',            'User Management',        '!sysadmin', 'More'],
    ['about',      'about.php',         'bi-info-circle',       'About',                  null, 'More'],
    ['author',     'author.php',        'bi-person-lines-fill', 'Author',                 null, 'More'],
    ['logout',     'logout.php',        'bi-box-arrow-right',   'Logout',                 null, 'More'],
];

// Small count badge on "All Incident Reports": reports still waiting for assessment (own reports for students).
$pendingBadge = 0;
try {
    $pendingBadge = (int)(has_perm($user, 'reports.view')
        ? q("SELECT COUNT(*) FROM incident_reports WHERE status = 'Reported'")->fetchColumn()
        : q("SELECT COUNT(*) FROM incident_reports WHERE status = 'Reported' AND reporter_id = ?", [$user['id']])->fetchColumn());
} catch (Throwable $e) { /* badge is cosmetic */ }

$subtitles = [
    'dashboard' => '',
    'submit'    => 'Describe what happened, where, and how serious it is. Photos help the safety team respond faster.',
    'reports'   => has_perm($user, 'reports.view') ? 'Every report on campus: search, filter, assign and move them through to closed.' : 'The reports you have submitted and where each one stands.',
    'locations' => 'Buildings, zones and the exact spots reports can point to.',
    'updates'   => 'Status changes, assignments and comments as they happen.',
    'news'      => 'Announcements, safety alerts and advisories from the Campus Safety Office.',
    'logs'      => 'A full activity log and incident history you can export or print.',
    'users'     => 'Accounts, roles and moderator permissions. Only the System Administrator can open this page.',
    'files'     => 'Uploaded evidence photos and who can see them.',
    'about'     => 'Why this portal exists and what it is meant to achieve.',
    'author'    => 'Who built this and how to get in touch.',
    'profile'   => 'Your account details and password.',
];
$pageSubtitle  = $pageSubtitle ?? ($subtitles[$active] ?? '');
$customHeading = $customHeading ?? false;   // dashboard renders its own greeting
$initials  = initials_of((string)$user['full_name']);
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e(APP_SHORT) ?></title>
    <script src="assets/js/theme.js"></script>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="app">
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-mark"><i class="bi bi-shield-check"></i></div>
        <div><div class="brand-name">Student Incident, Safety & Hazard Report Log</div><div class="brand-sub">Incident &amp; hazard desk</div></div>
    </div>
    <form class="side-search" action="reports.php" method="get" role="search">
        <i class="bi bi-search"></i>
        <input type="search" name="q" id="sideSearch" placeholder="Search reports…" autocomplete="off" aria-label="Search reports">
        <kbd id="sideKbd">Ctrl K</kbd>
    </form>
    <nav class="sidebar-nav">
      <div class="nav-inner" id="sideNav">
        <span class="nav-pill" id="navPill" aria-hidden="true"></span>
        <?php $lastSection = null;
        foreach ($menu as [$key, $href, $icon, $label, $adminOnly, $section]):
            if ($adminOnly === '!sysadmin' ? $user['role'] !== ROLE_SYSADMIN : ($adminOnly !== null && !has_perm($user, $adminOnly))) continue;
            if ($section !== $lastSection): $lastSection = $section; ?>
                <div class="nav-section"><?= e($section) ?></div>
            <?php endif; ?>
            <a href="<?= $href ?>" data-nav="<?= e($key) ?>" class="nav-item-link <?= $active === $key ? 'active' : '' ?>">
                <i class="bi <?= $icon ?>"></i><span><?= e($label) ?></span>
                <?php if ($key === 'reports' && $pendingBadge > 0): ?><span class="nav-count"><?= $pendingBadge ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
      </div>
    </nav>
    <a href="profile.php" class="sidebar-user">
        <?= avatar_html($user, $initials) ?>
        <span class="who"><b><?= e($user['full_name']) ?></b><small><?= e(role_label($user['role'])) ?> account</small></span>
        <i class="bi bi-chevron-expand ms-auto text-muted"></i>
    </a>
</aside>

<div class="main">
    <header class="topbar">
        <button class="icon-btn" id="sidebarToggle" type="button" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><i class="bi bi-list fs-5"></i></button>
        <div class="crumbs d-none d-sm-flex"><span>Campus Safety</span><i class="bi bi-chevron-right"></i><b><?= e($pageTitle) ?></b></div>
        <div class="ms-auto d-flex align-items-center gap-2">
            <div class="top-chip d-none d-md-inline-flex"><span class="dot"></span><span id="clockTime">--:--</span><span class="day" id="clockDay"></span><span class="date" id="clockDate" aria-label="Current date"></span></div>
            <button class="icon-btn" id="themeToggle" type="button" aria-label="Switch light/dark theme" title="Switch theme"><i class="bi bi-sun" id="themeIcon"></i></button>
            <button class="btn btn-brand d-none d-sm-inline-flex align-items-center" data-bs-toggle="modal" data-bs-target="#quickReportModal">
                <i class="bi bi-plus-lg me-1"></i>Quick Report
            </button>
            <div class="dropdown">
                <a href="#" class="user-chip" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
                    <?= avatar_html($user, $initials) ?>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li class="px-3 py-2 small text-muted"><?= e($user['email']) ?><br><span class="badge text-bg-light border mt-1"><?= e(role_label($user['role'])) ?></span></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-gear me-2"></i>My Profile</a></li>
                    <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">
        <?php if (!$customHeading): ?>
            <div class="page-head reveal">
                <div>
                    <h1 class="page-heading"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?><p class="page-sub"><?= e($pageSubtitle) ?></p><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php foreach (pull_flash() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
                <?= e($f['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
