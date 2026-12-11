<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notification_helpers.php';
date_default_timezone_set('Asia/Manila');

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: loginasstud.html');
    exit();
}

$redirect = static function (string $message): void {
    header('Location: admindashboard.php?section=manageRequests&msg=' . rawurlencode($message));
    exit();
};

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !isset($_POST['id'], $_POST['action']) ||
    !is_scalar($_POST['id']) ||
    !is_string($_POST['action'])
) {
    $redirect('invalid_request');
}

$sessionToken = $_SESSION['csrf_token'] ?? '';
$requestToken = $_POST['csrf_token'] ?? '';
if (
    !is_string($sessionToken) ||
    !is_string($requestToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $requestToken)
) {
    $redirect('invalid_request');
}

$requestId = filter_var($_POST['id'], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$action = strtolower($_POST['action']);
$reason = isset($_POST['reason']) && is_string($_POST['reason'])
    ? trim($_POST['reason'])
    : '';
$actionMap = [
    'approve' => ['from' => 'Pending', 'to' => 'Approved'],
    'decline' => ['from' => 'Pending', 'to' => 'Declined'],
    'void' => ['from' => 'Pending', 'to' => 'Voided'],
    'ready' => ['from' => 'Approved', 'to' => 'Ready for Pickup'],
    'release' => ['from' => 'Ready for Pickup', 'to' => 'Released'],
];

if ($requestId === false || (!isset($actionMap[$action]) && $action !== 'reschedule')) {
    $redirect('invalid_request');
}
if ($action === 'decline' && $reason === '') {
    $redirect('decline_reason_required');
}
if ($action === 'void' && mb_strlen($reason) > 2000) {
    $redirect('invalid_reason');
}
if ($action === 'decline' && mb_strlen($reason) > 2000) {
    $redirect('invalid_reason');
}

$scheduleDate = '';
$scheduleTime = '';
$currentStatus = '';
$newStatus = '';
$notificationTitle = '';
$notificationType = '';
$notificationMessage = '';
$eventKey = '';
$historyAction = '';
$historyReason = null;
$releasedAt = null;

if ($action === 'reschedule') {
    $scheduleDate = isset($_POST['schedule_date']) && is_string($_POST['schedule_date'])
        ? $_POST['schedule_date']
        : '';
    $selectedTime = isset($_POST['schedule_time']) && is_string($_POST['schedule_time'])
        ? $_POST['schedule_time']
        : '';
    $validSlots = [
        '09:00' => '09:00:00',
        '10:00' => '10:00:00',
        '11:00' => '11:00:00',
        '13:00' => '13:00:00',
        '14:00' => '14:00:00',
        '15:00' => '15:00:00',
        '16:00' => '16:00:00',
    ];
    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $scheduleDate,
        new DateTimeZone('Asia/Manila')
    );
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (
        $date === false ||
        ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $scheduleDate ||
        $scheduleDate < date('Y-m-d') ||
        !isset($validSlots[$selectedTime])
    ) {
        $redirect('invalid_schedule');
    }
    $scheduleTime = $validSlots[$selectedTime];
    $appointment = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $scheduleDate . ' ' . $scheduleTime,
        new DateTimeZone('Asia/Manila')
    );
    if ($appointment <= new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'))) {
        $redirect('invalid_schedule');
    }
} elseif ($action === 'void' && mb_strlen($reason) > 2000) {
    $redirect('invalid_reason');
}

