
<?php
session_start();

require_once "db.php";
require_once __DIR__ . '/notification_helpers.php';
date_default_timezone_set('Asia/Manila');

// Check if the user is logged in as admin
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header("Location: loginasstud.html");
    exit();
}

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$adminCsrfField = "<input type='hidden' name='csrf_token' value='" .
    htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') .
    "'>";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';


$settingsResult = $conn->query(
    "SELECT * FROM site_settings WHERE id = 1"
);
$settings = $settingsResult
    ? $settingsResult->fetch_assoc()
    : [];

$dashboardTimezone = new DateTimeZone('Asia/Manila');
$todayStart = new DateTimeImmutable('today', $dashboardTimezone);
$tomorrowStart = $todayStart->modify('+1 day');
$todayStartString = $todayStart->format('Y-m-d H:i:s');
$tomorrowStartString = $tomorrowStart->format('Y-m-d H:i:s');
$requestCountsStmt = $conn->prepare(
    "SELECT
        (SELECT COUNT(*)
         FROM requests
         WHERE request_date >= ? AND request_date < ?) AS total_count,
        (SELECT COUNT(*)
         FROM requests
         WHERE status = 'Pending'
           AND request_date >= ? AND request_date < ?) AS pending_count,
        (SELECT COUNT(DISTINCT request_id)
         FROM request_history
         WHERE action = 'Approved'
           AND action_date >= ? AND action_date < ?) AS accepted_count,
        (SELECT COUNT(DISTINCT request_id)
         FROM request_history
         WHERE action = 'Voided'
           AND action_date >= ? AND action_date < ?) AS voided_count"
);
$requestCountsStmt->bind_param(
    'ssssssss',
    $todayStartString,
    $tomorrowStartString,
    $todayStartString,
    $tomorrowStartString,
    $todayStartString,
    $tomorrowStartString,
    $todayStartString,
    $tomorrowStartString
);
$requestCountsStmt->execute();
$requestCounts = $requestCountsStmt->get_result()->fetch_assoc();
$requestCountsStmt->close();
$totalCount = (int) ($requestCounts['total_count'] ?? 0);
$acceptedCount = (int) ($requestCounts['accepted_count'] ?? 0);
$pendingCount = (int) ($requestCounts['pending_count'] ?? 0);
$voidedCount = (int) ($requestCounts['voided_count'] ?? 0);

$recentRequests = $conn->query(
    "SELECT id, firstname, lastname, document_type, status, request_date
     FROM requests
     ORDER BY request_date DESC, id DESC"
);
$pendingRequestsStmt = $conn->prepare(
    "SELECT id, firstname, lastname, document_type, request_date
     FROM requests
     WHERE status = 'Pending'
     ORDER BY request_date ASC, id ASC"
);
$pendingRequestsStmt->execute();
$pendingRequests = $pendingRequestsStmt->get_result();
$pendingRequestsStmt->close();

$activitiesStmt = $conn->prepare(
    "SELECT activity_type, request_id, document_type, activity_date, activity_reason
     FROM (
         SELECT 'Submitted' AS activity_type, requests.id AS request_id,
                requests.document_type, requests.request_date AS activity_date,
                NULL AS activity_reason
         FROM requests
         UNION ALL
         SELECT history.action AS activity_type, requests.id AS request_id,
                requests.document_type, history.action_date AS activity_date,
                history.reason AS activity_reason
         FROM request_history AS history
         INNER JOIN requests ON requests.id = history.request_id
     ) AS activities
     ORDER BY activity_date DESC, request_id DESC
     LIMIT 7"
);
$activitiesStmt->execute();
$recentActivities = $activitiesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$activitiesStmt->close();

$documentRequestsStmt = $conn->prepare(
    "SELECT COALESCE(NULLIF(TRIM(document_type), ''), 'Unspecified') AS document_type,
            COUNT(*) AS request_count
     FROM requests
     GROUP BY COALESCE(NULLIF(TRIM(document_type), ''), 'Unspecified')
     ORDER BY request_count DESC, document_type ASC
     LIMIT 7"
);
$documentRequestsStmt->execute();
$documentRequestsResult = $documentRequestsStmt->get_result();
$mostRequestedDocuments = [];
$mostRequestedCounts = [];
while ($documentRequest = $documentRequestsResult->fetch_assoc()) {
    $mostRequestedDocuments[] = (string) $documentRequest['document_type'];
    $mostRequestedCounts[] = (int) $documentRequest['request_count'];
}
$documentRequestsStmt->close();
$hasRequestedDocuments = count($mostRequestedDocuments) > 0;

$historyRequests = $conn->query(
    "SELECT requests.id AS request_id, requests.firstname, requests.lastname,
            requests.document_type, requests.quantity, requests.status AS action,
            requests.released_at, requests.request_date,
            COALESCE(history.action_date, requests.released_at, requests.request_date) AS action_date,
            COALESCE(history.reason, requests.void_reason, requests.decline_reason) AS reason
     FROM requests
     LEFT JOIN request_history AS history
       ON history.id = (
           SELECT MAX(matching_history.id)
           FROM request_history AS matching_history
           WHERE matching_history.request_id = requests.id
             AND matching_history.action = requests.status
       )
     WHERE requests.status IN ('Released', 'Declined', 'Voided')
     ORDER BY action_date DESC, requests.id DESC"
);
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Admin Dashboard</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

  <style>
:root {
    --red: #173b63;
    --red-dark: #102b49;
    --red-light: #eaf1f8;
    --background: #f2f3f5;
    --surface: #ffffff;
    --text: #000000;
    --muted: #737780;
    --border: #e2e4e8;
    --green: #218653;
    --amber: #d58b20;
}

* { box-sizing: border-box; }

body {
    display: flex;
    min-height: 100vh;
    margin: 0;
    font-family: 'Poppins', Arial, sans-serif;
    font-size: 14px;
    color: var(--text);
    background: var(--background);
}

.sidebar {
    width: 245px;
    min-height: 100vh;
    flex: 0 0 245px;
    position: sticky;
    top: 0;
    align-self: flex-start;
    height: 100vh;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 30px 16px;
    color: #193b61;
    background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
    border-right: 1px solid #e2eaf3;
    box-shadow: 4px 0 18px rgba(30, 64, 100, .07);
}

.sidebar img {
    width: 82px;
    height: 82px;
    object-fit: contain;
    margin-bottom: 20px;
}

.sidebar h2 {
    width: 100%;
    color: #173b63;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.6;
    text-align: center;
    overflow-wrap: anywhere;
    margin: 0 0 26px;
    padding: 0 6px;
}

.sidebar ul {
    width: 100%;
    flex: 1;
    display: flex;
    flex-direction: column;
    list-style: none;
    margin: 0;
    padding: 0;
}

.sidebar ul li.sidebar-bottom {
    margin-top: auto;
    padding-top: 16px;
    border-top: 1px solid #e2eaf3;
}

.sidebar ul li { 
  margin: 0 0 7px; 
  padding: 0; 
}

.sidebar ul li a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 15px;
    border: 1px solid transparent;
    border-radius: 10px;
    text-align: left;
    text-decoration: none;
    color: #526579;
    font-size: 13px;
    font-weight: 500;
    transition: background .2s ease, border-color .2s ease, color .2s ease, transform .2s ease;
}

.sidebar ul li a:hover,
.sidebar ul li a.active {
    border-color: #d7e7f8;
    background: #eaf3fc;
    color: #174f84;
}

.sidebar ul li a:hover {
    transform: translateX(2px);
}

.sidebar ul li a i {
    width: 18px;
    color: #7890a9;
    text-align: center;
    transition: color .2s ease;
}

.sidebar ul li a:hover i,
.sidebar ul li a.active i {
    color: #1769aa;
}

.sidebar ul li a.active {
    background: #e4f0fc;
    border-color: #c9def3;
    color: #124a7d;
    font-weight: 600;
    box-shadow: inset 3px 0 0 #3984c5, 0 3px 10px rgba(29, 91, 147, .06);
}

.main-content {
    flex: 1;
    min-width: 0;
    padding: 30px;
}

.container-fluid { 
  max-width: 1600px; 
}

.card {
    padding: 0;
    margin-bottom: 22px;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface);
    box-shadow: 0 2px 9px rgba(25,30,40,.035);
}

