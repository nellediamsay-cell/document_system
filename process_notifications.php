<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notification_helpers.php';

$timezone = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $timezone);
$reminderWindowEnd = $now->modify('+24 hours')->format('Y-m-d H:i:s');
$currentAppointmentTime = $now->format('Y-m-d H:i:s');

try {
    $stmt = $conn->prepare(
        "SELECT id, document_type, schedule_date, schedule_time
         FROM requests
         WHERE status = 'Approved'
           AND user_id IS NOT NULL
           AND TIMESTAMP(schedule_date, schedule_time) > ?
           AND TIMESTAMP(schedule_date, schedule_time) <= ?
         ORDER BY schedule_date, schedule_time, id"
    );
    $stmt->bind_param('ss', $currentAppointmentTime, $reminderWindowEnd);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($request = $result->fetch_assoc()) {
        $requestId = (int) $request['id'];
        $studentUserId = findStudentUserIdForRequest($conn, $requestId);
        if ($studentUserId === null) {
            continue;
        }

        $scheduleDate = (string) $request['schedule_date'];
        $scheduleTime = (string) $request['schedule_time'];
        $appointment = formatNotificationAppointment($scheduleDate, $scheduleTime);
        $message = sprintf(
            'Reminder: your pickup appointment for %s is scheduled for %s. Please bring your valid school ID.',
            (string) $request['document_type'],
            $appointment
        );
        $eventKey = sprintf(
            'request:%d:appointment-reminder:%sT%s',
            $requestId,
            $scheduleDate,
            $scheduleTime
        );

        createStudentNotification(
            $conn,
            $studentUserId,
            $requestId,
            $eventKey,
            'appointment_reminder',
            'Upcoming Pickup Appointment',
            $message
        );
    }

    $stmt->close();
    echo "Appointment reminders checked.\n";
} catch (mysqli_sql_exception $e) {
    error_log('Unable to process appointment reminders: ' . $e->getMessage());
    fwrite(STDERR, "Appointment reminders could not be processed.\n");
    exit(1);
}
