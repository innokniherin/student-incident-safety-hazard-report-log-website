<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();

$pageTitle = 'Dashboard';
$active = 'dashboard';
$customHeading = true;   // greeting replaces the standard page heading
$admin = has_perm($user, 'reports.view');   // may see every report (students: their own only)

// Students only see analytics for their own reports.
$scope  = $admin ? '1=1' : 'r.reporter_id = ?';
$params = $admin ? [] : [$user['id']];

$stats = q("SELECT COUNT(*) total,
                   SUM(r.status = 'Reported') pending,
                   SUM(r.severity = 'High') high,
                   SUM(r.status = 'Assessed') assessed,
                   SUM(r.status = 'Closed') resolved,
                   SUM(r.status = 'Action Taken') action
            FROM incident_reports r WHERE $scope", $params)->fetch();
foreach ($stats as $k => $v) $stats[$k] = (int)$v;

// Last 12 months, one row per month with every headline metric (missing months filled with 0).
// The same series drive the hero chart, the tile sparklines and the month-over-month deltas.
$monthly = q("SELECT DATE_FORMAT(r.incident_datetime, '%Y-%m') ym,
                     COUNT(*) total,
                     SUM(r.status = 'Reported') pending,
                     SUM(r.severity = 'High') high,
                     SUM(r.status = 'Assessed') assessed,
                     SUM(r.status = 'Closed') resolved
              FROM incident_reports r
              WHERE $scope AND r.incident_datetime >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 11 MONTH)
              GROUP BY ym", $params)->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$mLabels = [];
$series  = ['total' => [], 'pending' => [], 'high' => [], 'assessed' => [], 'resolved' => []];
for ($i = 11; $i >= 0; $i--) {
    $ts  = strtotime(date('Y-m-01') . " -$i months");
    $row = $monthly[date('Y-m', $ts)] ?? [];
    $mLabels[] = date('M Y', $ts);
    foreach ($series as $k => $_) $series[$k][] = (int)($row[$k] ?? 0);
}
$mData = $series['total'];

/** Inline SVG sparkline (no JS needed). */
function sparkline(array $v): string
{
    $w = 100; $h = 32; $pad = 3; $n = count($v);
    $max = max($v) ?: 1;
    $pts = [];
    foreach ($v as $i => $val) {
        $x = $n > 1 ? $i * ($w / ($n - 1)) : 0;
        $y = $h - $pad - ($val / $max) * ($h - 2 * $pad);
        $pts[] = number_format($x, 1, '.', '') . ',' . number_format($y, 1, '.', '');
    }
    $line = 'M' . implode(' L', $pts);
    $area = $line . " L$w,$h L0,$h Z";
    return '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true">'
         . '<path class="area" d="' . $area . '"/><path class="ln" d="' . $line . '" vector-effect="non-scaling-stroke"/></svg>';
}

/** Month-over-month change for a series: [label, css class]. $good = 'up' | 'down' | null (neutral). */
function month_delta(array $v, ?string $good = null): array
{
    $cur = (int)end($v);
    $prev = (int)($v[count($v) - 2] ?? 0);
    if ($prev === 0) return [$cur > 0 ? 'New this month' : 'No change', ''];
    $pct = (int)round(($cur - $prev) / $prev * 100);
    if ($pct === 0) return ['0% vs last month', ''];
    $cls = '';
    if ($good === 'up')   $cls = $pct > 0 ? 'up' : 'down';
    if ($good === 'down') $cls = $pct < 0 ? 'up' : 'down';
    return [($pct > 0 ? '↑ ' : '↓ ') . abs($pct) . '% vs last month', $cls];
}

$sevRows = q("SELECT r.severity s, COUNT(*) c FROM incident_reports r WHERE $scope GROUP BY r.severity", $params)->fetchAll(PDO::FETCH_KEY_PAIR);
$sevData = array_map(fn($s) => (int)($sevRows[$s] ?? 0), SEVERITIES);

$stRows = q("SELECT r.status s, COUNT(*) c FROM incident_reports r WHERE $scope GROUP BY r.status", $params)->fetchAll(PDO::FETCH_KEY_PAIR);
$stData = array_map(fn($s) => (int)($stRows[$s] ?? 0), STATUSES);

$locRows = q("SELECT l.building_name b, COUNT(*) c FROM incident_reports r JOIN campus_locations l ON l.id = r.location_id
              WHERE $scope GROUP BY l.id, l.building_name ORDER BY c DESC, b LIMIT 8", $params)->fetchAll();

$recent = q("SELECT r.id, r.report_code, r.title, r.severity, r.status, r.incident_datetime, l.building_name, u.full_name reporter
             FROM incident_reports r JOIN campus_locations l ON l.id = r.location_id JOIN users u ON u.id = r.reporter_id
             WHERE $scope ORDER BY r.created_at DESC, r.id DESC LIMIT 8", $params)->fetchAll();

$pct = fn(int $n, int $of): int => $of > 0 ? (int)round($n / $of * 100) : 0;
$resolvedPct = $pct($stats['resolved'], $stats['total']);
$firstName   = trim(explode(' ', trim($user['full_name']))[0] ?? '') ?: 'there';

// [css, icon, number, label, note, series key, href, "good" direction]
$cards = [
    ['featured', 'bi-collection',           $stats['total'],    'Total reports',    'all time',              'total',    'reports.php',                 null],
    ['',         'bi-hourglass-split',      $stats['pending'],  'Pending',          'awaiting assessment',   'pending',  'reports.php?status=Reported', 'down'],
    ['',         'bi-exclamation-triangle', $stats['high'],     'High severity',    'highest priority',      'high',     'reports.php?severity=High',   'down'],
    ['',         'bi-clipboard2-pulse',     $stats['assessed'], 'Under assessment', 'being looked at',       'assessed', 'reports.php?status=Assessed', null],
    ['',         'bi-check2-circle',        $stats['resolved'], 'Resolved',         'closed reports',        'resolved', 'reports.php?status=Closed',   'up'],
];

$statusKey = ['Reported' => 'reported', 'Assessed' => 'assessed', 'Action Taken' => 'action', 'Closed' => 'closed'];
$locMax = $locRows ? max(array_map('intval', array_column($locRows, 'c'))) : 1;

$chartData = [
    'monthly' => ['labels' => $mLabels, 'data' => $mData],
    'sev'     => ['labels' => SEVERITIES, 'data' => $sevData],
    'status'  => ['labels' => STATUSES, 'data' => $stData],
    'loc'     => ['labels' => array_column($locRows, 'b'), 'data' => array_map('intval', array_column($locRows, 'c'))],
];
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$extraScripts = ['assets/vendor/chartjs/chart.umd.js'];
$inlineScript = 'window.DASH = ' . json_encode($chartData, $flags) . ";\n" . <<<'JS'
(function () {
    var d = window.DASH, chart = null;

    // Greeting follows the visitor's own clock rather than the server's.
    var g = document.getElementById('greetWord');
    if (g) { var h = new Date().getHours(); g.textContent = h < 12 ? 'Good morning' : (h < 18 ? 'Good afternoon' : 'Good evening'); }

    function build() {
        var hero = document.querySelector('.hero-card');
        var cv = document.getElementById('chMonthly');
        if (!hero || !cv || typeof Chart === 'undefined') return;
        var cs = getComputedStyle(hero), ink = cs.color, grid = cs.getPropertyValue('--hero-line').trim() || 'rgba(0,0,0,.09)';
        var muted = cs.getPropertyValue('--hero-muted').trim() || '#6c6c74';
        if (chart) chart.destroy();
        var ctx = cv.getContext('2d');
        var fill = ctx.createLinearGradient(0, 0, 0, cv.height || 210);
        var tint = cs.getPropertyValue('--hero-fill').trim() || 'rgba(128,128,128,.28)';
        fill.addColorStop(0, tint); fill.addColorStop(1, 'rgba(128,128,128,0)');
        var tipText = cs.getPropertyValue('--hero-bg').trim() || '#000';
        Chart.defaults.font = { family: getComputedStyle(document.body).fontFamily, size: 11 };
        Chart.defaults.color = muted;
        chart = new Chart(cv, {
            type: 'line',
            data: { labels: d.monthly.labels, datasets: [{ label: 'Incidents', data: d.monthly.data, borderColor: ink, borderWidth: 2, backgroundColor: fill, fill: true,
                tension: .38, pointRadius: 0, pointHoverRadius: 5, pointHoverBackgroundColor: ink, pointHoverBorderWidth: 0 }] },
            options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { backgroundColor: ink, titleColor: tipText, bodyColor: tipText, displayColors: false, padding: 10, cornerRadius: 10 } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0, maxTicksLimit: 5 }, grid: { color: grid }, border: { display: false } },
                          x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 6 } } } }
        });
    }
    build();
    document.addEventListener('themechange', build);
})();
JS;