.card .card-body { 
  padding: 22px;
}
.card h5, .card .card-title { 
  margin-bottom: 10px; 
  font-weight: 600; 
}
.card .stat { 
  font-size: 2em; 
  font-weight: 700; 
}

#registrar .row.mb-4 .card {
    min-height: 120px;
    border: 1px solid var(--border) !important;
    border-left: 4px solid transparent !important;
}

#registrar .row.mb-4 .bg-success {
    background: #fff !important;
    color: var(--text) !important;
    border-left-color: var(--green) !important;
}

#registrar .row.mb-4 .bg-info {
    background: #fff !important;
    color: var(--text) !important;
    border-left-color: #0dcaf0 !important;
}

#registrar .row.mb-4 .bg-warning {
    background: #fff !important;
    color: var(--text) !important;
    border-left-color: var(--amber) !important;
}

#registrar .row.mb-4 .bg-secondary {
    background: #fff !important;
    color: var(--text) !important;
    border-left-color: #7d8490 !important;
}

#registrar .row.mb-4 .bg-primary {
    background: #fff !important;
    color: var(--text) !important;
    border-left-color: #3478c8 !important;
}

#registrar .row.mb-4 .bg-dark {
    background: #fff !important;
    color: var(--text) !important;
    border-left-color: #343a40 !important;
}

#registrar .row.mb-4 .card-title { 
  color: var(--muted); 
  font-size: 13px; 
}
#registrar .row.mb-4 .fs-3 { 
  margin: 0; font-size: 30px !important; 
  font-weight: 700; 
}
.card-header {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    padding: 18px 22px;
    background: #fff;
    border-bottom: 1px solid var(--border);
}

.card-header h5 { 
  color: var(--text); 
  font-size: 16px; 
}
.card-header .d-flex { 
  flex-wrap: wrap; 
}

.request-card-header {
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 20px 22px;
}
.request-toolbar-heading {
    min-width: 180px;
}
.request-toolbar-heading h5 {
    margin: 0 0 4px;
    color: var(--text);
    font-size: 16px;
    font-weight: 600;
}
.request-toolbar-heading p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
}
.table-search-toolbar {
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 20px 22px;
}
.table-search-filters {
    width: min(100%, 440px);
    grid-template-columns: minmax(0, 1fr);
}
.request-filters {
    display: grid;
    width: min(100%, 820px);
    min-width: 0;
    grid-template-columns: minmax(240px, 1fr) repeat(2, minmax(170px, 205px));
    gap: 10px;
}
.request-search-field,
.request-select-field {
    position: relative;
    display: flex;
    min-width: 0;
    align-items: center;
}
.request-search-field > .fa-magnifying-glass,
.request-select-field > .fa-solid {
    position: absolute;
    z-index: 1;
    left: 13px;
    color: #788493;
    font-size: 13px;
    pointer-events: none;
}
.request-search-field .form-control,
.request-select-field .form-select {
    width: 100%;
    min-width: 0;
    height: 42px;
    border: 1px solid #dce2e9;
    border-radius: 9px;
    background-color: #fff;
    color: #273444;
    font-size: 12px;
    transition: border-color .18s ease, box-shadow .18s ease;
}
.request-search-field .form-control {
    padding: 0 40px 0 38px;
}
.request-select-field .form-select {
    padding: 0 30px 0 37px;
    cursor: pointer;
}
.request-search-field .form-control:focus,
.request-select-field .form-select:focus {
    border-color: #5682ad;
    box-shadow: 0 0 0 3px rgba(23, 59, 99, .1);
}
.request-search-clear {
    position: absolute;
    right: 7px;
    display: grid;
    width: 28px;
    height: 28px;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #788493;
    cursor: pointer;
}
.request-search-clear:hover {
    background: #edf2f7;
    color: #173b63;
}
.request-search-clear[hidden] {
    display: none;
}

.form-control, .form-select {
    border-color: #dfe1e5;
    border-radius: 7px;
    font-size: 12px;
    box-shadow: none;
}
.form-control:focus, .form-select:focus {
    border-color: var(--red);
    box-shadow: 0 0 0 3px rgba(165,29,50,.08);
}
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
    background: #fff;
}

table th, table td {
    padding: 12px 10px;
    text-align: center;
    vertical-align: middle;
    border: 1px solid var(--border);
    font-size: 15px;
}

table th,
.table thead.table-dark th {
    color: #063781 !important;
    background: #f6f6f7 !important;
    border-color: var(--border) !important;
    font-size: 15px;
    font-weight: 600;
    letter-spacing: .4px;
    text-transform: uppercase;
    white-space: nowrap;
}

table td { 
  color: #555b64; 
}
.table-hover tbody tr:hover td { 
  background: #fdf8f9; 
}
.table { 
  margin-bottom: 0; 
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
}
.badge-warning { 
  background: #fff0cf; 
  color: #865700; 
}
.badge-success { 
  background: #dff4e7; 
  color: #176b40; 
}
.badge-secondary { 
  background: #e8e9ec; 
  color: #555b64; 
}

button { 
  padding: 6px 10px; 
  border: none; 
  border-radius: 6px; 
  cursor: pointer; 
}
button.btn-success, .btn-success { 
  background: var(--green); 
  border-color: var(--green); 
  color: #fff; 
}
button.btn-success:hover, .btn-success:hover { 
  background: #176d42; 
  border-color: #176d42; 
}
button.btn-danger, .btn-danger { 
  background: var(--red); 
  border-color: var(--red); 
  color: #fff; 
}
button.btn-danger:hover, .btn-danger:hover { 
  background: var(--red-dark); 
  border-color: var(--red-dark); 
}
.btn-decline { 
  background: #dc3545 !important; 
  border-color: #dc3545 !important; 
  color: #fff !important; 
}
.btn-decline:hover { 
  background: #bb2d3b !important; 
  border-color: #b02a37 !important; 
}
button.btn-secondary, .btn-secondary { 
  background: #737780; 
  border-color: #737780; 
  color: #fff; 
}
button.btn-secondary:hover, .btn-secondary:hover { 
  background: #5c6068; 
  border-color: #5c6068; 
}
.btn-sm { 
  padding: 6px 9px; 
  border-radius: 6px; 
  font-size: 11px; 
}

.section-title {
    margin: 4px 0 18px;
    padding-bottom: 12px;
    border-bottom: 1px solid #d9dbe0;
    color: var(--text) !important;
    font-size: 20px;
    font-weight: 600;
}

.dashboard-today-title {
    display: inline-flex;
    align-items: center;
    gap: 9px;
}

.dashboard-today-indicator {
    width: 8px;
    height: 8px;
    flex: 0 0 8px;
    border-radius: 50%;
    background: #28a66a;
    box-shadow: 0 0 0 3px rgba(40, 166, 106, .12), 0 0 8px rgba(40, 166, 106, .38);
    animation: today-indicator-pulse 2.2s ease-in-out infinite;
}

@keyframes today-indicator-pulse {
    50% {
        box-shadow: 0 0 0 4px rgba(40, 166, 106, .08), 0 0 10px rgba(40, 166, 106, .48);
    }
}

@media (prefers-reduced-motion: reduce) {
    .dashboard-today-indicator {
        animation: none;
    }
}

