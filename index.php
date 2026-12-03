<?php
require_once "config/db.php";

$quickRange = is_string($_GET['range'] ?? null) ? $_GET['range'] : '7';
$startDate = is_string($_GET['start_date'] ?? null) ? $_GET['start_date'] : '';
$endDate = is_string($_GET['end_date'] ?? null) ? $_GET['end_date'] : '';
$avgStageFilter = is_string($_GET['avg_stage_filter'] ?? null) ? $_GET['avg_stage_filter'] : 'selected';
$averageFilterLabels = [
    'selected' => 'Selected date range',
    'this_month' => 'This month',
    'last_month' => 'Last month',
    'last_3_months' => 'Last 3 months',
    'all' => 'All data'
];
if (!isset($averageFilterLabels[$avgStageFilter])) {
    $avgStageFilter = 'selected';
}
$filterError = '';

if (!in_array($quickRange, ['3', '7', '30', 'custom'], true)) {
    $quickRange = '7';
}

function isValidDateInput($value) {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

$customRangeRequested = $quickRange === 'custom' || $startDate !== '' || $endDate !== '';
if ($customRangeRequested) {
    if (
        $startDate === '' ||
        $endDate === '' ||
        !isValidDateInput($startDate) ||
        !isValidDateInput($endDate) ||
        $startDate > $endDate
    ) {
        $filterError = 'Choose a valid start and end date, with the start date on or before the end date.';
        $startDate = '';
        $endDate = '';
        $quickRange = '7';
    } else {
        $quickRange = 'custom';
    }
}

$alertPage = isset($_GET['alert_page']) ? max(1, (int)$_GET['alert_page']) : 1;
$historyPage = isset($_GET['history_page']) ? max(1, (int)$_GET['history_page']) : 1;

$alertRowsPerPage = 5;
$historyRowsPerPage = 10;

$alertOffset = ($alertPage - 1) * $alertRowsPerPage;
$historyOffset = ($historyPage - 1) * $historyRowsPerPage;

$thresholdMap = [
    'cardbank' => [
        'application' => 40,
        'systemWide'  => 180,
        'reporting'   => 180,
        'startOfDay'  => 150,
        'online'      => 15
    ],
    'sme' => [
        'application' => 10,
        'systemWide'  => 120,
        'reporting'   => 90,
        'startOfDay'  => 120,
        'online'      => 60
    ],
    'rbi' => [
        'application' => 15,
        'systemWide'  => 180,
        'reporting'   => 135,
        'startOfDay'  => 135,
        'online'      => 45
    ]
];

$thresholds = $thresholdMap[$bank] ?? $thresholdMap['cardbank'];
$stageDefinitions = [
    ['key' => 'application', 'label' => 'Application', 'exceed_key' => 'application_exceed_duration'],
    ['key' => 'systemWide', 'label' => 'System Wide', 'exceed_key' => 'system_wide_exceed_duration'],
    ['key' => 'reporting', 'label' => 'Reporting', 'exceed_key' => 'reporting_exceed_duration'],
    ['key' => 'startOfDay', 'label' => 'Start of Day', 'exceed_key' => 'start_of_day_exceed_duration'],
    ['key' => 'online', 'label' => 'Online', 'exceed_key' => 'online_exceed_duration']
];

if (!empty($startDate) && !empty($endDate)) {
    $filterStartDate = $startDate;
    $filterEndDate = $endDate;
} else {
    $filterEndDate = date('Y-m-d');

    if ($quickRange === '3') {
        $filterStartDate = date('Y-m-d', strtotime('-2 days'));
    } elseif ($quickRange === '30') {
        $filterStartDate = date('Y-m-d', strtotime('-29 days'));
    } else {
        $filterStartDate = date('Y-m-d', strtotime('-6 days'));
    }
}

function intervalToMinutes($value) {
    if (!$value) return 0;

    $parts = explode(':', $value);
    if (count($parts) < 3) return 0;

    return ((int)$parts[0] * 60) + (int)$parts[1] + ((int)$parts[2] / 60);
}

function formatMinutes($minutes) {
    $totalMinutes = (int) round($minutes);
    return sprintf('%02d:%02d', intdiv($totalMinutes, 60), $totalMinutes % 60);
}

function buildUrl($params = []) {
    $query = array_merge($_GET, $params);
    return 'index.php?' . http_build_query($query);
}

require_once "includes/queries.php";

$labels = [];
$appData = [];
$sysData = [];
$repData = [];
$sodData = [];
$onlineData = [];
$totalData = [];
$stageData = [];

foreach ($trendData as $row) {
    $labels[] = $row['cob_date'];
    $appData[] = intervalToMinutes($row['application_duration']);
    $sysData[] = intervalToMinutes($row['system_wide_duration']);
    $repData[] = intervalToMinutes($row['reporting_duration']);
    $sodData[] = intervalToMinutes($row['start_of_day_duration']);
    $onlineData[] = intervalToMinutes($row['online_duration']);
    $totalData[] = intervalToMinutes($row['total_duration']);
    $stageData[] = intervalToMinutes($row['stage_duration']);
}

$latestExceedStages = [];
if ($latest) {
    foreach ($stageDefinitions as $stage) {
        $duration = $latest[$stage['exceed_key']] ?? '00:00:00';
        if ($duration !== '00:00:00') {
            $latestExceedStages[] = [
                'label' => $stage['label'],
                'duration' => $duration
            ];
        }
    }
}
$hasExceed = !empty($latestExceedStages);
$statusLabel = !$latest ? 'NO DATA' : ($hasExceed ? 'EXCEEDED' : 'NORMAL');
$statusClass = !$latest ? 'status-unknown' : ($hasExceed ? 'status-alert' : 'status-normal');

$alertDisplayRows = [];
foreach ($alerts as $alert) {
    foreach ($stageDefinitions as $stage) {
        $duration = $alert[$stage['exceed_key']] ?? '00:00:00';
        if ($duration !== '00:00:00') {
            $alertDisplayRows[] = [
                'date' => $alert['cob_date'],
                'stage' => $stage['label'],
                'duration' => $duration
            ];
        }
    }
}

$filterSummary = $quickRange === 'custom'
    ? $startDate . ' to ' . $endDate
    : 'Last ' . $quickRange . ' COB records';
$stageThresholdSummary = [];
foreach ($stageDefinitions as $stage) {
    $stageThresholdSummary[] = $stage['label'] . ' ' . formatMinutes($thresholds[$stage['key']]);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Outsource Monitoring</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="css/dashboard.css" rel="stylesheet">
</head>

<body>

<div class="dashboard-layout">

    <aside class="sidebar">
        <div class="sidebar-brand">
        <img src="assets/cmit-logo.png" alt="CMIT Logo" class="sidebar-logo">
            <div>
                <h5>Outsource Monitoring</h5>
            </div>
        </div>

        <nav class="sidebar-menu">
            <a href="#dashboard" class="sidebar-link active">COB Dashboard</a>
            <a href="https://script.google.com/macros/s/AKfycbyW3jbLfz-Ixc83mQyV8mAlhJt8CmLOT3Hdu-dfsPInUEDw0armgEL-5qSl3bJ96XxF/exec" class="sidebar-link" target="_blank" rel="noopener noreferrer">Instapay Monitoring</a>
            <a href="http://10.200.7.112/monitoring/uptime-dashboard/public/index.html" class="sidebar-link" target="_blank" rel="noopener noreferrer">Services & Logs</a>
        </nav>
    </aside>

    <main class="dashboard-main" id="dashboard">

        <div class="container-fluid p-4">

            <div class="d-flex justify-content-between align-items-center mb-2 dashboard-header">
                <div>
                    <h1 class="dashboard-title">Dashboard</h1>
                    <div class="title-line mb-2"></div>

                </div>

                <div class="d-flex gap-3 align-items-center dashboard-header-controls">
                    <div class="filter-box">
                        <i class="bi bi-calendar-range" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($filterSummary) ?></span>
                    </div>

                    <div class="d-flex gap-2 bank-switcher" role="group" aria-label="Select institution">

                        <a href="<?= htmlspecialchars(buildUrl(['bank' => 'cardbank', 'alert_page' => 1, 'history_page' => 1])) ?>"
                        class="bank-btn <?= $bank === 'cardbank' ? 'active' : '' ?>"
                        <?= $bank === 'cardbank' ? 'aria-current="page"' : '' ?>>
                            CARD Bank
                        </a>

                        <a href="<?= htmlspecialchars(buildUrl(['bank' => 'sme', 'alert_page' => 1, 'history_page' => 1])) ?>"
                        class="bank-btn <?= $bank === 'sme' ? 'active' : '' ?>"
                        <?= $bank === 'sme' ? 'aria-current="page"' : '' ?>>
                            CARD SME
                        </a>

                        <a href="<?= htmlspecialchars(buildUrl(['bank' => 'rbi', 'alert_page' => 1, 'history_page' => 1])) ?>"
                        class="bank-btn <?= $bank === 'rbi' ? 'active' : '' ?>"
                        <?= $bank === 'rbi' ? 'aria-current="page"' : '' ?>>
                            CARD RBI
                        </a>

                    </div>

                    <div class="refresh-control">
                        <span class="refresh-status">
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                            Updated <time id="last-updated" datetime="<?= htmlspecialchars(date(DATE_ATOM)) ?>"><?= htmlspecialchars(date('H:i:s')) ?></time>
                            <span id="refresh-countdown">| Refreshes in 60s</span>
                        </span>
                        <button id="refresh-toggle" class="refresh-toggle" type="button" aria-pressed="false">
                            <i class="bi bi-pause-fill" aria-hidden="true"></i>
                            <span>Pause refresh</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-3">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card card-box kpi-card">
                        <div class="card-body d-flex justify-content-between align-items-center">

                            <div>
                                <div class="kpi-label">
                                    Latest COB Date
                                </div>

                                <div class="kpi-value">
                                    <?= htmlspecialchars($latest['cob_date'] ?? '-') ?>
                                </div>

                                <div class="kpi-subtext">
                                    Most recent completed COB
                                </div>
                            </div>

                            <div class="kpi-icon blue">
                                <i class="bi bi-calendar-check"></i>
                            </div>

                        </div>

                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card card-box kpi-card success-border">
                        <div class="card-body d-flex justify-content-between align-items-center">

                            <div>
                                <div class="kpi-label">
                                    Total Duration
                                </div>

                                <div class="kpi-value">
                                    <?= htmlspecialchars($latest['total_duration'] ?? '-') ?>
                                </div>

                                <div class="kpi-subtext">
                                    Overall COB processing time
                                </div>
                            </div>

                            <div class="kpi-icon green">
                                <i class="bi bi-clock-history"></i>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card card-box kpi-card">
                        <div class="card-body d-flex justify-content-between align-items-center">

                            <div>
                                <div class="kpi-label">
                                    Stage Duration
                                </div>

                                <div class="kpi-value">
                                    <?= htmlspecialchars($latest['stage_duration'] ?? '-') ?>
                                </div>

                                <div class="kpi-subtext">
                                    Sum of all COB stages
                                </div>

                            </div>

                            <div class="kpi-icon blue">
                                <i class="bi bi-stopwatch"></i>
                            </div>

                        </div>

                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card card-box kpi-card <?= !$latest ? 'neutral-border' : ($hasExceed ? 'alert-border' : 'success-border') ?>">
                        <div class="card-body d-flex justify-content-between align-items-center">

                            <div>
                                <div class="kpi-label">
                                    Status
                                </div>

                                <div class="kpi-value <?= $statusClass ?>">
                                    <?= $statusLabel ?>
                                </div>

                                    <div class="kpi-subtext">
                                        <?= $latest ? 'Latest COB ' . htmlspecialchars($latest['cob_date']) : 'No COB records available' ?>
                                    </div>
                                    <?php if ($hasExceed): ?>
                                        <ul class="status-exceed-list">
                                            <?php foreach ($latestExceedStages as $stage): ?>
                                                <li><?= htmlspecialchars($stage['label']) ?> exceeded by <?= htmlspecialchars($stage['duration']) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php elseif ($latest): ?>
                                        <div class="status-clear-note">All stages within threshold</div>
                                    <?php endif; ?>
                            </div>

                                <div class="kpi-icon <?= !$latest ? 'blue' : ($hasExceed ? 'red' : 'green') ?>">
                                    <i class="bi <?= !$latest ? 'bi-question-circle' : ($hasExceed ? 'bi-exclamation-triangle' : 'bi-check-circle') ?>" aria-hidden="true"></i>
                            </div>

                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-box mb-2">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">

                        <input type="hidden" name="bank" value="<?= htmlspecialchars($bank) ?>">
                        <input type="hidden" name="avg_stage_filter" value="<?= htmlspecialchars($avgStageFilter) ?>">

                        <?php if ($filterError !== ''): ?>
                            <div class="col-12">
                                <div class="alert alert-warning mb-0" role="alert">
                                    <?= htmlspecialchars($filterError) ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="col-md-3">
                            <label for="start-date" class="form-label fw-bold">Start Date</label>
                            <input type="date"
                                id="start-date"
                                name="start_date"
                                class="form-control"
                                value="<?= htmlspecialchars($startDate) ?>">
                        </div>

                        <div class="col-md-3">
                            <label for="end-date" class="form-label fw-bold">End Date</label>
                            <input type="date"
                                id="end-date"
                                name="end_date"
                                class="form-control"
                                value="<?= htmlspecialchars($endDate) ?>">
                        </div>

                        <div class="col-md-3">
                            <label for="quick-range" class="form-label fw-bold">Date Range</label>
                            <select id="quick-range" name="range" class="form-select">
                                <option value="3" <?= $quickRange === '3' ? 'selected' : '' ?>>Last 3 COB records</option>
                                <option value="7" <?= $quickRange === '7' ? 'selected' : '' ?>>Last 7 COB records</option>
                                <option value="30" <?= $quickRange === '30' ? 'selected' : '' ?>>Last 30 COB records</option>
                                <option value="custom" <?= $quickRange === 'custom' ? 'selected' : '' ?>>Custom dates</option>
                            </select>
                        </div>

                        <div class="col-md-3 d-flex gap-2">
                            <button type="submit" class="apply-filter-btn w-100">
                                <i class="bi bi-funnel" aria-hidden="true"></i> Apply Filter
                            </button>

                            <a href="index.php?bank=<?= urlencode($bank) ?>&range=7"
                            class="reset-btn w-100">
                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reset
                            </a>
                        </div>

                    </form>
                </div>
            </div>

            <div id="charts" class="row g-2">
                <div class="col-12 col-xl-6">
                    <div class="card card-box chart-card">
                        <div class="card-body">
                            <h4 class="mb-4">COB Duration per Stage</h4>
                            <p class="chart-context">Dashed markers show stage limits (HH:MM): <?= htmlspecialchars(implode(' | ', $stageThresholdSummary)) ?></p>
                            <div class="chart-container">
                                <?php if (!empty($trendData)): ?>
                                    <canvas id="stageChart" role="img" aria-label="COB duration per stage over the selected date range"></canvas>
                                <?php else: ?>
                                    <div class="chart-empty-state">No COB records found for this date range.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-6">
                    <div class="card card-box chart-card">
                        <div class="card-body">
                            <h4 class="mb-2">Total COB Duration</h4>
                            <p class="chart-context">Compare the full COB duration with the sum of the individual stage durations.</p>
                            <div class="chart-container">
                                <?php if (!empty($trendData)): ?>
                                    <canvas id="totalChart" role="img" aria-label="Total COB duration compared with stage duration over the selected date range"></canvas>
                                <?php else: ?>
                                    <div class="chart-empty-state">No COB records found for this date range.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="analytics" class="row g-4 mt-1">

                <!-- AVERAGE STAGE DURATION -->
                <div id="average-stage-card" class="col-12 col-md-6 col-xl-4">
                    <div class="card card-box analytics-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-4">
                                <div>
                                    <h4 class="mb-1">
                                        Average Duration per Stage
                                    </h4>

                                    <small class="text-muted">
                                        <?= htmlspecialchars($averageFilterLabels[$avgStageFilter]) ?>
                                    </small>
                                </div>

                                <form method="GET">

                                    <div class="dropdown">
                                        <button
                                            class="analytics-filter-btn dropdown-toggle"
                                            type="button"
                                            data-bs-toggle="dropdown"
                                            aria-expanded="false"
                                            aria-label="Choose average period"
                                            title="Choose average period">
                                            <i class="bi bi-sliders" aria-hidden="true"></i>
                                        </button>

                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <a class="dropdown-item"
                                                href="<?= htmlspecialchars(buildUrl(['avg_stage_filter' => 'selected'])) ?>#average-stage-card">
                                                    Selected Filter
                                                </a>
                                            </li>

                                            <li>
                                                <a class="dropdown-item"
                                                href="<?= htmlspecialchars(buildUrl(['avg_stage_filter' => 'this_month'])) ?>#average-stage-card">
                                                    This Month
                                                </a>
                                            </li>

                                            <li>
                                                <a class="dropdown-item"
                                                href="<?= htmlspecialchars(buildUrl(['avg_stage_filter' => 'last_month'])) ?>#average-stage-card">
                                                    Last Month
                                                </a>
                                            </li>

                                            <li>
                                                <a class="dropdown-item"
                                                href="<?= htmlspecialchars(buildUrl(['avg_stage_filter' => 'last_3_months'])) ?>#average-stage-card">
                                                    Last 3 Months
                                                </a>
                                            </li>

                                            <li>
                                                <a class="dropdown-item"
                                                href="<?= htmlspecialchars(buildUrl(['avg_stage_filter' => 'all'])) ?>#average-stage-card">
                                                    All Data
                                                </a>
                                            </li>
                                        </ul>
                                    </div>
                                </form>
                            </div>

                            <div class="average-stage-list">

                                <div class="average-stage-item">
                                    <span>Application</span>
                                    <strong>
                                        <?= htmlspecialchars($averageStage['avg_application'] ?? '-') ?>
                                    </strong>
                                </div>

                                <div class="average-stage-item">
                                    <span>System Wide</span>
                                    <strong>
                                        <?= htmlspecialchars($averageStage['avg_system_wide'] ?? '-') ?>
                                    </strong>
                                </div>

                                <div class="average-stage-item">
                                    <span>Reporting</span>
                                    <strong>
                                        <?= htmlspecialchars($averageStage['avg_reporting'] ?? '-') ?>
                                    </strong>
                                </div>

                                <div class="average-stage-item">
                                    <span>Start of Day</span>
                                    <strong>
                                        <?= htmlspecialchars($averageStage['avg_start_of_day'] ?? '-') ?>
                                    </strong>
                                </div>

                                <div class="average-stage-item">
                                    <span>Online</span>
                                    <strong>
                                        <?= htmlspecialchars($averageStage['avg_online'] ?? '-') ?>
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- WEEKLY AVG TOTAL COB -->
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card card-box analytics-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div>
                                    <h4 class="mb-1">
                                        Weekly Avg COB
                                    </h4>

                                    <small class="text-muted">
                                        Average total COB duration
                                    </small>
                                </div>
                            </div>

                            <div class="average-stage-list">
                                <?php foreach ($weeklyAverageRows as $row): ?>

                                    <div class="average-stage-item">
                                        <span>
                                            <?= htmlspecialchars($row['week_label']) ?>
                                        </span>

                                        <strong>
                                            <?= htmlspecialchars($row['avg_total_duration']) ?>
                                        </strong>
                                    </div>

                                <?php endforeach; ?>

                            </div>
                        </div>
                    </div>
                </div>

                <!-- MONTHLY AVG TOTAL COB -->
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card card-box analytics-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div>
                                    <h4 class="mb-1">
                                        Monthly Avg COB
                                    </h4>

                                    <small class="text-muted">
                                        Average total COB duration
                                    </small>
                                </div>
                            </div>

                            <div class="average-stage-list">
                                <?php foreach ($monthlyAverageRows as $row): ?>
                                    <div class="average-stage-item">
                                        <span>
                                            <?= htmlspecialchars($row['month_label']) ?>
                                        </span>

                                        <strong>
                                            <?= htmlspecialchars($row['avg_total_duration']) ?>
                                        </strong>
                                    </div>

                                <?php endforeach; ?>

                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <div class="row g-4 mt-2">
                <div class="col-12 col-lg-6">
                    <div id="exceed-alerts" class="card card-box h-100">
                        <div class="card-body">
                            <h4 class="mb-2">Recent Exceed Alerts</h4>
                            <p class="summary-context">Latest alerting COB records across all dates</p>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>COB Date</th>
                                            <th>Exceeded Stage</th>
                                            <th>Exceed Duration</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($alertDisplayRows)): ?>
                                            <?php foreach ($alertDisplayRows as $alertRow): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($alertRow['date']) ?></td>
                                                    <td><?= htmlspecialchars($alertRow['stage']) ?></td>
                                                    <td class="text-danger fw-bold"><?= htmlspecialchars($alertRow['duration']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="3" class="text-center">
                                                    <span class="empty-state-icon"><i class="bi bi-check-circle" aria-hidden="true"></i></span>
                                                    <span class="text-success fw-bold">No exceed alerts found.</span>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>

                                <div class="table-pagination">
                                    <span class="pagination-summary">
                                        <?= $alertTotalRows === 0 ? 'No records' : 'COB records ' . ($alertOffset + 1) . '-' . min($alertOffset + $alertRowsPerPage, $alertTotalRows) . ' of ' . $alertTotalRows ?>
                                    </span>
                                    <div class="d-flex gap-2">

                                        <?php if ($alertPage > 1): ?>
                                            <a href="<?= htmlspecialchars(buildUrl(['alert_page' => $alertPage - 1])) ?>#exceed-alerts"
                                            class="pagination-btn">
                                                Previous
                                            </a>
                                        <?php else: ?>
                                            <span class="pagination-btn disabled" aria-disabled="true">Previous</span>
                                        <?php endif; ?>

                                        <?php if ($alertPage < $alertTotalPages): ?>
                                            <a href="<?= htmlspecialchars(buildUrl(['alert_page' => $alertPage + 1])) ?>#exceed-alerts"
                                            class="pagination-btn">
                                                Next
                                            </a>
                                        <?php else: ?>
                                            <span class="pagination-btn disabled" aria-disabled="true">Next</span>
                                        <?php endif; ?>

                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- OPERATIONAL SUMMARY -->
                <div class="col-12 col-sm-6 col-lg-3">

                    <!-- THRESHOLD SUMMARY -->
                    <div class="card card-box mb-4">
                        <div class="card-body">
                            <h4 class="mb-2">
                                All-time Threshold Summary
                            </h4>
                            <p class="summary-context">Across all available COB records</p>

                            <div class="summary-list">

                                <div class="summary-item">
                                    <span>Application</span>
                                    <strong class="<?= $thresholdSummary['application_alerts'] > 0 ? 'text-danger' : 'text-success' ?>" aria-label="<?= (int) $thresholdSummary['application_alerts'] ?> alerts">
                                        <?= (int) $thresholdSummary['application_alerts'] ?> alerts
                                    </strong>
                                </div>

                                <div class="summary-item">
                                    <span>System Wide</span>
                                    <strong class="<?= $thresholdSummary['system_wide_alerts'] > 0 ? 'text-danger' : 'text-success' ?>" aria-label="<?= (int) $thresholdSummary['system_wide_alerts'] ?> alerts">
                                        <?= (int) $thresholdSummary['system_wide_alerts'] ?> alerts
                                    </strong>
                                </div>

                                <div class="summary-item">
                                    <span>Reporting</span>
                                    <strong class="<?= $thresholdSummary['reporting_alerts'] > 0 ? 'text-danger' : 'text-success' ?>" aria-label="<?= (int) $thresholdSummary['reporting_alerts'] ?> alerts">
                                        <?= (int) $thresholdSummary['reporting_alerts'] ?> alerts
                                    </strong>
                                </div>

                                <div class="summary-item">
                                    <span>Start of Day</span>
                                    <strong class="<?= $thresholdSummary['start_of_day_alerts'] > 0 ? 'text-danger' : 'text-success' ?>" aria-label="<?= (int) $thresholdSummary['start_of_day_alerts'] ?> alerts">
                                        <?= (int) $thresholdSummary['start_of_day_alerts'] ?> alerts
                                    </strong>
                                </div>

                                <div class="summary-item">
                                    <span>Online</span>
                                    <strong class="<?= $thresholdSummary['online_alerts'] > 0 ? 'text-danger' : 'text-success' ?>" aria-label="<?= (int) $thresholdSummary['online_alerts'] ?> alerts">
                                        <?= (int) $thresholdSummary['online_alerts'] ?> alerts
                                    </strong>
                                </div>

                            </div>
                        </div>
                    </div>

                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <!-- MOST EXCEEDED STAGE -->
                    <div class="card card-box">
                        <div class="card-body">
                            <h4 class="mb-2">
                                Most Exceeded Stage
                            </h4>
                            <p class="summary-context">Exceedances across all available records</p>

                        <div class="summary-list">

                            <?php foreach ($mostExceededRows as $row): ?>

                                <div class="summary-item">

                                    <span>
                                        <?= htmlspecialchars($row['stage_name']) ?>
                                    </span>

                                    <strong>
                                        <?= htmlspecialchars($row['exceed_count']) ?>
                                    </strong>

                                </div>

                            <?php endforeach; ?>

                        </div>
                        </div>
                    </div>

                </div>
            </div>

            <div id="historical-data" class="card card-box mt-4">
                <div class="card-body">
                    <h4 class="mb-4">Historical COB Records</h4>
                    <p class="pagination-summary mb-2">
                        <?= $historyTotalRows === 0 ? 'No records' : 'Showing ' . ($historyOffset + 1) . '-' . min($historyOffset + $historyRowsPerPage, $historyTotalRows) . ' of ' . $historyTotalRows . ' records' ?>
                    </p>

                    <div class="table-responsive">
                        <table class="table table-hover table-striped align-middle text-center">
                            <thead>
                                <tr>
                                    <th>COB Date</th>
                                    <th>Application</th>
                                    <th>System Wide</th>
                                    <th>Reporting</th>
                                    <th>Start of Day</th>
                                    <th>Online</th>
                                    <th>Stage Duration</th>
                                    <th>Total Duration</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!empty($historyRows)): ?>
                                    <?php foreach ($historyRows as $row): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['cob_date']) ?></td>
                                            <td class="<?= $row['application_exceed_duration'] !== '00:00:00' ? 'table-danger fw-bold' : '' ?>">
                                                <?php if ($row['application_exceed_duration'] !== '00:00:00'): ?><span class="visually-hidden">Exceeded threshold: </span><?php endif; ?>
                                                <?= htmlspecialchars($row['application_duration']) ?>
                                            </td>

                                            <td class="<?= $row['system_wide_exceed_duration'] !== '00:00:00' ? 'table-danger fw-bold' : '' ?>">
                                                <?php if ($row['system_wide_exceed_duration'] !== '00:00:00'): ?><span class="visually-hidden">Exceeded threshold: </span><?php endif; ?>
                                                <?= htmlspecialchars($row['system_wide_duration']) ?>
                                            </td>

                                            <td class="<?= $row['reporting_exceed_duration'] !== '00:00:00' ? 'table-danger fw-bold' : '' ?>">
                                                <?php if ($row['reporting_exceed_duration'] !== '00:00:00'): ?><span class="visually-hidden">Exceeded threshold: </span><?php endif; ?>
                                                <?= htmlspecialchars($row['reporting_duration']) ?>
                                            </td>

                                            <td class="<?= $row['start_of_day_exceed_duration'] !== '00:00:00' ? 'table-danger fw-bold' : '' ?>">
                                                <?php if ($row['start_of_day_exceed_duration'] !== '00:00:00'): ?><span class="visually-hidden">Exceeded threshold: </span><?php endif; ?>
                                                <?= htmlspecialchars($row['start_of_day_duration']) ?>
                                            </td>

                                            <td class="<?= $row['online_exceed_duration'] !== '00:00:00' ? 'table-danger fw-bold' : '' ?>">
                                                <?php if ($row['online_exceed_duration'] !== '00:00:00'): ?><span class="visually-hidden">Exceeded threshold: </span><?php endif; ?>
                                                <?= htmlspecialchars($row['online_duration']) ?>
                                            </td>

                                            <td class="fw-bold"><?= htmlspecialchars($row['stage_duration']) ?></td>
                                            <td class="fw-bold"><?= htmlspecialchars($row['total_duration']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted">
                                            No historical COB records found.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <div class="table-pagination">
                            <span class="pagination-summary">
                                Page <?= $historyPage ?> of <?= $historyTotalPages ?>
                            </span>
                            <div class="d-flex gap-2">

                                <?php if ($historyPage > 1): ?>
                                    <a href="<?= htmlspecialchars(buildUrl(['history_page' => $historyPage - 1 ])) ?>#historical-data"
                                    class="pagination-btn">
                                        Previous
                                    </a>
                                <?php else: ?>
                                    <span class="pagination-btn disabled" aria-disabled="true">Previous</span>
                                <?php endif; ?>

                                <?php if ($historyPage < $historyTotalPages): ?>
                                    <a href="<?= htmlspecialchars(buildUrl(['history_page' => $historyPage + 1])) ?>#historical-data"
                                    class="pagination-btn">
                                        Next
                                    </a>
                                <?php else: ?>
                                    <span class="pagination-btn disabled" aria-disabled="true">Next</span>
                                <?php endif; ?>

                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <script>
            const chartLabels = <?= json_encode($labels) ?>;
            const applicationData = <?= json_encode($appData) ?>;
            const systemWideData = <?= json_encode($sysData) ?>;
            const reportingData = <?= json_encode($repData) ?>;
            const startOfDayData = <?= json_encode($sodData) ?>;
            const onlineData = <?= json_encode($onlineData) ?>;
            const totalDurationData = <?= json_encode($totalData) ?>;
            const stageDurationData = <?= json_encode($stageData) ?>;
            const thresholds = <?= json_encode($thresholds) ?>;
        </script>

        <script>
            function updateActiveSidebarLink() {
                // Get current URL hash, default to #dashboard if none exists
                const currentHash = window.location.hash || '#dashboard';

                // Loop through internal navigation links only (ignoring links starting with http)
                document.querySelectorAll('.sidebar-link[href^="#"]').forEach(link => {
                    if (link.getAttribute('href') === currentHash) {
                        link.classList.add('active');
                    } else {
                        link.classList.remove('active');
                    }
                });
            }

            // Run whenever the hash in the URL changes or on page load/refresh
            window.addEventListener('hashchange', updateActiveSidebarLink);
            window.addEventListener('DOMContentLoaded', updateActiveSidebarLink);
        </script>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script src="js/dashboard.js">
        </script>

    </main>
</div>
</body>
</html>