try {
    $conn->begin_transaction();
    $stmt = $conn->prepare(
        'SELECT id, user_id, document_type, schedule_date, schedule_time, status
         FROM requests
         WHERE id = ?
         FOR UPDATE'
    );
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$request) {
        $conn->rollback();
        $redirect('request_not_found');
    }

    $currentStatus = (string) $request['status'];
    $requestUserId = $request['user_id'] === null ? null : (int) $request['user_id'];
    $documentType = (string) $request['document_type'];

    if ($action === 'reschedule') {
        if (!in_array($currentStatus, ['Approved', 'Ready for Pickup'], true)) {
            $conn->rollback();
            $redirect('request_unavailable');
        }
        if (
            $scheduleDate === $request['schedule_date'] &&
            $scheduleTime === $request['schedule_time']
        ) {
            $conn->rollback();
            $redirect('schedule_unchanged');
        }

        $newStatus = $currentStatus;
        $historyAction = 'Rescheduled';
        $historyReason = 'Updated pickup schedule to ' . $scheduleDate . ' ' . $scheduleTime . '.';
        $stmt = $conn->prepare(
            'UPDATE requests
             SET schedule_date = ?, schedule_time = ?
             WHERE id = ? AND status = ?'
        );
        $stmt->bind_param('ssis', $scheduleDate, $scheduleTime, $requestId, $currentStatus);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            $conn->rollback();
            $redirect('request_unavailable');
        }
        $stmt->close();
        $notificationType = 'appointment_rescheduled';
        $notificationTitle = 'Appointment Rescheduled';
        $notificationMessage = sprintf(
            'Your pickup appointment for %s has been rescheduled to %s.',
            $documentType,
            formatNotificationAppointment($scheduleDate, $scheduleTime)
        );
        $eventKey = sprintf('request:%d:rescheduled:%sT%s', $requestId, $scheduleDate, $scheduleTime);
    } else {
        $transition = $actionMap[$action];
        if ($currentStatus !== $transition['from']) {
            $conn->rollback();
            $redirect('request_unavailable');
        }

        $newStatus = $transition['to'];
        $historyAction = $newStatus;
        $historyReason = in_array($action, ['decline', 'void'], true) && $reason !== ''
            ? $reason
            : null;
        $releasedAt = $action === 'release' ? date('Y-m-d H:i:s') : null;

        if ($action === 'release') {
            $stmt = $conn->prepare(
                "UPDATE requests
                 SET status = ?, released_at = ?
                 WHERE id = ? AND status = ?"
            );
            $stmt->bind_param('ssis', $newStatus, $releasedAt, $requestId, $currentStatus);
        } elseif ($action === 'decline') {
            $stmt = $conn->prepare(
                'UPDATE requests
                 SET status = ?, decline_reason = ?
                 WHERE id = ? AND status = ?'
            );
            $stmt->bind_param('ssis', $newStatus, $reason, $requestId, $currentStatus);
        } elseif ($action === 'void') {
            $stmt = $conn->prepare(
                'UPDATE requests
                 SET status = ?, void_reason = ?
                 WHERE id = ? AND status = ?'
            );
            $stmt->bind_param('ssis', $newStatus, $reason, $requestId, $currentStatus);
        } else {
            $stmt = $conn->prepare(
                'UPDATE requests
                 SET status = ?
                 WHERE id = ? AND status = ?'
            );
            $stmt->bind_param('sis', $newStatus, $requestId, $currentStatus);
        }
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            $conn->rollback();
            $redirect('request_unavailable');
        }
        $stmt->close();

        if ($action === 'approve') {
            $notificationType = 'request_approved';
            $notificationTitle = 'Request Approved';
            $notificationMessage = sprintf(
                'Your request for %s has been approved. Your scheduled pickup is %s.',
                $documentType,
                formatNotificationAppointment(
                    (string) $request['schedule_date'],
                    (string) $request['schedule_time']
                )
            );
        } elseif ($action === 'decline') {
            $notificationType = 'request_declined';
            $notificationTitle = 'Request Declined';
            $notificationMessage = 'Your request for ' . $documentType . ' has been declined. Reason: ' . $reason;
        } elseif ($action === 'void') {
            $notificationType = 'request_voided';
            $notificationTitle = 'Request Voided';
            $notificationMessage = 'Your request for ' . $documentType . ' has been voided.';
            if ($reason !== '') {
                $notificationMessage .= ' Reason: ' . $reason;
            }
        } elseif ($action === 'ready') {
            $notificationType = 'document_ready';
            $notificationTitle = 'Document Ready for Pickup';
            $notificationMessage = 'The hard-copy document for your request for ' . $documentType .
                ' is ready. Please collect it in person at the school and bring your valid school ID.';
        } else {
            $notificationType = 'document_released';
            $notificationTitle = 'Document Released';
            $notificationMessage = 'Your hard-copy document for ' . $documentType .
                ' has been released to you.';
        }
        $eventKey = 'request:' . $requestId . ':' . strtolower(str_replace(' ', '-', $newStatus));
    }

    $historyStmt = $conn->prepare(
        'INSERT INTO request_history (request_id, action, reason, action_date)
         VALUES (?, ?, ?, NOW())'
    );
    $historyStmt->bind_param('iss', $requestId, $historyAction, $historyReason);
    $historyStmt->execute();
    $historyStmt->close();

    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log('Unable to process admin request action: ' . $e->getMessage());
    $redirect('update_failed');
}

if ($requestUserId !== null && $notificationTitle !== '') {
    createStudentNotification(
        $conn,
        $requestUserId,
        (int) $requestId,
        $eventKey,
        $notificationType,
        $notificationTitle,
        $notificationMessage
    );
}

$redirect('request_updated');