.view-all-requests {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 11px 18px;
    border: 1px solid #174f84;
    border-radius: 10px;
    background: linear-gradient(135deg, #1d639e, #174f84);
    box-shadow: 0 4px 12px rgba(23, 79, 132, .18);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background .2s ease, box-shadow .2s ease, transform .2s ease;
}
.view-all-requests:hover {
    transform: translateY(-2px);
    background: linear-gradient(135deg, #174f84, #123f6b);
    box-shadow: 0 7px 16px rgba(23, 79, 132, .24);
    color: #fff;
}
.view-all-requests:focus-visible {
    outline: 3px solid rgba(29, 99, 158, .3);
    outline-offset: 3px;
}

.request-feedback {
    border-left-width: 4px;
}

.section { 
  display: none; 
}
.section.active { 
  display: block; 
}

.pagination { 
  gap: 5px; 
  margin-top: 20px; 
}
.table-pagination-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-top: 18px;
    flex-wrap: wrap;
}
.table-pagination-meta {
    display: flex;
    align-items: center;
    gap: 16px;
    color: var(--muted);
    font-size: 12px;
}
.table-pagination-meta label {
    display: flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
}
.table-pagination-meta select {
    width: auto;
    min-width: 72px;
    padding: 6px 26px 6px 9px;
}
.table-pagination-footer .pagination {
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 4px;
    margin: 0;
}
.pagination .page-link {
    border: 1px solid var(--border);
    border-radius: 6px !important;
    color: var(--red);
    font-size: 12px;
    cursor: pointer;
}
.pagination .page-item.disabled .page-link {
    color: #a3a9b1;
    background: #f5f6f8;
    cursor: not-allowed;
}
.pagination .page-ellipsis {
    display: flex;
    align-items: center;
    padding: 0 4px;
    color: var(--muted);
}
.pagination .page-item.active .page-link {
    color: #fff;
    background: var(--red);
    border-color: var(--red);
}
.request-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 5px;
    min-width: 190px;
}
.status-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    background: #e8e9ec;
    color: #555b64;
    font-size: 11px;
    white-space: nowrap;
}
.status-badge.pending { 
  background: #fff0cf; 
  color: #865700; 
}
.status-badge.approved { 
  background: #dff4e7; 
  color: #176b40; 
}
.status-badge.ready { 
  background: #e5efff; 
  color: #285b9a; 
}
.status-badge.released { 
  background: #dff4e7; 
  color: #176b40; 
}
.status-badge.declined { 
  background: #fde8e8; 
  color: #b02a37; 
}
.status-badge.voided { 
  background: #e8e9ec; 
  color: #555b64; 
}
.request-table td { 
  min-width: 100px; 
}
.request-table td:nth-child(6) { 
  min-width: 180px; 
  max-width: 240px; 
}
.request-table td:last-child { 
  min-width: 200px; 
}
.dashboard-insights-row { 
  align-items: stretch; 
}
.dashboard-insights-row > [class*="col-"] { 
  display: flex; 
}
.dashboard-insight-card {
    display: flex;
    width: 100%;
    height: 100%;
    margin-bottom: 0;
}
.dashboard-insight-card .card-body {
    display: flex;
    min-width: 0;
    flex: 1;
    flex-direction: column;
}
.dashboard-insight-card h5 { margin-bottom: 16px; }
.activity-list {
    max-height: 300px;
    margin: 0;
    padding: 0;
    overflow-y: auto;
    list-style: none;
}
.activity-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
}
.activity-item:first-child { 
  padding-top: 2px; 
}
.activity-item:last-child { 
  padding-bottom: 2px; 
  border-bottom: 0; 
}
.activity-icon {
    display: flex;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    font-size: 14px;
}
.activity-icon.submitted { 
  background: #e5efff; 
  color: #285b9a; 
}
.activity-icon.approved, .activity-icon.released { 
  background: #dff4e7; 
  color: #176b40; 
}
.activity-icon.declined, .activity-icon.voided { 
  background: #fde8e8; 
  color: #b02a37; 
}
.activity-icon.ready { 
  background: #fff0cf; 
  color: #865700; 
}
.activity-icon.rescheduled { 
  background: #eee8ff; 
  color: #6546a5; 
}
.activity-copy { 
  min-width: 0; flex: 1; 
}
.activity-description {
    margin: 0 0 3px;
    color: var(--text);
    font-size: 15px;
    font-weight: 600;
    overflow-wrap: anywhere;
}
.activity-request, .activity-time { 
  color: var(--muted); font-size: 13px; 
}
.activity-empty { 
  margin: auto 0; color: var(--muted); 
  font-size: 15px; text-align: center; 
}
.requests-chart-container { 
  position: relative; 
  min-height: 260px; flex: 1; 
}
.requests-chart-empty { 
  margin: 8px 0 0; 
  color: var(--muted); 
  font-size: 11px; 
}

@media (max-width: 1100px) {
    .sidebar { width: 215px; flex-basis: 215px; }
    .main-content { padding: 22px 18px; }
    .card-header { align-items: flex-start !important; }
    .request-card-header { align-items: stretch !important; }
    .table-search-toolbar {
        align-items: stretch !important;
        padding: 12px 14px;
    }
    .table-search-filters { width: 100%; }
    .request-filters {
        width: 100%;
        grid-template-columns: minmax(200px, 1fr) repeat(2, minmax(155px, 190px));
    }
}

@media (max-width: 850px) {
    .request-filters {
        grid-template-columns: minmax(0, 1fr) repeat(2, minmax(130px, 1fr));
    }
}

@media (max-width: 700px) {
    body { display: block; }
    .sidebar {
        width: 100%;
        height: auto;
        min-height: 0;
        position: relative;
        padding: 12px;
        flex-direction: row;
        justify-content: space-between;
        align-items: center;
        border-right: 0;
        border-bottom: 1px solid #e2eaf3;
        box-shadow: 0 4px 14px rgba(30, 64, 100, .07);
    }
    .sidebar img { 
      width: 42px; 
      height: 42px; 
      margin: 0 10px 0 0; 
      padding: 0; 
      border: 0; 
    }
    .sidebar h2 { 
      flex: 1; 
      text-align: left; 
      font-size: 12px; 
      margin: 0; 
      padding: 0; 
      border: 0; 
    }
    .sidebar ul { 
      flex: 0 1 auto;
      width: auto; 
      display: flex; 
      flex-direction: row;
      flex-wrap: wrap; 
      justify-content: flex-end; 
      gap: 4px; 
    }
    .sidebar ul li.sidebar-bottom {
      margin-top: 0;
      padding-top: 0;
      border-top: 0;
    }
    .sidebar ul li { 
      margin: 0; 
    }
    .sidebar ul li a { 
      padding: 9px 10px; 
      font-size: 11px; 
      gap: 0; 
    }
    .main-content { 
      padding: 16px 10px; 
    }
    .card .card-body { 
      padding: 14px;
    }
    .card-header { 
      padding: 14px; 
    }
    .card-header .d-flex { 
      width: 100%; 
    }
    .request-card-header { gap: 14px; }
    .request-toolbar-heading { min-width: 0; }
    .request-filters {
        grid-template-columns: minmax(0, 1fr);
        gap: 8px;
    }
    .card-header input, .card-header select { 
      min-width: 0; 
      flex: 1; 
    }
    .table-responsive { 
      overflow-x: auto;
     }
    table th, table td { 
      padding: 9px 7px; 
      font-size: 10px;
     }
    .request-actions { 
      justify-content: flex-start; 
      min-width: 185px; 
    }
    .table-pagination-footer { 
      align-items: flex-start; 
    }
    .table-pagination-meta { 
      width: 100%; 
      justify-content: space-between; 
    }
    .table-pagination-footer .pagination { 
      justify-content: flex-start; 
    }
    .section-title { 
      font-size: 17px; 
    }
}

</style>
</head>
<body>



<div class="sidebar">

  <img src="<?php echo $settings['logo']; ?>" alt="School Logo">

  <h2><?php echo $settings['school_name']; ?></h2>

  <ul>

    <li><a href="#" data-section="registrar" class="active"><i class="fa-solid fa-house"></i> Dashboard</a></li>

    <li><a href="#" data-section="manageRequests"><i class="fa-solid fa-clipboard-list"></i> Manage Requests</a></li>

    <li><a href="#" data-section="history"><i class="fa-solid fa-clock-rotate-left"></i> History</a></li>

    <li class="sidebar-bottom"><a href="updatetxtlogo.php"><i class="fa-solid fa-gear"></i> Settings</a></li>

     <li><a href="#logoutConfirmationModal" data-bs-toggle="modal" aria-controls="logoutConfirmationModal"><i class="fa-solid fa-right-from-bracket"></i> Logout</a></li>

  </ul>

</div>