require __DIR__ . '/includes/header.php';
?>
<div class="page-head reveal">
    <div>
        <h1 class="page-heading"><span id="greetWord">Welcome</span>, <?= e($firstName) ?></h1>
        <p class="page-sub">
            <?php if ($admin): ?>
                <?= $stats['pending'] ?> <?= $stats['pending'] === 1 ? 'report is' : 'reports are' ?> waiting for assessment and <?= $stats['high'] ?> <?= $stats['high'] === 1 ? 'is' : 'are' ?> marked high severity.
            <?php else: ?>
                You have submitted <?= $stats['total'] ?> <?= $stats['total'] === 1 ? 'report' : 'reports' ?>; <?= $stats['pending'] ?> <?= $stats['pending'] === 1 ? 'is' : 'are' ?> still waiting for assessment. These figures cover your own reports only.
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="reports.php" class="btn btn-ghost"><i class="bi bi-journal-text me-1"></i>All reports</a>
        <a href="reports.php?status=Reported" class="btn btn-brand"><i class="bi bi-hourglass-split me-1"></i><?= $admin ? 'Assessment queue' : 'My pending' ?><span class="btn-count"><?= $stats['pending'] ?></span></a>
    </div>
</div>

<?php [$heroDeltaText, $heroDeltaCls] = month_delta($mData); ?>
<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="hero-card reveal">
            <div class="hero-top">
                <div>
                    <div class="eyebrow">Incidents · <?= e(date('F')) ?></div>
                    <div class="hero-num"><?= (int)end($mData) ?><small>this month</small></div>
                    <div class="hero-sub"><span class="delta"><?= e($heroDeltaText) ?></span><span>last 12 months below</span></div>
                </div>
                <div class="hero-stats">
                    <div><b><?= $stats['total'] ?></b><span>Total reports</span></div>
                    <div><b><?= $resolvedPct ?>%</b><span>Resolved</span></div>
                    <div><b><?= $stats['action'] ?></b><span>Action taken</span></div>
                </div>
            </div>
            <div class="chart-wrap"><canvas id="chMonthly"></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-box h-100 d-flex flex-column reveal">
            <div class="card-head"><h2>Severity mix</h2><span class="ms-auto eyebrow"><?= $stats['total'] ?> reports</span></div>
            <div class="card-body-pad d-flex flex-column flex-fill">
                <?php foreach (SEVERITIES as $i => $sv): $n = $sevData[$i]; $share = $pct($n, $stats['total']); ?>
                    <div class="mix-row sev-<?= strtolower($sv) ?>-r">
                        <span class="lbl"><i class="bi bi-circle-fill"></i><?= e($sv) ?></span>
                        <div class="mix-track"><div class="mix-fill" data-pct="<?= $share ?>"></div></div>
                        <span class="val"><?= $share ?>%</span>
                    </div>
                <?php endforeach; ?>
                <div class="mix-note mt-auto">
                    <span class="ico"><i class="bi bi-check2"></i></span>
                    <span><b><?= $resolvedPct ?>%</b> of reports are resolved<?= $stats['high'] ? ', ' . $stats['high'] . ' high-severity in total' : '' ?>.</span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-3">
    <?php foreach ($cards as [$cls, $icon, $num, $label, $note, $key, $href, $good]): [$dTxt, $dCls] = month_delta($series[$key], $good); ?>
        <div class="col">
            <a href="<?= e($href) ?>" class="card-box stat-card reveal <?= $cls ?>">
                <div class="stat-top"><span class="stat-icon"><i class="bi <?= $icon ?>"></i></span><?= e($label) ?></div>
                <div class="stat-num"><?= $num ?></div>
                <div class="stat-foot">
                    <div><span class="stat-delta <?= $dCls ?>"><?= e($dTxt) ?></span><span class="stat-note"><?= e($note) ?></span></div>
                    <?= sparkline($series[$key]) ?>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="card-box h-100 reveal">
            <div class="card-head">
                <h2>Recent reports</h2>
                <a href="reports.php" class="btn btn-sm btn-ghost ms-auto">View all</a>
            </div>
            <div class="table-responsive">
                <table class="table table-modern align-middle">
                    <thead><tr><th>Code</th><th>Title</th><th>Location</th><?php if ($admin): ?><th>Reporter</th><?php endif; ?><th>Severity</th><th>Status</th><th>Incident date</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr class="row-<?= strtolower($r['severity']) ?>">
                            <td class="code-tag"><?= e($r['report_code']) ?></td>
                            <td class="cell-title"><?= e($r['title']) ?></td>
                            <td><?= e($r['building_name']) ?></td>
                            <?php if ($admin): ?><td><?= e($r['reporter']) ?></td><?php endif; ?>
                            <td><?= sev_badge($r['severity']) ?></td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td class="text-nowrap"><?= e(fmt_dt($r['incident_datetime'], 'M j, Y')) ?></td>
                            <td class="text-end"><button class="btn btn-xs btn-ghost" data-fragment="report_detail.php?id=<?= (int)$r['id'] ?>" data-title="Report Details" aria-label="View report"><i class="bi bi-eye"></i></button></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?><tr><td colspan="8"><div class="empty-state"><i class="bi bi-inbox"></i>No reports yet. Use <strong>Quick report</strong> to submit the first one.</div></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$latestNews = [];
