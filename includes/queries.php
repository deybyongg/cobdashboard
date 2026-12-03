<?php

$sqlLatest = "
    SELECT *
    FROM cob_daily_summary
    ORDER BY cob_date DESC
    LIMIT 1
";

$stmtLatest = $pdo->query($sqlLatest);
$latest = $stmtLatest->fetch(PDO::FETCH_ASSOC);

//

if (!empty($startDate) && !empty($endDate)) {

    // Manual date-to-date filter
    $sqlTrend = "
        SELECT
            cob_date,
            application_duration,
            system_wide_duration,
            reporting_duration,
            start_of_day_duration,
            online_duration,
            total_duration,
            stage_duration
        FROM cob_daily_summary
        WHERE cob_date BETWEEN :start_date AND :end_date
        ORDER BY cob_date ASC
    ";

    $stmtTrend = $pdo->prepare($sqlTrend);
    $stmtTrend->bindValue(':start_date', $startDate);
    $stmtTrend->bindValue(':end_date', $endDate);
    $stmtTrend->execute();

    $trendData = $stmtTrend->fetchAll(PDO::FETCH_ASSOC);

} else {

    // Quick range = last N COB records with data
    $sqlTrend = "
        SELECT *
        FROM (
            SELECT
                cob_date,
                application_duration,
                system_wide_duration,
                reporting_duration,
                start_of_day_duration,
                online_duration,
                total_duration,
                stage_duration
            FROM cob_daily_summary
            ORDER BY cob_date DESC
            LIMIT :limit_count
        ) recent_cob
        ORDER BY cob_date ASC
    ";

    $stmtTrend = $pdo->prepare($sqlTrend);
    $stmtTrend->bindValue(':limit_count', (int)$quickRange, PDO::PARAM_INT);
    $stmtTrend->execute();

    $trendData = $stmtTrend->fetchAll(PDO::FETCH_ASSOC);
}

//

