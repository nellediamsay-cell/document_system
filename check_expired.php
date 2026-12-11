<?php
date_default_timezone_set('Asia/Manila');
require_once "db.php";
require_once __DIR__ . '/notification_helpers.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/vendor/autoload.php';

$smtpHost = getenv('SMTP_HOST');
$smtpUsername = getenv('SMTP_USERNAME');
$smtpPassword = getenv('SMTP_PASSWORD');
$smtpPort = filter_var(getenv('SMTP_PORT') ?: '587', FILTER_VALIDATE_INT);
$smtpEncryption = strtolower(getenv('SMTP_ENCRYPTION') ?: 'tls');
$smtpFromEmail = getenv('SMTP_FROM_EMAIL') ?: $smtpUsername;
$smtpFromName = getenv('SMTP_FROM_NAME') ?: 'Document Request System';
$smtpConfigured = $smtpHost &&
    $smtpUsername &&
    $smtpPassword &&
    $smtpPort &&
    filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL) &&
    in_array($smtpEncryption, ['tls', 'ssl'], true);

try {
    $expiryCutoff = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))
        ->modify('-24 hours')
        ->format('Y-m-d H:i:s');
    $expiredStmt = $conn->prepare(
        "SELECT id, firstname, lastname, email, document_type, schedule_date, schedule_time
         FROM requests
         WHERE status = 'Pending'
           AND TIMESTAMP(schedule_date, schedule_time) < ?"
    );
    $expiredStmt->bind_param('s', $expiryCutoff);
    $expiredStmt->execute();
    $result = $expiredStmt->get_result();
    $update = $conn->prepare(
        "UPDATE requests
         SET status = 'Voided',
             void_reason = 'Automatically voided after the pickup period expired.'
         WHERE id = ? AND status = 'Pending'"
    );

    while ($row = $result->fetch_assoc()) {
        $requestId = (int) $row['id'];
        $update->bind_param('i', $requestId);
        $update->execute();

        if ($update->affected_rows !== 1) {
            continue;
        }

        $studentUserId = findStudentUserIdForRequest($conn, $requestId);
        if ($studentUserId !== null) {
            createStudentNotification(
                $conn,
                $studentUserId,
                $requestId,
                'request:' . $requestId . ':voided',
                'request_voided',
                'Request Voided',
                sprintf(
                    'Your request for %s has been voided. Please review the request details or contact the registrar\'s office if you need assistance.',
                    (string) $row['document_type']
                )
            );
        }

        $history = $conn->prepare(
            "INSERT INTO request_history (request_id, action, reason, action_date)
             VALUES (?, 'Voided', 'Automatically voided after the pickup period expired.', NOW())"
        );
        $history->bind_param('i', $requestId);
        $history->execute();
        $history->close();

        if (!$smtpConfigured) {
            error_log('Expired request email was not sent because SMTP settings are incomplete or invalid.');
            continue;
        }

        $fullname = trim($row['firstname'] . ' ' . $row['lastname']);
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUsername;
            $mail->Password = $smtpPassword;
            $mail->SMTPSecure = $smtpEncryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $smtpPort;
            $mail->setFrom($smtpFromEmail, $smtpFromName);
            $mail->addAddress($row['email'], $fullname);
            $mail->isHTML(true);
            $mail->Subject = 'Request Voided';
            $mail->Body = sprintf(
                '<h3>Hello %s,</h3><p>Your request for <b>%s</b> scheduled on <b>%s at %s</b> was not claimed within 24 hours.</p>
                <p>The request is now voided. Please request again if needed.</p>',
                htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($row['document_type'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($row['schedule_date'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($row['schedule_time'], ENT_QUOTES, 'UTF-8')
            );
            $mail->send();
        } catch (Exception $e) {
            error_log('Expired request email failed: ' . $mail->ErrorInfo);
        }
    }

    $update->close();
    $expiredStmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('Unable to check expired requests: ' . $e->getMessage());
    http_response_code(500);
    exit('Expired requests could not be checked.');
}

echo 'Expired requests checked.';
