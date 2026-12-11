<?php
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if (
    $userId === false ||
    ($_SESSION['role'] ?? '') !== 'student' ||
    empty($_SESSION['email']) ||
    !filter_var($_SESSION['email'], FILTER_VALIDATE_EMAIL)
) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required.']);
    exit();
}

$sendNotifications = static function (mysqli $conn, int $userId): void {
    $countStmt = $conn->prepare(
        "SELECT COUNT(*) AS unread_count
         FROM notifications
         WHERE user_id = ? AND is_read = 0"
    );
    $countStmt->bind_param('i', $userId);
    $countStmt->execute();
    $unreadCount = (int) ($countStmt->get_result()->fetch_assoc()['unread_count'] ?? 0);
    $countStmt->close();

    $listStmt = $conn->prepare(
        "SELECT title, message, notification_type, is_read,
                DATE_FORMAT(created_at, '%b %e, %Y %l:%i %p') AS display_time
         FROM notifications
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 100"
    );
    $listStmt->bind_param('i', $userId);
    $listStmt->execute();
    $result = $listStmt->get_result();
    $notifications = [];

    while ($notification = $result->fetch_assoc()) {
        $notification['is_read'] = (bool) $notification['is_read'];
        $notifications[] = $notification;
    }

    $listStmt->close();
    echo json_encode(
        ['unread_count' => $unreadCount, 'notifications' => $notifications],
        JSON_INVALID_UTF8_SUBSTITUTE
    );
};

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $sendNotifications($conn, (int) $userId);
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed.']);
        exit();
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $requestToken = $_POST['csrf_token'] ?? '';
    if (
        !is_string($sessionToken) ||
        !is_string($requestToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $requestToken) ||
        ($_POST['action'] ?? '') !== 'mark_all_read'
    ) {
        http_response_code(403);
        echo json_encode(['error' => 'The notification action could not be verified.']);
        exit();
    }

    $stmt = $conn->prepare(
        "UPDATE notifications
         SET is_read = 1, read_at = COALESCE(read_at, NOW())
         WHERE user_id = ? AND is_read = 0"
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();

    $sendNotifications($conn, (int) $userId);
} catch (mysqli_sql_exception $e) {
    error_log('Unable to load or update student notifications: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Notifications are temporarily unavailable.']);
}