<div class="main-content">
  <div class="container-fluid">

      <?php
      $requestMessage = isset($_GET['msg']) && is_string($_GET['msg']) ? $_GET['msg'] : '';
      $requestMessages = [
          'request_updated' => 'Request updated successfully.',
          'request_unavailable' => 'This request is no longer in the expected status.',
          'request_not_found' => 'The requested record could not be found.',
          'decline_reason_required' => 'Enter a reason before declining the request.',
          'invalid_schedule' => 'Choose a valid future pickup date and available time.',
          'schedule_unchanged' => 'The selected pickup schedule is unchanged.',
          'invalid_reason' => 'The reason must not exceed 2,000 characters.',
          'update_failed' => 'The request could not be updated. Please try again.',
          'invalid_request' => 'The request action could not be verified.'
      ];
      $requestMessageTypes = [
          'request_updated' => 'success',
          'request_unavailable' => 'warning',
          'schedule_unchanged' => 'warning'
      ];
      ?>
      <?php if (isset($requestMessages[$requestMessage])): ?>
      <?php $requestMessageType = $requestMessageTypes[$requestMessage] ?? 'danger'; ?>
      <div id="requestActionFeedback" class="alert alert-<?php echo htmlspecialchars($requestMessageType, ENT_QUOTES, 'UTF-8'); ?> alert-dismissible fade show request-feedback" role="<?php echo $requestMessageType === 'danger' ? 'alert' : 'status'; ?>" tabindex="-1">
        <?php echo htmlspecialchars($requestMessages[$requestMessage], ENT_QUOTES, 'UTF-8'); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss notification"></button>
      </div>
      <script>
        const dashboardUrl = new URL(window.location.href);
        dashboardUrl.searchParams.delete('msg');
        window.history.replaceState({}, document.title, `${dashboardUrl.pathname}${dashboardUrl.search}${dashboardUrl.hash}`);
      </script>
      <?php else: ?>
      <div id="requestActionFeedback" class="alert d-none request-feedback" role="status" tabindex="-1" aria-live="polite"></div>
      <?php endif; ?>

    <div id="registrar" class="section active">
      <div class="section-title"><span class="dashboard-today-title">As of Today <span class="dashboard-today-indicator" aria-hidden="true"></span></span></div>
      <div class="row mb-4">
        <div class="col-xl-3 col-md-4 col-6 mb-3"><div class="card bg-info h-100"><div class="card-body"><h5 class="card-title">Total Requests </h5><p class="card-text fs-3"><?php echo $totalCount; ?></p></div></div></div>
        <div class="col-xl-3 col-md-4 col-6 mb-3"><div class="card bg-warning h-100"><div class="card-body"><h5 class="card-title">Pending Requests </h5><p class="card-text fs-3"><?php echo $pendingCount; ?></p></div></div></div>
        <div class="col-xl-3 col-md-4 col-6 mb-3"><div class="card bg-success h-100"><div class="card-body"><h5 class="card-title">Approved Requests </h5><p class="card-text fs-3"><?php echo $acceptedCount; ?></p></div></div></div>
        <div class="col-xl-3 col-md-4 col-6 mb-3"><div class="card bg-dark h-100"><div class="card-body"><h5 class="card-title">Voided Requests </h5><p class="card-text fs-3"><?php echo $voidedCount; ?></p></div></div></div>
      </div>
      <div class="d-flex justify-content-end mb-3">
        <a href="#" data-section="manageRequests" class="view-all-requests">View All Requests <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
      </div>
      <div class="row g-4">
        <div class="col-xl-6">
          <div class="card shadow"><div class="card-body">
            <h5>Recent Document Requests</h5>
            <div class="table-responsive"><table id="recentRequestsTable" class="table table-bordered table-hover">
              <thead><tr><th>Requester</th><th>Document</th><th>Date</th><th>Status</th></tr></thead>
              <tbody>
<?php if ($recentRequests && $recentRequests->num_rows > 0): ?>
<?php
$recentRequestStatusClasses = [
    'Pending' => 'pending',
    'Approved' => 'approved',
    'Ready for Pickup' => 'ready',
    'Released' => 'released',
    'Declined' => 'declined',
    'Voided' => 'voided',
];
while ($request = $recentRequests->fetch_assoc()):
    $requestStatus = (string) $request['status'];
    $requestStatusClass = $recentRequestStatusClasses[$requestStatus] ?? '';