$stmtAlertCount = $pdo->query("
    SELECT COUNT(*)
    FROM cob_daily_summary
    WHERE
        application_exceed_duration > INTERVAL '0'
        OR system_wide_exceed_duration > INTERVAL '0'
        OR reporting_exceed_duration > INTERVAL '0'
        OR start_of_day_exceed_duration > INTERVAL '0'
        OR online_exceed_duration > INTERVAL '0'
");
$alertTotalRows = (int) $stmtAlertCount->fetchColumn();
$alertTotalPages = max(1, (int) ceil($alertTotalRows / $alertRowsPerPage));
$alertPage = min($alertPage, $alertTotalPages);
$alertOffset = ($alertPage - 1) * $alertRowsPerPage;

$sqlAlerts = "
    SELECT
        cob_date,
        application_exceed_duration,
        system_wide_exceed_duration,
        reporting_exceed_duration,
        start_of_day_exceed_duration,
        online_exceed_duration
    FROM cob_daily_summary
    WHERE
        application_exceed_duration > INTERVAL '0'
        OR system_wide_exceed_duration > INTERVAL '0'
        OR reporting_exceed_duration > INTERVAL '0'
        OR start_of_day_exceed_duration > INTERVAL '0'
        OR online_exceed_duration > INTERVAL '0'
    ORDER BY cob_date DESC
    LIMIT :limit_count OFFSET :offset_count
";

$stmtAlerts = $pdo->prepare($sqlAlerts);
$stmtAlerts->bindValue(':limit_count', $alertRowsPerPage, PDO::PARAM_INT);
$stmtAlerts->bindValue(':offset_count', $alertOffset, PDO::PARAM_INT);
$stmtAlerts->execute();

$alerts = $stmtAlerts->fetchAll(PDO::FETCH_ASSOC);

//

$avgStageFilter = $_GET['avg_stage_filter'] ?? 'selected';

if ($avgStageFilter === 'this_month') {

    $sqlAverageStage = "
        SELECT
            TO_CHAR(AVG(application_duration), 'HH24:MI:SS') AS avg_application,
            TO_CHAR(AVG(system_wide_duration), 'HH24:MI:SS') AS avg_system_wide,
            TO_CHAR(AVG(reporting_duration), 'HH24:MI:SS') AS avg_reporting,
            TO_CHAR(AVG(start_of_day_duration), 'HH24:MI:SS') AS avg_start_of_day,
            TO_CHAR(AVG(online_duration), 'HH24:MI:SS') AS avg_online
        FROM cob_daily_summary
        WHERE DATE_TRUNC('month', cob_date) = DATE_TRUNC('month', CURRENT_DATE)
    ";

    $stmtAverageStage = $pdo->query($sqlAverageStage);

} elseif ($avgStageFilter === 'last_month') {

    $sqlAverageStage = "
        SELECT
            TO_CHAR(AVG(application_duration), 'HH24:MI:SS') AS avg_application,
            TO_CHAR(AVG(system_wide_duration), 'HH24:MI:SS') AS avg_system_wide,
            TO_CHAR(AVG(reporting_duration), 'HH24:MI:SS') AS avg_reporting,
            TO_CHAR(AVG(start_of_day_duration), 'HH24:MI:SS') AS avg_start_of_day,
            TO_CHAR(AVG(online_duration), 'HH24:MI:SS') AS avg_online
        FROM cob_daily_summary
        WHERE DATE_TRUNC('month', cob_date) = DATE_TRUNC('month', CURRENT_DATE - INTERVAL '1 month')
    ";

    $stmtAverageStage = $pdo->query($sqlAverageStage);

} elseif ($avgStageFilter === 'last_3_months') {

    $sqlAverageStage = "
        SELECT
            TO_CHAR(AVG(application_duration), 'HH24:MI:SS') AS avg_application,
            TO_CHAR(AVG(system_wide_duration), 'HH24:MI:SS') AS avg_system_wide,
            TO_CHAR(AVG(reporting_duration), 'HH24:MI:SS') AS avg_reporting,
            TO_CHAR(AVG(start_of_day_duration), 'HH24:MI:SS') AS avg_start_of_day,
            TO_CHAR(AVG(online_duration), 'HH24:MI:SS') AS avg_online
        FROM cob_daily_summary
        WHERE cob_date >= CURRENT_DATE - INTERVAL '3 months'
    ";

    $stmtAverageStage = $pdo->query($sqlAverageStage);

} elseif ($avgStageFilter === 'all') {

    $sqlAverageStage = "
        SELECT
            TO_CHAR(AVG(application_duration), 'HH24:MI:SS') AS avg_application,
            TO_CHAR(AVG(system_wide_duration), 'HH24:MI:SS') AS avg_system_wide,
            TO_CHAR(AVG(reporting_duration), 'HH24:MI:SS') AS avg_reporting,
            TO_CHAR(AVG(start_of_day_duration), 'HH24:MI:SS') AS avg_start_of_day,
            TO_CHAR(AVG(online_duration), 'HH24:MI:SS') AS avg_online
        FROM cob_daily_summary
    ";

    $stmtAverageStage = $pdo->query($sqlAverageStage);

} else {

    // selected/global dashboard filter
    if (!empty($startDate) && !empty($endDate)) {
        $sqlAverageStage = "
            SELECT
                TO_CHAR(AVG(application_duration), 'HH24:MI:SS') AS avg_application,
                TO_CHAR(AVG(system_wide_duration), 'HH24:MI:SS') AS avg_system_wide,
                TO_CHAR(AVG(reporting_duration), 'HH24:MI:SS') AS avg_reporting,
                TO_CHAR(AVG(start_of_day_duration), 'HH24:MI:SS') AS avg_start_of_day,
                TO_CHAR(AVG(online_duration), 'HH24:MI:SS') AS avg_online
            FROM cob_daily_summary
            WHERE cob_date BETWEEN :start_date AND :end_date
        ";

        $stmtAverageStage = $pdo->prepare($sqlAverageStage);
        $stmtAverageStage->bindValue(':start_date', $startDate);
        $stmtAverageStage->bindValue(':end_date', $endDate);
        $stmtAverageStage->execute();

    } else {
        $sqlAverageStage = "
            SELECT
                TO_CHAR(AVG(application_duration), 'HH24:MI:SS') AS avg_application,
                TO_CHAR(AVG(system_wide_duration), 'HH24:MI:SS') AS avg_system_wide,
                TO_CHAR(AVG(reporting_duration), 'HH24:MI:SS') AS avg_reporting,
                TO_CHAR(AVG(start_of_day_duration), 'HH24:MI:SS') AS avg_start_of_day,
                TO_CHAR(AVG(online_duration), 'HH24:MI:SS') AS avg_online
            FROM (
                SELECT *
                FROM cob_daily_summary
                ORDER BY cob_date DESC
                LIMIT :limit_count
            ) recent_cob
        ";

        $stmtAverageStage = $pdo->prepare($sqlAverageStage);
        $stmtAverageStage->bindValue(':limit_count', (int)$quickRange, PDO::PARAM_INT);
        $stmtAverageStage->execute();
    }
}
$averageStage = $stmtAverageStage->fetch(PDO::FETCH_ASSOC);

//

$sqlWeeklyAverage = "
    SELECT
        TO_CHAR(MIN(cob_date), 'YYYY')
        || ' Week '
        || TO_CHAR(MIN(cob_date), 'IW')
        || ' ('
        || TO_CHAR(MIN(cob_date), 'Mon DD')
        || '-'
        || TO_CHAR(MAX(cob_date), 'DD')
        || ')' AS week_label,

        TO_CHAR(
            AVG(total_duration),
            'HH24:MI:SS'
        ) AS avg_total_duration

    FROM cob_daily_summary
    GROUP BY TO_CHAR(cob_date, 'IYYY-IW')
    ORDER BY MIN(cob_date) DESC
    LIMIT 5
";

$stmtWeeklyAverage = $pdo->query($sqlWeeklyAverage);
$weeklyAverageRows = $stmtWeeklyAverage->fetchAll(PDO::FETCH_ASSOC);

//

$sqlMonthlyAverage = "
    SELECT

        TO_CHAR(cob_date, 'YYYY Month') AS month_label,
        TO_CHAR(
            AVG(total_duration),
            'HH24:MI:SS'
        ) AS avg_total_duration

    FROM cob_daily_summary
    GROUP BY TO_CHAR(cob_date, 'YYYY Month')
    ORDER BY MIN(cob_date) DESC
    LIMIT 5
";

$stmtMonthlyAverage = $pdo->query($sqlMonthlyAverage);
$monthlyAverageRows = $stmtMonthlyAverage->fetchAll(PDO::FETCH_ASSOC);

//

$stmtHistoryCount = $pdo->query("SELECT COUNT(*) FROM cob_daily_summary");
$historyTotalRows = (int) $stmtHistoryCount->fetchColumn();
$historyTotalPages = max(1, (int) ceil($historyTotalRows / $historyRowsPerPage));
$historyPage = min($historyPage, $historyTotalPages);
$historyOffset = ($historyPage - 1) * $historyRowsPerPage;

$sqlHistory = "
    SELECT
        cob_date,
        application_duration,
        application_exceed_duration,
        system_wide_duration,
        system_wide_exceed_duration,
        reporting_duration,
        reporting_exceed_duration,
        start_of_day_duration,
        start_of_day_exceed_duration,
        online_duration,
        online_exceed_duration,
        stage_duration,
        total_duration
    FROM cob_daily_summary
    ORDER BY cob_date DESC
    LIMIT :limit_count OFFSET :offset_count
";

$stmtHistory = $pdo->prepare($sqlHistory);
$stmtHistory->bindValue(':limit_count', $historyRowsPerPage, PDO::PARAM_INT);
$stmtHistory->bindValue(':offset_count', $historyOffset, PDO::PARAM_INT);
$stmtHistory->execute();

$historyRows = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

//

$sqlMostExceededStage = "
    SELECT stage_name, exceed_count
    FROM (
        SELECT 'Application' AS stage_name, COUNT(*) AS exceed_count
        FROM cob_daily_summary
        WHERE application_exceed_duration > INTERVAL '0'

        UNION ALL

        SELECT 'System Wide' AS stage_name, COUNT(*) AS exceed_count
        FROM cob_daily_summary
        WHERE system_wide_exceed_duration > INTERVAL '0'

        UNION ALL

        SELECT 'Reporting' AS stage_name, COUNT(*) AS exceed_count
        FROM cob_daily_summary
        WHERE reporting_exceed_duration > INTERVAL '0'

        UNION ALL

        SELECT 'Start of Day' AS stage_name, COUNT(*) AS exceed_count
        FROM cob_daily_summary
        WHERE start_of_day_exceed_duration > INTERVAL '0'

        UNION ALL

        SELECT 'Online' AS stage_name, COUNT(*) AS exceed_count
        FROM cob_daily_summary
        WHERE online_exceed_duration > INTERVAL '0'
    ) stage_counts
    ORDER BY exceed_count DESC
";

$stmtMostExceededStage = $pdo->query($sqlMostExceededStage);
$mostExceededRows = $stmtMostExceededStage->fetchAll(PDO::FETCH_ASSOC);

//

$sqlThresholdSummary = "
    SELECT
        COUNT(*) FILTER (WHERE application_exceed_duration > INTERVAL '0') AS application_alerts,
        COUNT(*) FILTER (WHERE system_wide_exceed_duration > INTERVAL '0') AS system_wide_alerts,
        COUNT(*) FILTER (WHERE reporting_exceed_duration > INTERVAL '0') AS reporting_alerts,
        COUNT(*) FILTER (WHERE start_of_day_exceed_duration > INTERVAL '0') AS start_of_day_alerts,
        COUNT(*) FILTER (WHERE online_exceed_duration > INTERVAL '0') AS online_alerts
    FROM cob_daily_summary
";

$stmtThresholdSummary = $pdo->query($sqlThresholdSummary);
$thresholdSummary = $stmtThresholdSummary->fetch(PDO::FETCH_ASSOC);

?>
