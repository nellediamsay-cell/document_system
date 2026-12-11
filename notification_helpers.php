<?php

function findStudentUserIdForRequest(mysqli $conn, int $requestId): ?int
{
    try {
        $stmt = $conn->prepare(
            "SELECT user_id
             FROM requests
             WHERE id = ?
             LIMIT 1"
        );
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$request || $request['user_id'] === null) {
            error_log('Request has no linked student account for notification.');
            return null;
        }

        return (int) $request['user_id'];
    } catch (mysqli_sql_exception $e) {
        error_log('Unable to find notification recipient: ' . $e->getMessage());
        return null;
    }
}

function createStudentNotification(
    mysqli $conn,
    int $studentUserId,
    int $requestId,
    string $eventKey,
    string $notificationType,
    string $title,
    string $message
): bool {
    try {
        $stmt = $conn->prepare(
            "INSERT INTO notifications
                (user_id, request_id, event_key, notification_type, title, message)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = id"
        );
        $stmt->bind_param(
            'iissss',
            $studentUserId,
            $requestId,
            $eventKey,
            $notificationType,
            $title,
            $message
        );
        $stmt->execute();
        $stmt->close();
        return true;
    } catch (mysqli_sql_exception $e) {
        error_log('Unable to create student notification: ' . $e->getMessage());
        return false;
    }
}

function formatNotificationAppointment(string $date, string $time): string
{
    $timezone = new DateTimeZone('Asia/Manila');
    $appointment = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $date . ' ' . $time,
        $timezone
    );

    if ($appointment === false) {
        return $date . ' at ' . $time;
    }

    return $appointment->format('F j, Y') . ' at ' . $appointment->format('g:i A');
}