?>
                <tr>
                  <td><?php echo htmlspecialchars(trim($request['firstname'] . ' ' . $request['lastname']), ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><?php echo htmlspecialchars((string) $request['document_type'], ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><?php echo htmlspecialchars((string) $request['request_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><span class="status-badge<?php echo $requestStatusClass !== '' ? ' ' . $requestStatusClass : ''; ?>"><?php echo htmlspecialchars($requestStatus, ENT_QUOTES, 'UTF-8'); ?></span></td>
                </tr>
<?php endwhile; ?>
<?php else: ?>
                <tr data-empty-state="true"><td colspan="4">No document requests found.</td></tr>
<?php endif; ?>
              </tbody>
            </table></div>
            <div class="table-pagination-footer">
              <div class="table-pagination-meta">
                <span id="recentRequestsInfo" aria-live="polite"></span>
                <label>Rows per page
                  <select id="recentRequestsPageSize" class="form-select form-select-sm" aria-label="Recent document requests rows per page">
                    <option value="10" selected>10</option>
                    <option value="15">15</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                  </select>
                </label>
              </div>
              <nav aria-label="Recent document requests pagination"><ul id="recentRequestsPagination" class="pagination"></ul></nav>
            </div>
          </div></div>
        </div>
        <div class="col-xl-6">
          <div class="card shadow"><div class="card-body">
            <h5>Pending Requests for Approval</h5>
            <div class="table-responsive"><table id="pendingRequestsApprovalTable" class="table table-bordered table-hover">
              <thead><tr><th>Requester</th><th>Document</th><th>Date Submitted</th><th>Action</th></tr></thead>
              <tbody>
<?php if ($pendingRequests && $pendingRequests->num_rows > 0): ?>
<?php while ($pendingRequest = $pendingRequests->fetch_assoc()): ?>
                <tr>
                  <td><?php echo htmlspecialchars(trim($pendingRequest['firstname'] . ' ' . $pendingRequest['lastname']), ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><?php echo htmlspecialchars((string) $pendingRequest['document_type'], ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><?php echo htmlspecialchars((string) $pendingRequest['request_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><a class="btn btn-primary btn-sm" href="view_request.php?id=<?php echo (int) $pendingRequest['id']; ?>">Review</a></td>
                </tr>
<?php endwhile; ?>
<?php else: ?>
                <tr data-empty-state="true"><td colspan="4">No pending requests for approval.</td></tr>
<?php endif; ?>
              </tbody>
            </table></div>
            <div class="table-pagination-footer">
              <div class="table-pagination-meta">
                <span id="pendingRequestsApprovalInfo" aria-live="polite"></span>
                <label>Rows per page
                  <select id="pendingRequestsApprovalPageSize" class="form-select form-select-sm" aria-label="Pending requests rows per page">
                    <option value="10" selected>10</option>
                    <option value="15">15</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                  </select>
                </label>
              </div>
              <nav aria-label="Pending requests pagination"><ul id="pendingRequestsApprovalPagination" class="pagination"></ul></nav>
            </div>
          </div></div>
        </div>
      </div>

    <div class="row g-4 dashboard-insights-row mt-0">
      <div class="col-xl-5">
        <section class="card shadow dashboard-insight-card" aria-labelledby="requestsOverviewHeading">
          <div class="card-body">
            <h5 id="requestsOverviewHeading">Most Requested Documents</h5>
            <div class="requests-chart-container">
              <canvas id="requestsOverviewChart" role="img" aria-label="Horizontal bar chart showing the seven most requested document types"></canvas>
            </div>
            <?php if (!$hasRequestedDocuments): ?>
              <p class="requests-chart-empty" role="status">No document requests found.</p>
            <?php endif; ?>
          </div>
        </section>
      </div>
      <div class="col-xl-7">
        <section class="card shadow dashboard-insight-card" aria-labelledby="recentActivityHeading">
          <div class="card-body">
            <h5 id="recentActivityHeading">Recent Activity</h5>
            <?php if ($recentActivities): ?>
            <ul class="activity-list" aria-label="Latest request activity">
              <?php
              $activityNow = new DateTimeImmutable('now', $dashboardTimezone);
              $activityLabels = [
                  'Submitted' => ['New document request submitted', 'fa-file-circle-plus', 'submitted'],
                  'Approved' => ['Request approved by the registrar', 'fa-circle-check', 'approved'],
                  'Declined' => ['Request declined', 'fa-circle-xmark', 'declined'],
                  'Ready for Pickup' => ['Request marked ready for pickup', 'fa-box-open', 'ready'],
                  'Released' => ['Document released to the requester', 'fa-handshake', 'released'],
                  'Rescheduled' => ['Request pickup rescheduled', 'fa-calendar-days', 'rescheduled'],
                  'Voided' => ['Request voided', 'fa-ban', 'voided'],
              ];
              foreach ($recentActivities as $activity):
                  $activityType = (string) $activity['activity_type'];
                  $activityDetails = $activityLabels[$activityType] ?? ['Request status updated', 'fa-circle-info', 'submitted'];
                  if (
                      $activityType === 'Voided' &&
                      str_starts_with((string) ($activity['activity_reason'] ?? ''), 'Automatically voided')
                  ) {
                      $activityDetails[0] = 'Request automatically voided';
                  }
                  $activityDate = new DateTimeImmutable((string) $activity['activity_date'], $dashboardTimezone);
                  $elapsedSeconds = max(0, $activityNow->getTimestamp() - $activityDate->getTimestamp());
                  if ($elapsedSeconds < 60) {
                      $relativeTime = 'Just now';
                  } elseif ($elapsedSeconds < 3600) {
                      $minutesAgo = (int) floor($elapsedSeconds / 60);
                      $relativeTime = $minutesAgo . ' minute' . ($minutesAgo === 1 ? '' : 's') . ' ago';
                  } elseif ($elapsedSeconds < 86400) {
                      $hoursAgo = (int) floor($elapsedSeconds / 3600);
                      $relativeTime = $hoursAgo . ' hour' . ($hoursAgo === 1 ? '' : 's') . ' ago';
                  } elseif ($activityDate->format('Y-m-d') === $activityNow->modify('-1 day')->format('Y-m-d')) {
                      $relativeTime = 'Yesterday';
                  } else {
                      $daysAgo = (int) floor($elapsedSeconds / 86400);
                      $relativeTime = $daysAgo . ' day' . ($daysAgo === 1 ? '' : 's') . ' ago';
                  }
              ?>
              <li class="activity-item">
                <span class="activity-icon <?php echo htmlspecialchars($activityDetails[2], ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true">
                  <i class="fa-solid <?php echo htmlspecialchars($activityDetails[1], ENT_QUOTES, 'UTF-8'); ?>"></i>
                </span>
                <div class="activity-copy">
                  <p class="activity-description"><?php echo htmlspecialchars($activityDetails[0], ENT_QUOTES, 'UTF-8'); ?></p>
                  <span class="activity-request">
                    Request #<?php echo (int) $activity['request_id']; ?> · <?php echo htmlspecialchars((string) $activity['document_type'], ENT_QUOTES, 'UTF-8'); ?>
                  </span>
                  <div><time class="activity-time" datetime="<?php echo htmlspecialchars($activityDate->format(DATE_ATOM), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($relativeTime, ENT_QUOTES, 'UTF-8'); ?></time></div>
                </div>
              </li>
              <?php endforeach; ?>
            </ul>
            <?php else: ?>
              <p class="activity-empty">No recent activity yet.</p>
            <?php endif; ?>
          </div>
        </section>
      </div>
    </div>
    </div>

    <div id="manageRequests" class="section">
      <div class="section-title">Manage Requests</div>
      <div class="card shadow">
        <div class="card-header request-card-header">
          <div class="request-toolbar-heading">
            <h5>Active Requests</h5>
            <p>Search, filter, and sort document requests</p>
          </div>
          <div class="request-filters">
            <div class="request-search-field">
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
              <input type="search" id="requestSearch" class="form-control" placeholder="Search name, request ID, student ID..." aria-label="Search by requester name, request ID, student ID, or document">
              <button type="button" id="requestSearchClear" class="request-search-clear" aria-label="Clear search" title="Clear search" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="request-select-field">
              <i class="fa-solid fa-filter" aria-hidden="true"></i>
              <select id="requestStatusFilter" class="form-select" aria-label="Filter request status">
              <option value="">All active statuses</option>
              <option value="Pending">Pending</option>
              <option value="Approved">Approved</option>
              <option value="Ready for Pickup">Ready for Pickup</option>
              </select>
            </div>
            <div class="request-select-field">
              <i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i>
              <select id="requestSort" class="form-select" aria-label="Sort requests">
              <option value="request_date:DESC">Newest submitted</option>
              <option value="request_date:ASC">Oldest submitted</option>
              <option value="schedule_date:ASC">Soonest pickup</option>
              <option value="schedule_date:DESC">Latest pickup</option>
              <option value="schedule_time:ASC">Pickup time</option>
              </select>
            </div>
          </div>
        </div>
        <div class="card-body">
          <div id="requestListError" class="alert alert-danger d-none" role="alert">Active requests could not be loaded. Please try again.</div>
          <div class="table-responsive">
            <table id="manageRequestsTable" class="table table-bordered table-hover text-center align-middle request-table">
              <thead><tr>
                <th>Request ID</th><th>Requester</th><th>Student ID</th><th>Type</th>
                <th>Document</th><th>Submitted</th><th>Pickup</th><th>Status</th><th>Actions</th>
              </tr></thead>
              <tbody id="manageRequestsBody"><tr><td colspan="9">Loading requests...</td></tr></tbody>
            </table>
          </div>
          <div class="table-pagination-footer">
            <div class="table-pagination-meta">
              <span id="manageRequestsInfo" aria-live="polite"></span>
              <label>Rows per page
                <select id="manageRequestsPageSize" class="form-select form-select-sm" aria-label="Active requests rows per page">
                  <option value="10" selected>10</option><option value="15">15</option><option value="25">25</option><option value="50">50</option>
                </select>
              </label>
            </div>
            <nav aria-label="Manage requests pagination"><ul id="manageRequestsPagination" class="pagination"></ul></nav>
          </div>
        </div>
      </div>
    </div>

    <div id="history" class="section">
      <div class="section-title">Request History</div>
      <div class="card shadow">
        <div class="card-header request-card-header">
          <div class="request-toolbar-heading">
            <h5>Request History</h5>
            <p>Search, filter, and sort released, declined, and voided requests</p>
          </div>
          <div class="request-filters">
            <div class="request-search-field">
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
              <input type="search" id="historySearch" class="form-control" placeholder="Search name, document, action..." aria-label="Search request history by name, document, action, date, or reason">
              <button type="button" id="historySearchClear" class="request-search-clear" aria-label="Clear history search" title="Clear search" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="request-select-field">
              <i class="fa-solid fa-filter" aria-hidden="true"></i>
              <select id="historyStatusFilter" class="form-select" aria-label="Filter history by action">
                <option value="">All actions</option>
                <option value="Released">Released</option>
                <option value="Declined">Declined</option>
                <option value="Voided">Voided</option>
              </select>
            </div>
            <div class="request-select-field">
              <i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i>
              <select id="historySort" class="form-select" aria-label="Sort request history">
                <option value="4:DESC">Newest action</option>
                <option value="4:ASC">Oldest action</option>
              </select>
            </div>
          </div>
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table id="historyTable" class="table table-bordered table-hover text-center align-middle">
              <thead class="table-dark">
                <tr>
                  <th>Student Name</th>
                  <th>Document Type</th>
                  <th>Quantity</th>
                  <th>Action</th>
                  <th>Action Date</th>
                  <th>Reason</th>
                </tr>
              </thead>
              <tbody>
<?php
if ($historyRequests->num_rows > 0) {
    while ($row = $historyRequests->fetch_assoc()) {
        $studentName = trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
        $documentType = $row['document_type'] ?? '';
        $quantity = $row['quantity'] ?? '';
        $action = $row['action'];
        $date = $row['action_date'];
        $reason = $row['reason'] ?? '';

        echo '<tr>
                <td>' . htmlspecialchars($studentName !== '' ? $studentName : 'Student record unavailable', ENT_QUOTES, 'UTF-8') . '</td>
                <td>' . htmlspecialchars((string) $documentType, ENT_QUOTES, 'UTF-8') . '</td>
                <td>' . htmlspecialchars((string) $quantity, ENT_QUOTES, 'UTF-8') . '</td>
                <td>' . htmlspecialchars((string) $action, ENT_QUOTES, 'UTF-8') . '</td>
                <td>' . htmlspecialchars((string) $date, ENT_QUOTES, 'UTF-8') . '</td>
                <td>' . htmlspecialchars((string) $reason, ENT_QUOTES, 'UTF-8') . '</td>
              </tr>';
    }
} else {
    echo "<tr data-empty-state='true'><td colspan='6'>No request history found.</td></tr>";
}
?>
              </tbody>
            </table>
          </div>
          <div class="table-pagination-footer">
            <div class="table-pagination-meta">
              <span id="historyInfo" aria-live="polite"></span>
              <label>Rows per page
                <select id="historyPageSize" class="form-select form-select-sm" aria-label="History rows per page">
                  <option value="10" selected>10</option>
                  <option value="15">15</option>
                  <option value="25">25</option>
                  <option value="50">50</option>
                </select>
              </label>
            </div>
            <nav aria-label="Request history pagination"><ul id="historyPagination" class="pagination"></ul></nav>
          </div>
        </div>
      </div>
    </div>


  </div>
</div>


<div class="modal fade" id="rescheduleModal" tabindex="-1" aria-labelledby="rescheduleModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form action="update_request.php" method="POST" id="rescheduleForm">
        <div class="modal-header">
          <h5 class="modal-title" id="rescheduleModalTitle">Reschedule Pickup</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
          <input type="hidden" name="id" id="rescheduleRequestId">
          <input type="hidden" name="action" value="reschedule">
          <input type="hidden" name="return_section" value="manageRequests">
          <div class="mb-3">
            <label for="rescheduleDate" class="form-label">Pickup date</label>
            <input type="date" name="schedule_date" id="rescheduleDate" class="form-control" required>
          </div>
          <div>
            <label for="rescheduleTime" class="form-label">Pickup time</label>
            <select name="schedule_time" id="rescheduleTime" class="form-select" required>
              <option value="">Select a time</option>
              <option value="09:00">09:00 AM</option>
              <option value="10:00">10:00 AM</option>
              <option value="11:00">11:00 AM</option>
              <option value="13:00">01:00 PM</option>
              <option value="14:00">02:00 PM</option>
              <option value="15:00">03:00 PM</option>
              <option value="16:00">04:00 PM</option>
            </select>
          </div>
          <p class="form-text mt-2 mb-0">Rescheduling keeps the current request status.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save new schedule</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="logoutConfirmationModal" tabindex="-1" aria-labelledby="logoutConfirmationTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title" id="logoutConfirmationTitle">Confirm Logout</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">Are you sure you want to log out?</div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <a href="logout.php" class="btn btn-danger">Yes, Logout</a>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="actionConfirmModal" tabindex="-1" aria-labelledby="actionConfirmTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title" id="actionConfirmTitle">Please Confirm</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p id="actionConfirmMessage" class="mb-0"></p>
        <div id="actionConfirmReasonGroup" class="mt-3" hidden>
          <label for="actionConfirmReason" id="actionConfirmReasonLabel" class="form-label"></label>
          <textarea id="actionConfirmReason" class="form-control" rows="3"></textarea>
          <div class="invalid-feedback">A reason is required to decline this request.</div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="actionConfirmButton">Confirm</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>


  const links = document.querySelectorAll('[data-section]');

  const sections = document.querySelectorAll('.section');
  let requestsOverviewChart = null;



  links.forEach(link => {

    link.addEventListener('click', (e) => {

      e.preventDefault();

      links.forEach(l => l.classList.remove('active'));

      link.classList.add('active');

      sections.forEach(sec => sec.classList.remove('active'));

      const target = document.getElementById(link.dataset.section);

      if (target) target.classList.add('active');
      if (link.dataset.section === 'registrar' && requestsOverviewChart) {
        requestsOverviewChart.resize();
      }
      if (link.dataset.section === 'manageRequests') loadManageRequests();

    });

  });

  const requestStatusFilter = document.getElementById('requestStatusFilter');
  const requestSearch = document.getElementById('requestSearch');
  const requestSearchClear = document.getElementById('requestSearchClear');
  const requestSort = document.getElementById('requestSort');
  const requestPageSize = document.getElementById('manageRequestsPageSize');
  const requestBody = document.getElementById('manageRequestsBody');
  const requestPagination = document.getElementById('manageRequestsPagination');
  const requestInfo = document.getElementById('manageRequestsInfo');
  const requestListError = document.getElementById('requestListError');
  const requestActionFeedback = document.getElementById('requestActionFeedback');
  const adminCsrfToken = <?php echo json_encode($_SESSION['csrf_token'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  const rescheduleModal = new bootstrap.Modal(document.getElementById('rescheduleModal'));
  const actionConfirmElement = document.getElementById('actionConfirmModal');
  const actionConfirmModal = new bootstrap.Modal(actionConfirmElement);
  const actionConfirmMessage = document.getElementById('actionConfirmMessage');
  const actionConfirmButton = document.getElementById('actionConfirmButton');
  const actionConfirmReasonGroup = document.getElementById('actionConfirmReasonGroup');
  const actionConfirmReasonLabel = document.getElementById('actionConfirmReasonLabel');
  const actionConfirmReason = document.getElementById('actionConfirmReason');
  let pendingActionForm = null;
  let pendingActionNeedsReason = false;

  function openActionConfirm(form, message, buttonLabel, buttonClass, reasonLabel) {
    pendingActionForm = form;
    pendingActionNeedsReason = Boolean(reasonLabel);
    actionConfirmMessage.textContent = message;
    actionConfirmButton.textContent = buttonLabel;
    actionConfirmButton.className = `btn ${buttonClass}`;
    actionConfirmReason.value = '';
    actionConfirmReason.classList.remove('is-invalid');
    actionConfirmReasonGroup.hidden = !pendingActionNeedsReason;
    actionConfirmReasonLabel.textContent = reasonLabel || '';
    actionConfirmModal.show();
  }

  actionConfirmElement.addEventListener('shown.bs.modal', () => {
    if (pendingActionNeedsReason) actionConfirmReason.focus();
    else actionConfirmButton.focus();
  });
  actionConfirmElement.addEventListener('hidden.bs.modal', () => {
    pendingActionForm = null;
  });
  actionConfirmReason.addEventListener('input', () => {
    actionConfirmReason.classList.remove('is-invalid');
  });
  actionConfirmButton.addEventListener('click', () => {
    if (!pendingActionForm) return;
    const form = pendingActionForm;
    if (pendingActionNeedsReason) {
      const reason = actionConfirmReason.value.trim();
      if (reason === '') {
        actionConfirmReason.classList.add('is-invalid');
        actionConfirmReason.focus();
        return;
      }
      let reasonInput = form.querySelector('input[name="reason"]');
      if (!reasonInput) {
        reasonInput = document.createElement('input');
        reasonInput.type = 'hidden';
        reasonInput.name = 'reason';
        form.appendChild(reasonInput);
      }
      reasonInput.value = reason;
    }
    pendingActionForm = null;
    actionConfirmModal.hide();
    HTMLFormElement.prototype.submit.call(form);
  });
  let requestPage = 1;
  let requestPageSizeValue = Number(requestPageSize.value);
  let requestLoadController = null;
  let requestSearchTimer = null;
  const updateRequestSearchClear = () => {
    requestSearchClear.hidden = requestSearch.value.trim() === '';
  };
  updateRequestSearchClear();

  function showRequestFeedback(type, message) {
    requestActionFeedback.className = `alert alert-${type} alert-dismissible fade show request-feedback`;
    requestActionFeedback.setAttribute('role', type === 'danger' ? 'alert' : 'status');
    requestActionFeedback.setAttribute('aria-live', type === 'danger' ? 'assertive' : 'polite');
    requestActionFeedback.textContent = message;
    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'btn-close';
    closeButton.setAttribute('data-bs-dismiss', 'alert');
    closeButton.setAttribute('aria-label', 'Dismiss notification');
    requestActionFeedback.appendChild(closeButton);
    requestActionFeedback.focus();
  }

  function appendCell(row, value) {
    const cell = document.createElement('td');
    cell.textContent = value === null || value === '' ? '—' : String(value);
    row.appendChild(cell);
    return cell;
  }

  function buildRequestActionForm(request, action, label, buttonClass, confirmation, reasonPrompt) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'update_request.php';

    const fields = {
      csrf_token: adminCsrfToken,
      id: request.id,
      action,
      return_section: 'manageRequests'
    };
    Object.entries(fields).forEach(([name, value]) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = String(value);
      form.appendChild(input);
    });
    const button = document.createElement('button');
    button.type = 'submit';
    button.className = `btn btn-sm ${buttonClass}`;
    button.textContent = label;
    form.appendChild(button);
    form.addEventListener('submit', event => {
      event.preventDefault();
      openActionConfirm(form, confirmation, label, buttonClass, reasonPrompt);
    });
    return form;
  }

  function renderRequestActions(request, cell) {
    const actions = document.createElement('div');
    actions.className = 'request-actions';
    const details = document.createElement('a');
    details.href = `view_request.php?id=${encodeURIComponent(request.id)}`;
    details.className = 'btn btn-secondary btn-sm';
    details.textContent = 'View Details';
    actions.appendChild(details);

    if (request.status === 'Pending') {
      actions.appendChild(buildRequestActionForm(
        request, 'approve', 'Approve', 'btn-success',
        'Approve this document request?', null
      ));
      actions.appendChild(buildRequestActionForm(
        request, 'decline', 'Decline', 'btn-decline',
        'Decline this document request?', 'Enter the reason for declining this request:'
      ));
    } else if (request.status === 'Approved') {
      const reschedule = document.createElement('button');
      reschedule.type = 'button';
      reschedule.className = 'btn btn-outline-primary btn-sm';
      reschedule.textContent = 'Reschedule';
      reschedule.addEventListener('click', () => openReschedule(request));
      actions.appendChild(reschedule);
      actions.appendChild(buildRequestActionForm(
        request, 'ready', 'Mark Ready', 'btn-success',
        'Confirm that the hard-copy document is prepared and ready for pickup?', null
      ));
    } else if (request.status === 'Ready for Pickup') {
      const reschedule = document.createElement('button');
      reschedule.type = 'button';
      reschedule.className = 'btn btn-outline-primary btn-sm';
      reschedule.textContent = 'Reschedule';
      reschedule.addEventListener('click', () => openReschedule(request));
      actions.appendChild(reschedule);
      actions.appendChild(buildRequestActionForm(
        request, 'release', 'Mark Released', 'btn-primary',
        'Confirm that the hard-copy document has actually been handed to the requester?', null
      ));
    }
    cell.appendChild(actions);
  }

  function openReschedule(request) {
    document.getElementById('rescheduleRequestId').value = request.id;
    document.getElementById('rescheduleDate').value = request.schedule_date;
    document.getElementById('rescheduleTime').value = request.schedule_time.slice(0, 5);
    rescheduleModal.show();
  }

  function makeRequestPageButton(label, page, disabled, active, ariaLabel) {
    const item = document.createElement('li');
    item.className = `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'page-link';
    button.textContent = label;
    button.disabled = disabled;
    if (ariaLabel) button.setAttribute('aria-label', ariaLabel);
    if (active) button.setAttribute('aria-current', 'page');
    if (!disabled && !active) {
      button.addEventListener('click', () => {
        requestPage = page;
        loadManageRequests();
      });
    }
    item.appendChild(button);
    requestPagination.appendChild(item);
  }

  function renderManageRequests(data) {
    requestBody.replaceChildren();
    if (data.requests.length === 0) {
      const emptyRow = document.createElement('tr');
      const emptyCell = document.createElement('td');
      emptyCell.colSpan = 9;
      emptyCell.textContent = 'No active requests match your search or filter.';
      emptyRow.appendChild(emptyCell);
      requestBody.appendChild(emptyRow);
    } else {
      data.requests.forEach(request => {
        const row = document.createElement('tr');
        appendCell(row, request.id);
        appendCell(row, `${request.firstname} ${request.lastname}`.trim());
        appendCell(row, request.studentid);
        appendCell(row, 'Student');
        appendCell(row, request.document_type);
        appendCell(row, request.request_date);
        appendCell(row, `${request.schedule_date} ${request.schedule_time}`);
        const statusCell = appendCell(row, '');
        const badge = document.createElement('span');
        const statusClass = request.status === 'Pending'
          ? 'pending'
          : request.status === 'Approved'
            ? 'approved'
            : 'ready';
        badge.className = `status-badge ${statusClass}`;
        badge.textContent = request.status;
        statusCell.replaceChildren(badge);
        const actionsCell = document.createElement('td');
        renderRequestActions(request, actionsCell);
        row.appendChild(actionsCell);
        requestBody.appendChild(row);
      });
    }

    const total = data.total;
    const pageCount = Math.ceil(total / requestPageSizeValue);
    const start = total === 0 ? 0 : (requestPage - 1) * requestPageSizeValue + 1;
    const end = Math.min(requestPage * requestPageSizeValue, total);
    requestInfo.textContent = `Showing ${start}–${end} of ${total} entries.`;
    requestPagination.replaceChildren();
    if (total <= requestPageSizeValue) return;

    makeRequestPageButton('‹ Previous', requestPage - 1, requestPage === 1, false, 'Previous page');
    const visiblePages = Array.from(new Set([1, pageCount, requestPage - 1, requestPage, requestPage + 1]))
      .filter(page => page >= 1 && page <= pageCount)
      .sort((a, b) => a - b);
    let last = 0;
    visiblePages.forEach(page => {
      if (last !== 0 && page - last > 1) {
        const ellipsis = document.createElement('li');
        ellipsis.className = 'page-ellipsis';
        ellipsis.textContent = '…';
        requestPagination.appendChild(ellipsis);
      }
      makeRequestPageButton(String(page), page, false, page === requestPage, `Page ${page}`);
      last = page;
    });
    makeRequestPageButton('Next ›', requestPage + 1, requestPage === pageCount, false, 'Next page');
  }

  async function loadManageRequests() {
    if (requestLoadController) requestLoadController.abort();
    requestLoadController = new AbortController();
    const [sort, direction] = requestSort.value.split(':');
    const params = new URLSearchParams({
      limit: String(requestPageSizeValue),
      offset: String((requestPage - 1) * requestPageSizeValue),
      search: requestSearch.value.trim(),
      status: requestStatusFilter.value,
      sort,
      direction
    });
    try {
      const response = await fetch(`admin_requests.php?${params}`, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Accept': 'application/json' },
        signal: requestLoadController.signal
      });
      if (!response.ok) throw new Error(`Request list failed (${response.status}).`);
      const data = await response.json();
      const pageCount = Math.ceil(data.total / requestPageSizeValue);
      if (pageCount > 0 && requestPage > pageCount) {
        requestPage = pageCount;
        return loadManageRequests();
      }
      renderManageRequests(data);
      requestListError.classList.add('d-none');
      return true;
    } catch (error) {
      if (error.name === 'AbortError') return;
      console.error('Unable to load active requests:', error);
      requestListError.classList.remove('d-none');
      return false;
    }
  }

  requestSearch.addEventListener('input', () => {
    updateRequestSearchClear();
    window.clearTimeout(requestSearchTimer);
    requestSearchTimer = window.setTimeout(() => {
      requestPage = 1;
      loadManageRequests();
    }, 250);
  });
  requestSearchClear.addEventListener('click', () => {
    requestSearch.value = '';
    updateRequestSearchClear();
    window.clearTimeout(requestSearchTimer);
    requestPage = 1;
    loadManageRequests();
    requestSearch.focus();
  });
  requestStatusFilter.addEventListener('change', () => {
    requestPage = 1;
    loadManageRequests();
  });
  requestSort.addEventListener('change', () => {
    requestPage = 1;
    loadManageRequests();
  });
  requestPageSize.addEventListener('change', () => {
    requestPageSizeValue = Number(requestPageSize.value) || 10;
    requestPage = 1;
    loadManageRequests();
  });
  document.getElementById('rescheduleDate').min = <?php echo json_encode(date('Y-m-d')); ?>;
  if (new URLSearchParams(window.location.search).get('section') === 'manageRequests') {
    document.querySelector('[data-section="manageRequests"]').click();
  }
  loadManageRequests();


  function setupTablePagination(config) {
    const table = document.getElementById(config.tableId);
    const tbody = table.tBodies[0];
    const pagination = document.getElementById(config.paginationId);
    const info = document.getElementById(config.infoId);
    const pageSizeSelect = document.getElementById(config.pageSizeId);
    let emptyRow = tbody.querySelector('[data-empty-state="true"]');
    const emptyMessage = emptyRow ? emptyRow.textContent.trim() : 'No records found.';
    let rows = Array.from(tbody.rows).filter(row => !row.hasAttribute('data-empty-state'));
    if (!emptyRow) {
      emptyRow = document.createElement('tr');
      emptyRow.dataset.emptyState = 'true';
      const emptyCell = document.createElement('td');
      emptyCell.colSpan = table.tHead.rows[0].cells.length;
      emptyRow.appendChild(emptyCell);
      tbody.appendChild(emptyRow);
    }
    let filteredRows = rows.slice();
    let currentPage = 1;
    let rowsPerPage = Number(pageSizeSelect.value) || 10;

    function addPageButton(label, page, disabled, active, ariaLabel) {
      const item = document.createElement('li');
      item.className = `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'page-link';
      button.textContent = label;
      if (ariaLabel) button.setAttribute('aria-label', ariaLabel);
      if (active) button.setAttribute('aria-current', 'page');
      button.disabled = disabled;
      if (!disabled && !active) {
        button.addEventListener('click', () => {
          currentPage = page;
          render();
        });
      }
      item.appendChild(button);
      pagination.appendChild(item);
    }

    function addEllipsis() {
      const item = document.createElement('li');
      item.className = 'page-ellipsis';
      item.textContent = '…';
      item.setAttribute('aria-hidden', 'true');
      pagination.appendChild(item);
    }

    function renderPagination(pageCount) {
      pagination.replaceChildren();
      if (filteredRows.length <= rowsPerPage) return;

      addPageButton('‹ Previous', currentPage - 1, currentPage === 1, false, 'Previous page');
      const pageSet = new Set([1, pageCount, currentPage - 1, currentPage, currentPage + 1]);
      const visiblePages = Array.from(pageSet)
        .filter(page => page >= 1 && page <= pageCount)
        .sort((a, b) => a - b);

      let previousPage = 0;
      visiblePages.forEach(page => {
        if (previousPage && page - previousPage > 1) addEllipsis();
        addPageButton(String(page), page, false, page === currentPage, `Page ${page}`);
        previousPage = page;
      });
      addPageButton('Next ›', currentPage + 1, currentPage === pageCount, false, 'Next page');
    }

    function render() {
      const total = filteredRows.length;
      const pageCount = Math.ceil(total / rowsPerPage);
      currentPage = Math.min(Math.max(currentPage, 1), Math.max(pageCount, 1));
      const startIndex = (currentPage - 1) * rowsPerPage;
      const endIndex = Math.min(startIndex + rowsPerPage, total);
      const visibleRows = new Set(filteredRows.slice(startIndex, endIndex));

      rows.forEach(row => {
        row.hidden = !visibleRows.has(row);
      });

      if (emptyRow) {
        emptyRow.cells[0].textContent = total === 0
          ? (rows.length === 0 ? emptyMessage : 'No matching records found.')
          : '';
        emptyRow.hidden = total !== 0;
      }

      info.textContent = `Showing ${total === 0 ? 0 : startIndex + 1}–${endIndex} of ${total} entries.`;
      renderPagination(pageCount);
    }

    function applyFilters() {
      const normalizedSearch = search ? search.value.trim().toLocaleLowerCase() : '';
      const selectedStatus = statusFilter ? statusFilter.value : '';
      filteredRows = rows.filter(row => {
        const matchesSearch = row.textContent.toLocaleLowerCase().includes(normalizedSearch);
        const matchesStatus = selectedStatus === ''
          || row.cells[config.statusColumnIndex].textContent.trim() === selectedStatus;
        return matchesSearch && matchesStatus;
      });
      currentPage = 1;
      render();
    }

    const search = config.searchId ? document.getElementById(config.searchId) : null;
    const statusFilter = config.statusId ? document.getElementById(config.statusId) : null;
    const searchClear = config.searchClearId
      ? document.getElementById(config.searchClearId)
      : null;
    if (search) {
      const updateSearchClear = () => {
        if (searchClear) searchClear.hidden = search.value.trim() === '';
      };
      search.addEventListener('input', () => {
        updateSearchClear();
        applyFilters();
      });
      if (searchClear) {
        updateSearchClear();
        searchClear.addEventListener('click', () => {
          search.value = '';
          updateSearchClear();
          applyFilters();
          search.focus();
        });
      }
    }
    if (statusFilter) {
      statusFilter.addEventListener('change', applyFilters);
    }

    if (config.sortId) {
      document.getElementById(config.sortId).addEventListener('change', function() {
        const [column, direction] = this.value.split(':');
        const columnIndex = Number(column);
        const multiplier = direction === 'ASC' ? 1 : -1;
        rows.sort((rowA, rowB) => {
          const valueA = rowA.cells[columnIndex].textContent.trim();
          const valueB = rowB.cells[columnIndex].textContent.trim();
          const numericA = Number(valueA);
          const numericB = Number(valueB);
          if (valueA !== '' && valueB !== '' && Number.isFinite(numericA) && Number.isFinite(numericB)) {
            return (numericA - numericB) * multiplier;
          }
          return valueA.localeCompare(valueB, undefined, { numeric: true, sensitivity: 'base' }) * multiplier;
        });
        rows.forEach(row => tbody.appendChild(row));
        applyFilters();
      });
    }

    pageSizeSelect.addEventListener('change', function() {
      rowsPerPage = Number(this.value) || 10;
      currentPage = 1;
      render();
    });
    render();
    render();
  }

  setupTablePagination({
    tableId: 'historyTable',
    paginationId: 'historyPagination',
    infoId: 'historyInfo',
    pageSizeId: 'historyPageSize',
    searchId: 'historySearch',
    searchClearId: 'historySearchClear',
    statusId: 'historyStatusFilter',
    statusColumnIndex: 3,
    sortId: 'historySort'
  });
  setupTablePagination({
    tableId: 'recentRequestsTable',
    paginationId: 'recentRequestsPagination',
    infoId: 'recentRequestsInfo',
    pageSizeId: 'recentRequestsPageSize'
  });
  setupTablePagination({
    tableId: 'pendingRequestsApprovalTable',
    paginationId: 'pendingRequestsApprovalPagination',
    infoId: 'pendingRequestsApprovalInfo',
    pageSizeId: 'pendingRequestsApprovalPageSize'
  });

  const requestsOverviewContext = document.getElementById('requestsOverviewChart').getContext('2d');
  requestsOverviewChart = new Chart(requestsOverviewContext, {
    type: 'bar',
    data: {
      labels: <?php echo json_encode($mostRequestedDocuments, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      datasets: [{
        label: 'Requests',
        data: <?php echo json_encode($mostRequestedCounts, JSON_THROW_ON_ERROR); ?>,
        backgroundColor: [
          'rgba(52, 120, 200, 0.88)',
          'rgba(33, 134, 83, 0.82)',
          'rgba(213, 139, 32, 0.82)',
          'rgba(101, 70, 165, 0.82)',
          'rgba(176, 42, 55, 0.78)',
          'rgba(23, 59, 99, 0.78)',
          'rgba(90, 153, 170, 0.82)'
        ],
        borderRadius: 8,
        barThickness: 20,
        maxBarThickness: 24
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      indexAxis: 'y',
      interaction: {
        intersect: false,
        mode: 'index'
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label(context) {
              const count = context.raw;
              return `${count} request${count === 1 ? '' : 's'}`;
            }
          }
        }
      },
      scales: {
        x: {
          beginAtZero: true,
          ticks: { precision: 0, stepSize: 1 },
          grid: { color: 'rgba(115, 119, 128, 0.12)' }
        },
        y: {
          grid: { display: false },
          ticks: { color: '#555b64', font: { size: 11 } }
        }
      }
    }
  });

</script>
</body>
</html>