try { $latestNews = q("SELECT id, title, category, summary, created_at, is_pinned FROM news WHERE status = 'published' ORDER BY is_pinned DESC, created_at DESC, id DESC LIMIT 3")->fetchAll(); } catch (Throwable $e) {}
?>
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="card-box reveal">
            <div class="card-head"><i class="bi bi-newspaper"></i><h2>Latest news</h2><a href="news.php" class="btn btn-xs btn-ghost ms-auto">All news</a></div>
            <div class="card-body-pad">
                <?php if (!$latestNews): ?><div class="empty-state py-3"><i class="bi bi-newspaper"></i>No news posted yet.</div><?php endif; ?>
                <div class="row g-3">
                <?php foreach ($latestNews as $n): ?>
                    <div class="col-md-4">
                        <a href="news.php?id=<?= (int)$n['id'] ?>" class="news-mini d-block text-decoration-none">
                            <div class="small text-muted mb-1"><?= $n['is_pinned'] ? '<i class="bi bi-pin-angle-fill me-1"></i>' : '' ?><?= e($n['category']) ?> · <?= e(fmt_dt($n['created_at'], 'M j')) ?></div>
                            <div class="fw-semibold mb-1"><?= e($n['title']) ?></div>
                            <div class="small text-muted"><?= e($n['summary'] ?: '') ?></div>
                        </a>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card-box h-100 reveal">
            <div class="card-head"><h2>By status</h2></div>
            <div class="card-body-pad">
                <?php foreach (STATUSES as $i => $st): $n = $stData[$i]; $share = $pct($n, $stats['total']); ?>
                    <div class="mix-row st-<?= $statusKey[$st] ?? 'closed' ?>-r">
                        <span class="lbl" style="width:6.4rem"><?= e($st) ?></span>
                        <div class="mix-track"><div class="mix-fill" data-pct="<?= $share ?>"></div></div>
                        <span class="val"><?= $n ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card-box h-100 reveal">
            <div class="card-head"><h2>Top locations</h2><span class="ms-auto eyebrow">Top 8</span></div>
            <div class="card-body-pad">
                <?php foreach ($locRows as $i => $lr): $n = (int)$lr['c']; ?>
                    <div class="rank-row">
                        <span class="n"><?= $i + 1 ?></span>
                        <div class="t"><span><?= e($lr['b']) ?></span><div class="mix-track" style="height:5px"><div class="mix-fill" data-pct="<?= $pct($n, $locMax) ?>"></div></div></div>
                        <span class="c"><?= $n ?></span>
                    </div>
                <?php endforeach; ?>
                <?php if (!$locRows): ?><div class="empty-state"><i class="bi bi-bar-chart"></i>No data yet.</div><?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
