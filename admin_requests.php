<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    http_response_code(403);
    echo json_encode(['error' => 'Administrator access required.']);
    exit();
}

$pageSize = filter_var($_GET['limit'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 50],
]);
$offset = filter_var($_GET['offset'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 0],
]);
$pageSize = $pageSize === false || $pageSize === null ? 10 : $pageSize;
$offset = $offset === false || $offset === null ? 0 : $offset;
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$status = isset($_GET['status']) && is_string($_GET['status'])
    ? $_GET['status']
    : '';
$sort = isset($_GET['sort']) && is_string($_GET['sort'])
    ? $_GET['sort']
    : 'request_date';
$direction = isset($_GET['direction']) && is_string($_GET['direction'])
    ? strtoupper($_GET['direction'])
    : 'DESC';

$activeStatuses = ['Pending', 'Approved', 'Ready for Pickup'];
if ($status !== '' && !in_array($status, $activeStatuses, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request status filter.']);
    exit();
}

$sortColumns = [
    'request_date' => 'request_date',
    'schedule_date' => 'schedule_date',
    'schedule_time' => 'schedule_time',
];
if (!isset($sortColumns[$sort])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid sort field.']);
    exit();
}
if (!in_array($direction, ['ASC', 'DESC'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid sort direction.']);
    exit();
}

$whereParts = ["status IN ('Pending', 'Approved', 'Ready for Pickup')"];
$countTypes = '';
$countValues = [];
if ($status !== '') {
    $whereParts[] = 'status = ?';
    $countTypes .= 's';
    $countValues[] = $status;
}
if ($search !== '') {
    $whereParts[] = "(CONCAT_WS(' ', firstname, lastname) LIKE ?
                      OR CAST(id AS CHAR) LIKE ?
                      OR studentid LIKE ?
                      OR document_type LIKE ?)";
    $searchPattern = '%' . $search . '%';
    $countTypes .= 'ssss';
    array_push($countValues, $searchPattern, $searchPattern, $searchPattern, $searchPattern);
}
$whereSql = implode(' AND ', $whereParts);
$bindValues = static function (mysqli_stmt $stmt, string $types, array &$values): void {
    $parameters = [$types];
    foreach ($values as &$value) {
        $parameters[] = &$value;
    }
    $stmt->bind_param(...$parameters);
};

try {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM requests WHERE $whereSql");
    if ($countTypes !== '') {
        $bindValues($countStmt, $countTypes, $countValues);
    }
    $countStmt->execute();
    $total = (int) $countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $query = "SELECT id, firstname, lastname, studentid, course, document_type,
                     other_request, request_date, schedule_date, schedule_time, status
              FROM requests
              WHERE $whereSql
              ORDER BY {$sortColumns[$sort]} $direction, id DESC
              LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($query);
    $types = $countTypes . 'ii';
    $values = $countValues;
    $values[] = $pageSize;
    $values[] = $offset;
    $bindValues($stmt, $types, $values);
    $stmt->execute();
    $result = $stmt->get_result();
    $requests = [];

    while ($request = $result->fetch_assoc()) {
        $requests[] = $request;
    }
    $stmt->close();

    echo json_encode([
        'requests' => $requests,
        'total' => $total,
        'limit' => $pageSize,
        'offset' => $offset,
    ], JSON_INVALID_UTF8_SUBSTITUTE);
} catch (mysqli_sql_exception $e) {
    error_log('Unable to load manage requests list: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Requests are temporarily unavailable.']);
}
