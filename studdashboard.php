<?php
session_start();
require_once "db.php";
require_once __DIR__ . '/notification_helpers.php';
date_default_timezone_set('Asia/Manila');

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'student' ||
    empty($_SESSION['email']) ||
    !filter_var($_SESSION['email'], FILTER_VALIDATE_EMAIL)
) {
    header("Location: loginasstud.html");
    exit();
}

$studentEmail = $_SESSION['email'];
if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['progress_request_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    $progressRequestId = filter_input(INPUT_GET, 'progress_request_id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($progressRequestId === false || $progressRequestId === null) {
        http_response_code(404);
        echo json_encode(['error' => 'This request could not be found in your account.']);
        exit();
    }

    try {
        $studentUserId = (int) $_SESSION['user_id'];
        $progressStmt = $conn->prepare(
            'SELECT id, document_type, status, request_date, decline_reason, void_reason
             FROM requests
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $progressStmt->bind_param('ii', $progressRequestId, $studentUserId);
        $progressStmt->execute();
        $progressRequest = $progressStmt->get_result()->fetch_assoc();
        $progressStmt->close();

        if (!$progressRequest) {
            http_response_code(404);
            echo json_encode(['error' => 'This request could not be found in your account.']);
            exit();
        }

        $historyStmt = $conn->prepare(
            'SELECT action, action_date, reason
             FROM request_history
             WHERE request_id = ?
             ORDER BY action_date ASC, id ASC'
        );
        $historyStmt->bind_param('i', $progressRequestId);
        $historyStmt->execute();
        $historyResult = $historyStmt->get_result();
        $progressHistory = [];
        while ($historyEntry = $historyResult->fetch_assoc()) {
            $progressHistory[] = $historyEntry;
        }
        $historyStmt->close();

        echo json_encode([
            'request' => $progressRequest,
            'history' => $progressHistory,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    } catch (mysqli_sql_exception $e) {
        error_log('Unable to load student request progress: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Progress details are temporarily unavailable. Please try again.']);
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profile_action'])) {
    $profileToken = $_POST['csrf_token'] ?? '';
    if (
        !is_string($profileToken) ||
        !hash_equals($_SESSION['csrf_token'], $profileToken)
    ) {
        $_SESSION['error_msg'] = 'Your request could not be verified. Please try again.';
        header("Location: studdashboard.php?section=profile");
        exit();
    }

    $profileAction = is_string($_POST['profile_action']) ? $_POST['profile_action'] : '';
    $studentUserId = (int) $_SESSION['user_id'];

    if ($profileAction === 'update_profile') {
        $name = isset($_POST['profile_name']) && is_string($_POST['profile_name'])
            ? trim($_POST['profile_name'])
            : '';
        $email = isset($_POST['profile_email']) && is_string($_POST['profile_email'])
            ? trim($_POST['profile_email'])
            : '';

        if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $_SESSION['error_msg'] = 'Enter a valid name and email address (maximum 100 characters each).';
            header("Location: studdashboard.php?section=profile");
            exit();
        }

        try {
            $check = $conn->prepare("SELECT id FROM students WHERE email = ? AND id <> ? LIMIT 1");
            $check->bind_param('si', $email, $studentUserId);
            $check->execute();
            $emailInUse = $check->get_result()->num_rows > 0;
            $check->close();

            if ($emailInUse) {
                $_SESSION['error_msg'] = 'That email address is already registered to another account.';
                header("Location: studdashboard.php?section=profile");
                exit();
            }

            $stmt = $conn->prepare("UPDATE students SET name = ?, email = ? WHERE id = ?");
            $stmt->bind_param('ssi', $name, $email, $studentUserId);
            $stmt->execute();
            $stmt->close();

            $_SESSION['name'] = $name;
            $_SESSION['email'] = $email;
            $_SESSION['success_msg'] = 'Your profile has been updated.';
        } catch (mysqli_sql_exception $e) {
            error_log('Unable to update student profile: ' . $e->getMessage());
            $_SESSION['error_msg'] = 'Your profile could not be updated. Please try again.';
        }

        header("Location: studdashboard.php?section=profile");
        exit();
    }

    if ($profileAction === 'change_password') {
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password'])
            ? $_POST['current_password']
            : '';
        $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password'])
            ? $_POST['new_password']
            : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
            ? $_POST['confirm_password']
            : '';

        try {
            $stmt = $conn->prepare("SELECT password FROM students WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $studentUserId);
            $stmt->execute();
            $studentPassword = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$studentPassword || !password_verify($currentPassword, $studentPassword['password'])) {
                $_SESSION['error_msg'] = 'The current password is incorrect.';
            } elseif (strlen($newPassword) < 8) {
                $_SESSION['error_msg'] = 'The new password must be at least 8 characters.';
            } elseif ($newPassword !== $confirmPassword) {
                $_SESSION['error_msg'] = 'The new password and confirmation do not match.';
            } else {
                $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $update = $conn->prepare("UPDATE students SET password = ? WHERE id = ?");
                $update->bind_param('si', $newPasswordHash, $studentUserId);
                $update->execute();
                $update->close();

                session_regenerate_id(true);
                $_SESSION['success_msg'] = 'Your password has been changed.';
            }
        } catch (mysqli_sql_exception $e) {
            error_log('Unable to change student password: ' . $e->getMessage());
            $_SESSION['error_msg'] = 'Your password could not be changed. Please try again.';
        }

        header("Location: studdashboard.php?section=profile");
        exit();
    }

    $_SESSION['error_msg'] = 'That profile action is not available.';
    header("Location: studdashboard.php?section=profile");
    exit();
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require __DIR__ . '/vendor/autoload.php';

$settingsResult = $conn->query("SELECT logo, school_name FROM site_settings WHERE id=1");
$settings = $settingsResult ? $settingsResult->fetch_assoc() : [];
$logo = $settings['logo'] ?? 'img/logo.png';
$school_name = $settings['school_name'] ?? 'St. Rose Colleges Educational Foundation, Inc.';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    $requestToken = $_POST['csrf_token'] ?? '';
    if (
        !is_string($requestToken) ||
        !hash_equals($_SESSION['csrf_token'], $requestToken)
    ) {
        $_SESSION['error_msg'] = 'Your request could not be verified. Please try again.';
        header("Location: studdashboard.php?section=requestForm");
        exit();
    }

    $readPost = static function (string $key): string {
        return isset($_POST[$key]) && is_string($_POST[$key])
            ? trim($_POST[$key])
            : '';
    };

    $fullname = trim((string) ($_SESSION['name'] ?? ''));
    $address = $readPost('address');
    $studentid = trim((string) ($_SESSION['student_id'] ?? ''));
    $course = $readPost('cys');
    $document = $readPost('document');
    $purpose = $readPost('purpose');
    $selectedDate = $readPost('selected_date');
    $selectedTime = $readPost('selected_time');
    $quantityValue = $readPost('quantity');

    $_SESSION['request_form_values'] = [
        'fullname' => $fullname,
        'address' => $address,
        'studentid' => $studentid,
        'cys' => $course,
        'document' => $document,
        'purpose' => $purpose,
        'selected_date' => $selectedDate,
        'selected_time' => $selectedTime,
        'quantity' => $quantityValue,
    ];

    $date = DateTime::createFromFormat('!Y-m-d', $selectedDate);
    $dateErrors = DateTime::getLastErrors();
    $validDate = $date !== false &&
        ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)) &&
        $date->format('Y-m-d') === $selectedDate &&
        $selectedDate >= date('Y-m-d');
    $validTimes = ['09:00 AM', '10:00 AM', '11:00 AM', '01:00 PM', '02:00 PM', '03:00 PM', '04:00 PM'];
    $time = DateTime::createFromFormat('!h:i A', $selectedTime);
    $timeErrors = DateTime::getLastErrors();
    $validTime = in_array($selectedTime, $validTimes, true) &&
        $time !== false &&
        ($timeErrors === false || ($timeErrors['warning_count'] === 0 && $timeErrors['error_count'] === 0));
    $quantity = filter_var($quantityValue, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 5],
    ]);
    $validDocuments = [
        'Certificate of Enrollment',
        'Certificate of Grades',
        'Good Moral Certificate',
        'Transcript of Records',
    ];

    if (
        $fullname === '' ||
        $address === '' ||
        $studentid === '' ||
        $course === '' ||
        !in_array($document, $validDocuments, true) ||
        !$validDate ||
        !$validTime ||
        $quantity === false
    ) {
        $_SESSION['error_msg'] = 'Please complete the form and select a valid quantity, date, and appointment time.';
        header("Location: studdashboard.php?section=requestForm");
        exit();
    }

    if ($selectedDate === date('Y-m-d')) {
        $appointment = DateTime::createFromFormat('!Y-m-d H:i:s', $selectedDate . ' ' . $time->format('H:i:s'));
        if ($appointment <= new DateTime()) {
            $_SESSION['error_msg'] = 'Please select an appointment time that has not passed.';
            header("Location: studdashboard.php?section=requestForm");
            exit();
        }
    }

    $nameParts = preg_split('/\s+/', $fullname, 2);
    $firstname = $nameParts[0] ?? '';
    $lastname = $nameParts[1] ?? '';
    $scheduleTime = $time->format('H:i:s');
    $studentAccountId = (int) $_SESSION['user_id'];

    try {
        $stmt = $conn->prepare(
            "INSERT INTO requests
                (user_id, firstname, lastname, address, studentid, course, request_date, document_type,
                 other_request, status, schedule_date, schedule_time, email, quantity)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, 'Pending', ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "issssssssssi",
            $studentAccountId,
            $firstname,
            $lastname,
            $address,
            $studentid,
            $course,
            $document,
            $purpose,
            $selectedDate,
            $scheduleTime,
            $studentEmail,
            $quantity
        );
        $stmt->execute();
        $requestId = (int) $stmt->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        error_log('Unable to save student request: ' . $e->getMessage());
        $_SESSION['error_msg'] = 'Your request could not be saved. Please try again.';
        header("Location: studdashboard.php?section=requestForm");
        exit();
    }

    createStudentNotification(
        $conn,
        (int) $_SESSION['user_id'],
        $requestId,
        'request:' . $requestId . ':submitted',
        'request_submitted',
        'Request Submitted Successfully',
        sprintf(
            'Your request for %s has been submitted successfully. Your selected appointment is %s. Please wait for the registrar\'s approval.',
            $document,
            formatNotificationAppointment($selectedDate, $scheduleTime)
        )
    );

    unset($_SESSION['request_form_values']);
    $_SESSION['success_msg'] = 'Request submitted successfully.';

    $smtpHost = getenv('SMTP_HOST');
    $smtpUsername = getenv('SMTP_USERNAME');
    $smtpPassword = getenv('SMTP_PASSWORD');
    $smtpPort = filter_var(getenv('SMTP_PORT') ?: '587', FILTER_VALIDATE_INT);
    $smtpEncryption = strtolower(getenv('SMTP_ENCRYPTION') ?: 'tls');
    $smtpFromEmail = getenv('SMTP_FROM_EMAIL') ?: $smtpUsername;
    $smtpFromName = getenv('SMTP_FROM_NAME') ?: 'Document Request System';

    if (
        !$smtpHost ||
        !$smtpUsername ||
        !$smtpPassword ||
        !$smtpPort ||
        !filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL) ||
        !in_array($smtpEncryption, ['tls', 'ssl'], true)
    ) {
        error_log('Request confirmation email was not sent because SMTP settings are incomplete or invalid.');
        $_SESSION['email_warning_msg'] = 'Your request was saved, but email confirmation is temporarily unavailable.';
    } else {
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
            $mail->addAddress($studentEmail, $fullname);
            $mail->isHTML(true);
            $mail->Subject = 'Request Submitted Successfully';
            $mail->Body = sprintf(
                '<h3>Hello %s,</h3><p>Your request for <b>%s</b> has been submitted.</p>
                <p><b>Schedule:</b> %s at %s</p>
                <p>You must claim within <b>24 hours</b> of your schedule, or it will be voided.</p>',
                htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($document, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($selectedTime, ENT_QUOTES, 'UTF-8')
            );
            $mail->send();
        } catch (Exception $e) {
            error_log('Request confirmation email failed: ' . $mail->ErrorInfo);
            $_SESSION['email_warning_msg'] = 'Your request was saved, but email confirmation could not be sent.';
        }
    }

    header("Location: studdashboard.php?section=requestForm");
    exit();
}

$formValues = $_SESSION['request_form_values'] ?? [];
unset($_SESSION['request_form_values']);
$successMessage = $_SESSION['success_msg'] ?? '';
$errorMessage = $_SESSION['error_msg'] ?? '';
$emailWarningMessage = $_SESSION['email_warning_msg'] ?? '';
unset($_SESSION['success_msg'], $_SESSION['error_msg'], $_SESSION['email_warning_msg']);
$feedbackSection = isset($_GET['section']) && $_GET['section'] === 'profile'
    ? 'profile'
    : 'requestForm';
$feedbackMessages = [];
if ($successMessage !== '') {
    $feedbackMessages[] = ['type' => 'success', 'message' => $successMessage];
}
if ($errorMessage !== '') {
    $feedbackMessages[] = ['type' => 'danger', 'message' => $errorMessage];
}
if ($emailWarningMessage !== '') {
    $feedbackMessages[] = ['type' => 'warning', 'message' => $emailWarningMessage];
}
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$statusCounts = null;
try {
    $stmt = $conn->prepare(
        "SELECT
            SUM(status = 'Pending') AS pending_count,
            SUM(status = 'Approved') AS approved_count,
            SUM(status = 'Ready for Pickup') AS ready_count,
            SUM(status = 'Released') AS released_count
         FROM requests
         WHERE user_id = ?"
    );
    $studentUserId = (int) $_SESSION['user_id'];
    $stmt->bind_param('i', $studentUserId);
    $stmt->execute();
    $statusCounts = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('Unable to load student request status counts: ' . $e->getMessage());
}

$studentProfile = null;
try {
    $stmt = $conn->prepare(
        "SELECT student_id, name, email
         FROM students
         WHERE id = ?
         LIMIT 1"
    );
    $studentUserId = (int) $_SESSION['user_id'];
    $stmt->bind_param('i', $studentUserId);
    $stmt->execute();
    $studentProfile = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('Unable to load student profile: ' . $e->getMessage());
}

$appointment = null;
$appointmentLoadFailed = false;
try {
    $stmt = $conn->prepare(
        "SELECT id, document_type, schedule_date, schedule_time, status
         FROM requests
         WHERE user_id = ?
           AND status NOT IN ('Released', 'Declined', 'Voided')
           AND schedule_date IS NOT NULL
           AND schedule_date <> '0000-00-00'
           AND schedule_time IS NOT NULL
           AND schedule_time <> '00:00:00'
           AND TIMESTAMP(schedule_date, schedule_time) >= NOW()
         ORDER BY schedule_date ASC, schedule_time ASC, id ASC
         LIMIT 1"
    );
    $studentUserId = (int) $_SESSION['user_id'];
    $stmt->bind_param('i', $studentUserId);
    $stmt->execute();
    $appointment = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('Unable to load upcoming student pickup appointment: ' . $e->getMessage());
    $appointmentLoadFailed = true;
}

$pageSizeOptions = [5, 10, 15];
$requestedPageSize = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT);
$pageSize = in_array($requestedPageSize, $pageSizeOptions, true)
    ? $requestedPageSize
    : 5;
$requestStatuses = ['Pending', 'Approved', 'Ready for Pickup', 'Released', 'Declined', 'Voided'];
$requestedStatus = filter_input(INPUT_GET, 'status', FILTER_UNSAFE_RAW);
$statusFilter = is_string($requestedStatus) && in_array($requestedStatus, $requestStatuses, true)
    ? $requestedStatus
    : '';
$requestedSearch = filter_input(INPUT_GET, 'search', FILTER_UNSAFE_RAW);
$searchTerm = is_string($requestedSearch) ? substr(trim($requestedSearch), 0, 100) : '';
$searchPattern = '%' . $searchTerm . '%';
$requestedPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$requestedPage = is_int($requestedPage) && $requestedPage > 0 ? $requestedPage : 1;
$totalRequests = null;
$totalPages = 1;
$currentPage = 1;
$recentRequests = false;
try {
    $studentUserId = (int) $_SESSION['user_id'];
    $countStmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM requests
         WHERE user_id = ?
           AND (? = '' OR status = ?)
           AND (? = '' OR document_type LIKE ? OR status LIKE ?
                OR CAST(id AS CHAR) LIKE ? OR other_request LIKE ?)"
    );
    $countStmt->bind_param(
        'isssssss',
        $studentUserId,
        $statusFilter,
        $statusFilter,
        $searchTerm,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern
    );
    $countStmt->execute();
    $totalRequests = (int) $countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $totalPages = max(1, (int) ceil($totalRequests / $pageSize));
    $currentPage = min($requestedPage, $totalPages);
    $offset = ($currentPage - 1) * $pageSize;

    $stmt = $conn->prepare(
        "SELECT id, document_type, request_date, status
         FROM requests
         WHERE user_id = ?
           AND (? = '' OR status = ?)
           AND (? = '' OR document_type LIKE ? OR status LIKE ?
                OR CAST(id AS CHAR) LIKE ? OR other_request LIKE ?)
         ORDER BY request_date DESC, id DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->bind_param(
        'isssssssii',
        $studentUserId,
        $statusFilter,
        $statusFilter,
        $searchTerm,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $pageSize,
        $offset
    );
    $stmt->execute();
    $recentRequests = $stmt->get_result();
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('Unable to load recent student requests: ' . $e->getMessage());
}
$rangeStart = $totalRequests === null || $totalRequests === 0
    ? 0
    : (($currentPage - 1) * $pageSize) + 1;
$rangeEnd = $totalRequests === null
    ? 0
    : min($currentPage * $pageSize, $totalRequests);
$pageStart = max(1, $currentPage - 2);
$pageEnd = min($totalPages, $currentPage + 2);
$paginationQuery = http_build_query([
    'per_page' => $pageSize,
    'status' => $statusFilter,
    'search' => $searchTerm,
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <title>Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
  <style>
   
:root {
    --primary: #a51d32;
    --primary-dark: #801528;
    --primary-light: #f9e9ec;
    --background: #f5f5f6;
    --surface: #ffffff;
    --text: #292929;
    --muted: #777b83;
    --border: #e7e7e9;
    --success: #218653;
    --warning: #d58b20;
    --info: #3478c8;
    --sidebar-width: 250px;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'Poppins', sans-serif;
    background: var(--background);
    color: var(--text);
    font-size: 14px;
}

.sidebar {
    width: var(--sidebar-width);
    min-height: 100vh;
    position: fixed;
    inset: 0 auto 0 0;
    z-index: 1000;
    padding: 50px 16px;
    background: linear-gradient(165deg, #123b68 0%, #174d7d 52%, #216596 100%);
    border-right: 1px solid #10365d;
    box-shadow: 5px 0 22px rgba(18, 59, 104, 0.12);
    color: #fff;
}

.sidebar img {
    width: 78px;
    height: 78px;
    object-fit: contain;
    display: block;
    margin: 0 auto 14px;
}

.sidebar h2 {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.7;
    text-align: center;
    margin: 0 0 32px;
    padding: 0 8px 22px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.2);
    color: #fff;
}

.sidebar ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.sidebar ul li {
    border: none;
    margin-bottom: 7px;
}

.sidebar ul li a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 15px;
    border-radius: 9px;
    color: rgba(255, 255, 255, 0.82);
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.2s, color 0.2s;
}

.sidebar ul li a i {
    width: 18px;
    font-size: 16px;
    text-align: center;
}

.sidebar ul li a:hover,
.sidebar ul li a.active {
    color: #123b68;
    background: #fff;
    box-shadow: 0 5px 14px rgba(7, 31, 56, 0.18);
}

.sidebar ul li a:focus-visible {
    outline: 3px solid rgba(255, 255, 255, 0.72);
    outline-offset: 2px;
}

.main-content {
    margin-left: var(--sidebar-width);
    padding: 35px 38px;
    min-height: 100vh;
    background: var(--background);
}

.main-content > h1 {
    font-size: 25px;
    font-weight: 600;
    margin: 0;
    letter-spacing: -0.5px;
    color: #292929;
}

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 28px;
}

.dashboard-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

.dashboard-header-action {
    position: relative;
    display: inline-grid;
    width: 42px;
    height: 42px;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 50%;
    background: var(--surface);
    color: #3478c8;
    font-size: 17px;
    cursor: pointer;
    transition: background 0.2s, color 0.2s, border-color 0.2s;
}

.dashboard-header-action:hover,
.dashboard-header-action:focus-visible {
    border-color: #3478c8;
    background: #eaf2fc;
    color: #245fa4;
}

.dashboard-header-action:focus-visible {
    outline: 3px solid rgba(52, 120, 200, 0.2);
    outline-offset: 2px;
}

.header-notification-count {
    position: absolute;
    top: -5px;
    right: -7px;
    min-width: 18px;
    padding: 2px 5px;
    border: 2px solid var(--surface);
    border-radius: 999px;
    background: #dc3545;
    color: #fff;
    font-size: 9px;
    font-weight: 600;
    line-height: 1.2;
    text-align: center;
}

.section {
    display: none;
}

.section.active {
    display: block;
}

.card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.025);
    overflow: hidden;
}

.card-body {
    padding: 25px;
}

.card h2 {
    font-size: 19px;
    font-weight: 600;
    margin-bottom: 22px;
    color: var(--text);
}

.card h5 {
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
}

.student-services-banner {
    position: relative;
    display: flex;
    width: 100%;
    height: 244px;
    min-height: 244px;
    align-items: center;
    overflow: hidden;
    padding: 25px 28px;
    border: 1px solid #dce8f4;
    border-radius: 13px;
    background:
        radial-gradient(circle at 88% 18%, rgba(205, 227, 249, .52) 0, rgba(205, 227, 249, 0) 28%),
        linear-gradient(120deg, #fff 0%, #f8fbff 62%, #eef6ff 100%);
    color: #23384e;
}

.student-services-copy {
    position: relative;
    z-index: 1;
    width: 68%;
    max-width: 470px;
}

.student-services-label {
    display: inline-block;
    margin-bottom: 9px;
    color: #3478c8;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

.student-services-copy h2 {
    max-width: 430px;
    margin: 0 0 9px;
    color: #173b63;
    font-size: clamp(20px, 2vw, 27px);
    font-weight: 600;
    letter-spacing: -.5px;
    line-height: 1.2;
}

.student-services-copy p {
    max-width: 1000px;
    margin: 0 0 14px;
    color: #62758a;
    font-size: 13pppppx;
    line-height: 1.6;
}

.student-services-button {
    display: inline-flex;
    min-height: 34px;
    align-items: center;
    gap: 8px;
    padding: 8px 13px;
    border: 1px solid #3478c8;
    border-radius: 8px;
    background: #3478c8;
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
    transition: background .2s, border-color .2s, transform .2s;
}

.student-services-button:hover,
.student-services-button:focus-visible {
    transform: translateY(-1px);
    border-color: #245fa4;
    background: #245fa4;
    color: #fff;
}

.student-services-button:focus-visible {
    outline: 3px solid rgba(52, 120, 200, .22);
    outline-offset: 2px;
}

.student-services-art {
    position: absolute;
    top: 50%;
    right: 3%;
    width: 31%;
    max-width: 230px;
    height: auto;
    transform: translateY(-50%);
}

.dashboard-overview {
    display: grid;
    grid-template-columns: minmax(0, 1.3fr) minmax(270px, 0.9fr);
    align-items: stretch;
    gap: 20px;
}

.dashboard-overview > * {
    min-width: 0;
}

.dashboard-overview > .dashboard-status {
    grid-column: 1;
    grid-row: 1;
}

.dashboard-overview > .appointment-card {
    grid-column: 2;
    grid-row: 1;
}

.appointment-card {
    height: 100%;
    border: 1px solid #dce8f4;
    border-top: 3px solid #3478c8;
    background: linear-gradient(145deg, #fff 0%, #f8fbff 100%);
}

.appointment-card .card-body {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    padding: 22px;
}

.appointment-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.appointment-heading-icon {
    flex: 0 0 40px;
    display: grid;
    width: 40px;
    height: 40px;
    place-items: center;
    border-radius: 12px;
    background: #eaf2fc;
    color: #2868ae;
    font-size: 16px;
}

.appointment-heading h2 {
    margin: 0;
    color: var(--text);
    font-size: 16px;
    font-weight: 600;
    line-height: 1.4;
}

.appointment-document {
    margin-bottom: 14px;
}

.appointment-label {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 11px;
    font-weight: 500;
}

.appointment-document-name {
    color: var(--text);
    font-size: 14px;
    font-weight: 600;
    line-height: 1.45;
    overflow-wrap: anywhere;
}

.appointment-card dl {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    margin: 0 0 14px;
    width: 100%;
}

.appointment-card dt {
    margin-bottom: 4px;
    color: var(--muted);
    font-size: 11px;
    font-weight: 500;
}

.appointment-card dd {
    margin: 0;
    color: var(--text);
    font-size: 12px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.appointment-detail {
    padding: 10px 11px;
    border: 1px solid #e6edf5;
    border-radius: 9px;
    background: rgba(255, 255, 255, 0.88);
}

.appointment-card .appointment-status {
    display: inline-flex;
    width: fit-content;
    padding: 5px 9px;
    border-radius: 999px;
    background: #e0edff;
    color: #245fa4;
    font-size: 10px;
    font-weight: 600;
}

.appointment-empty {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    margin: 0;
    padding: 14px;
    border: 1px dashed #d4e1ef;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.7);
    color: var(--muted);
    line-height: 1.5;
}

.appointment-empty i {
    margin-top: 2px;
    color: #3478c8;
}

.appointment-reminder {
    margin: 0 0 14px;
    padding: 10px 12px;
    border-radius: 9px;
    background: #f1f8f3;
    color: #176d42;
    font-size: 11px;
    font-weight: 500;
    line-height: 1.55;
}

.appointment-progress-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    align-self: flex-start;
    margin-top: auto;
    padding: 9px 14px;
    border: 1px solid #3478c8;
    border-radius: 8px;
    background: #3478c8;
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    box-shadow: 0 3px 8px rgba(52, 120, 200, 0.18);
    transition: background 0.2s, border-color 0.2s, box-shadow 0.2s, transform 0.2s;
}

.appointment-progress-button:hover,
.appointment-progress-button:focus-visible {
    border-color: #245fa4;
    background: #245fa4;
    color: #fff;
    box-shadow: 0 5px 12px rgba(36, 95, 164, 0.22);
    transform: translateY(-1px);
}

.appointment-progress-button:focus-visible {
    outline: 3px solid rgba(52, 120, 200, 0.22);
    outline-offset: 2px;
}

.request-progress-table-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 7px 11px;
    border: 1px solid #3478c8;
    border-radius: 8px;
    background: #3478c8;
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
    box-shadow: 0 2px 6px rgba(52, 120, 200, 0.16);
    transition: background 0.2s, border-color 0.2s, box-shadow 0.2s, transform 0.2s;
}

.request-progress-table-button:hover,
.request-progress-table-button:focus-visible {
    transform: translateY(-1px);
    border-color: #245fa4;
    background: #245fa4;
    color: #fff;
    box-shadow: 0 4px 10px rgba(36, 95, 164, 0.2);
}

.request-progress-table-button:focus-visible {
    outline: 3px solid rgba(52, 120, 200, 0.22);
    outline-offset: 2px;
}

.progress-modal .modal-content {
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 18px 55px rgba(20, 20, 25, 0.18);
}

.progress-modal .modal-header {
    padding: 18px 22px 12px;
    border-bottom: 0;
}

.progress-modal .modal-title {
    color: var(--primary-dark);
    font-size: 19px;
    font-weight: 600;
}

.progress-modal .modal-body {
    max-height: min(72vh, 620px);
    overflow-y: auto;
    padding: 12px 22px 24px;
}

.progress-request-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    padding: 0 0 17px;
    border-bottom: 1px solid var(--border);
}

.progress-request-heading h3 {
    margin: 0 0 5px;
    color: var(--text);
    font-size: 16px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.progress-request-id {
    color: var(--muted);
    font-size: 11px;
}

.progress-status-badge {
    flex: 0 0 auto;
    padding: 6px 10px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 600;
}

.progress-status-pending { background: #fff0cb; color: #875700; }
.progress-status-approved,
.progress-status-released { background: #dff5e8; color: #176d42; }
.progress-status-ready { background: #e0edff; color: #245fa4; }
.progress-status-declined { background: #f9e3e7; color: #a51d32; }
.progress-status-voided,
.progress-status-unknown { background: #e9eaed; color: #5c6067; }

.request-progress-tracker {
    margin: 18px 0 0;
    padding: 0;
    list-style: none;
}

.request-progress-step {
    position: relative;
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr);
    gap: 12px;
    min-height: 67px;
}

.request-progress-step:not(:last-child)::after {
    position: absolute;
    top: 34px;
    bottom: 0;
    left: 16px;
    width: 2px;
    background: #e6e7ea;
    content: "";
}

.request-progress-step.completed:not(:last-child)::after {
    background: #8bc6a5;
}

.request-progress-icon {
    z-index: 1;
    display: grid;
    width: 34px;
    height: 34px;
    place-items: center;
    border: 2px solid #dfe1e5;
    border-radius: 50%;
    background: #fff;
    color: #8b8e96;
    font-size: 12px;
}

.request-progress-step.completed .request-progress-icon {
    border-color: var(--success);
    background: var(--success);
    color: #fff;
}

.request-progress-step.active .request-progress-icon {
    border-color: var(--primary);
    background: var(--primary-light);
    color: var(--primary);
    box-shadow: 0 0 0 3px rgba(165, 29, 50, 0.08);
}

.request-progress-copy {
    padding: 3px 0 17px;
}

.request-progress-copy h4 {
    margin: 0 0 4px;
    font-size: 13px;
    font-weight: 600;
}

.request-progress-step.pending .request-progress-copy h4 {
    color: #777b83;
    font-weight: 500;
}

.request-progress-step.active .request-progress-copy h4 {
    color: var(--primary);
    font-weight: 600;
}

.request-progress-copy p {
    margin: 0;
    color: var(--muted);
    font-size: 11px;
}

.request-progress-terminal {
    display: flex;
    gap: 11px;
    margin-top: 5px;
    padding: 13px;
    border: 1px solid #f1c8ce;
    border-radius: 10px;
    background: #fff8f8;
    color: #8b1e2c;
}

.request-progress-terminal > i {
    margin-top: 2px;
}

.request-progress-terminal strong {
    display: block;
    margin-bottom: 3px;
    font-size: 13px;
}

.request-progress-terminal p {
    margin: 0;
    color: #6d4348;
    font-size: 11px;
    line-height: 1.5;
    white-space: pre-wrap;
}

.request-progress-error {
    margin: 0;
}

.progress-modal .modal-body.is-loading {
    min-height: 120px;
}

.request-table-controls {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
}

.request-pagination .page-link {
    display: inline-flex;
    min-height: 34px;
    align-items: center;
    justify-content: center;
    border-color: #dce5f0;
    background: #fff;
    color: #2868ae;
    font-size: 12px;
    font-weight: 500;
    text-decoration: none;
    transition: background 0.18s, border-color 0.18s, color 0.18s, box-shadow 0.18s;
}

.request-pagination .page-link:hover {
    z-index: 1;
    border-color: #a9c5e4;
    background: #edf4fc;
    color: #1f568e;
}

.request-pagination .page-link:focus-visible {
    z-index: 2;
    outline: 3px solid rgba(52, 120, 200, 0.18);
    outline-offset: 1px;
    box-shadow: none;
}

.request-pagination .page-item.active .page-link {
    border-color: #3478c8;
    background: #3478c8;
    color: #fff;
}

.request-pagination .page-item.disabled .page-link {
    border-color: #e4e9f0;
    background: #f4f6f9;
    color: #a0a8b4;
    opacity: 1;
}

.request-pagination .page-item:first-child .page-link,
.request-pagination .page-item:last-child .page-link {
    padding-right: 12px;
    padding-left: 12px;
    font-weight: 600;
}

.request-pagination .page-item:not(:first-child) .page-link {
    margin-left: 4px;
}

.request-pagination .page-item.disabled .page-link[aria-disabled="true"] {
    cursor: not-allowed;
}

.request-pagination {
    flex-wrap: wrap;
}

.request-table-controls nav {
    max-width: 100%;
}

.request-filter-panel {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) minmax(170px, 210px) auto minmax(130px, auto);
    align-items: end;
    gap: 12px;
    margin-bottom: 18px;
    padding: 16px;
    border: 1px solid #e8eaf0;
    border-radius: 12px;
    background: linear-gradient(135deg, #fafbfe 0%, #f5f7fb 100%);
}

.request-filter-field {
    min-width: 0;
}

.request-filter-field label {
    display: block;
    margin-bottom: 6px;
    color: #555b66;
    font-size: 11px;
    font-weight: 600;
}

.request-search-control {
    position: relative;
}

.request-search-control > i {
    position: absolute;
    top: 50%;
    left: 13px;
    color: #7f8794;
    font-size: 13px;
    transform: translateY(-50%);
    pointer-events: none;
}

.request-filter-panel .form-control,
.request-filter-panel .form-select {
    min-height: 40px;
    border-color: #dfe3eb;
    border-radius: 8px;
    background-color: #fff;
    color: var(--text);
    font-size: 12px;
    box-shadow: none;
}

.request-filter-panel .form-control {
    padding-left: 36px;
}

.request-filter-panel .form-control:focus,
.request-filter-panel .form-select:focus {
    border-color: #769bc8;
    box-shadow: 0 0 0 3px rgba(52, 120, 200, 0.1);
}

.request-filter-actions {
    display: flex;
    gap: 8px;
}

.request-filter-submit {
    min-height: 40px;
    padding: 8px 15px;
    border: 1px solid #3478c8;
    border-radius: 8px;
    background: #3478c8;
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    transition: background 0.2s, border-color 0.2s;
}

.request-filter-submit:hover,
.request-filter-submit:focus-visible {
    border-color: #245fa4;
    background: #245fa4;
    color: #fff;
}

.request-filter-clear {
    display: inline-flex;
    min-height: 40px;
    align-items: center;
    padding: 8px 11px;
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    background: #fff;
    color: #626a76;
    font-size: 12px;
    font-weight: 500;
    text-decoration: none;
}

.request-filter-clear:hover {
    border-color: #cbd4e0;
    background: #f7f9fc;
    color: #323945;
}

.request-results-label {
    color: #727985;
    font-size: 12px;
}

.status-card.released-count {
    border-left-color: #218653;
    background: #f5fbf7;
}

.released-count-icon {
    color: #218653;
    margin-left: 6px;
}

.pending {
    border-left-color: var(--warning);
    background: #fffdf8;
}

.approved {
    border-left-color: var(--success);
    background: #f8fcf9;
}

.released {
    border-left-color: var(--info);
    background: #f7faff;
}

.notification-count {
    margin-left: auto;
    min-width: 22px;
    padding: 3px 7px;
    border-radius: 999px;
    background: var(--primary);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    line-height: 1.2;
    text-align: center;
}

.notification-list {
    display: grid;
    gap: 12px;
}

.notification-item {
    padding: 18px 20px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
}

.notification-item.unread {
    border-left: 4px solid var(--info);
    background: #f7faff;
}

.notification-item p {
    margin: 8px 0;
    color: #555;
    white-space: pre-wrap;
}

.table {
    margin-bottom: 0;
    border-color: var(--border);
}

.table thead.table-header th,
.table thead.table-header th:first-child {
    background: #fafafa;
    color: #626262;
    font-size: 15px;
    font-weight: 600;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    padding: 15px 13px;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}

.table td {
    padding: 15px 13px;
    font-size: 15px;
    color: #555;
    vertical-align: middle;
    background: white;
}

.table tbody tr:hover td {
    background: #fcf8f9;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 500;
}

.badge.bg-warning {
    color: #875700 !important;
    background: #fff0cb !important;
}

.badge.bg-success {
    color: #176d42 !important;
    background: #dff5e8 !important;
}

.badge.bg-primary {
    color: #245fa4 !important;
    background: #e0edff !important;
}

.badge.bg-danger {
    color: #a51d32 !important;
    background: #f9e3e7 !important;
}

.badge.bg-secondary {
    color: #5c6067 !important;
    background: #e9eaed !important;
}

#requestForm.section {
    width: 100%;
    margin: 0;
}

.request-form-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(250px, 0.85fr);
    align-items: start;
    gap: 24px;
}

#requestForm .card {
    border-radius: 14px;
}

.request-instructions {
    background: #fff;
}

#requestForm .request-instructions .card-body {
    padding: 28px 24px;
}

#requestForm .request-instructions h2 {
    margin-bottom: 22px;
}

.request-instruction-list {
    display: grid;
    gap: 20px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.request-instruction-list li {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    color: #555;
    font-size: 13px;
    line-height: 1.6;
}

.request-instruction-list i {
    flex: 0 0 36px;
    display: grid;
    width: 36px;
    height: 36px;
    place-items: center;
    border-radius: 10px;
    background: #eaf2fc;
    color: #2868ae;
    font-size: 15px;
}

#requestForm .card-body {
    padding: 35px;
}

#requestForm h2 {
    text-align: left;
    font-size: 22px;
    font-weight: 600;
    margin-bottom: 28px;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--border);
    color: var(--text);
}

#requestForm form > .form-control,
#requestForm form > .form-select,
#requestForm form > textarea {
    width: 100%;
    min-height: 46px;
    margin-bottom: 17px;
    padding: 12px 14px;
    border: 1px solid #dedee2;
    border-radius: 8px;
    background-color: white;
    color: #333;
    font-family: inherit;
    font-size: 13px;
    box-shadow: none;
    transition: border-color 0.2s, box-shadow 0.2s;
}

#requestForm textarea {
    min-height: 100px;
    resize: vertical;
}

#requestForm .form-control:focus,
#requestForm .form-select:focus,
#requestForm textarea:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(165, 29, 50, 0.09);
    outline: none;
}

#requestForm label {
    display: block;
    margin: 8px 0 9px;
    color: #484848;
    font-size: 12px;
    font-weight: 600;
}

#requestForm #timeSlots {
    margin: 0 0 17px !important;
}

#requestForm #timeSelect {
    margin-bottom: 0;
}

#requestForm #submitRequestButton {
    width: 100%;
    margin-top: 8px;
    padding: 14px 18px;
    border: none;
    border-radius: 8px;
    background: #0d6efd;
    color: white;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    transition: background 0.2s, transform 0.2s;
}

#requestForm #submitRequestButton:hover {
    background: #0b5ed7;
    transform: translateY(-1px);
}

#requestForm #submitRequestButton:focus-visible {
    outline: 3px solid rgba(13, 110, 253, 0.45);
    outline-offset: 3px;
}

.profile-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.profile-detail {
    padding: 16px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: #fff;
}

.profile-detail dt {
    margin-bottom: 6px;
    color: var(--muted);
    font-size: 12px;
    font-weight: 500;
}

.profile-detail dd {
    margin: 0;
    color: var(--text);
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

#documents .d-flex {
    gap: 15px !important;
}

#documents .d-flex > a {
    min-width: 180px;
    min-height: 105px;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px !important;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: white;
    color: #414141;
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    transition: border-color 0.2s, background 0.2s;
}

#documents .d-flex > a:hover {
    border-color: var(--primary);
    background: #fff9fa;
    color: var(--primary);
}

.btn-dark {
    background: var(--primary);
    border-color: var(--primary);
}

.btn-dark:hover {
    background: var(--primary-dark);
    border-color: var(--primary-dark);
}

.bg-platinum {
    background-color: #e5e4e2 !important;
}

#timeSelect option.available {
    background: #e3f5e9;
    color: #176d42;
}

#timeSelect option.past {
    background: #eeeeef;
    color: #888;
}


@media (max-width: 992px) {
    .sidebar {
        width: 210px;
    }

    .main-content {
        margin-left: 210px;
        padding: 25px 20px;
    }

    #requestForm .card-body {
        padding: 25px;
    }
}

@media (max-width: 850px) {
    .request-form-layout {
        grid-template-columns: 1fr;
    }

    .dashboard-overview {
        grid-template-columns: minmax(0, 1fr);
    }

    .dashboard-overview > .dashboard-status,
    .dashboard-overview > .appointment-card {
        grid-column: 1;
        grid-row: auto;
    }

    .request-filter-panel {
        grid-template-columns: minmax(0, 1fr) minmax(150px, 0.65fr);
    }

    .request-filter-actions {
        grid-column: 1;
    }
}

@media (max-width: 600px) {
    .sidebar {
        width: 72px;
        padding: 20px 8px;
    }

    .sidebar img {
        width: 44px;
        height: 44px;
        margin-bottom: 18px;
    }

    .sidebar h2 {
        display: none;
    }

    .sidebar ul {
        margin-top: 25px;
    }

    .sidebar ul li a {
        justify-content: center;
        padding: 14px 8px;
        font-size: 0;
        gap: 0;
    }

    .sidebar ul li a i {
        font-size: 18px;
    }

    .main-content {
        margin-left: 72px;
        padding: 22px 12px;
    }

    .main-content > h1 {
        font-size: 20px;
    }

    .dashboard-header {
        gap: 10px;
        margin-bottom: 20px;
    }

    .dashboard-header-actions {
        gap: 6px;
    }

    .dashboard-header-action {
        width: 36px;
        height: 36px;
        font-size: 15px;
    }

    .request-filter-panel {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
        padding: 13px;
    }

    .request-filter-actions {
        grid-column: auto;
    }

    .progress-modal .modal-header {
        padding: 15px 16px 10px;
    }

    .progress-modal .modal-body {
        max-height: calc(100dvh - 125px);
        padding: 10px 16px 18px;
    }

    .progress-request-heading {
        flex-direction: column;
        align-items: flex-start;
        gap: 9px;
    }

    .card-body {
        padding: 17px;
    }

    #requestForm .card-body {
        padding: 20px 15px;
    }

    #requestForm .request-instructions .card-body {
        padding: 22px 18px;
    }

    #requestForm h2 {
        font-size: 19px;
    }

    #documents .d-flex > a {
        min-width: 100%;
    }

    .table td,
    .table thead.table-header th {
        padding: 11px 8px;
        font-size: 11px;
    }

    .profile-details {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .student-services-banner {
        padding: 20px;
    }

    .student-services-copy {
        width: 72%;
    }

    .student-services-art {
        right: 1%;
        width: 30%;
    }
}

@media (max-width: 380px) {
    .profile-details {
        grid-template-columns: 1fr;
    }

    .student-services-banner {
        padding: 16px;
    }

    .student-services-copy {
        width: 74%;
    }

    .student-services-copy h2 {
        font-size: 18px;
    }

    .student-services-copy p {
        font-size: 10px;
        line-height: 1.45;
    }

    .student-services-art {
        right: -3%;
        width: 28%;
        opacity: .8;
    }
}

</style>
</head>

<body>
  <div class="sidebar">
    <img src="<?php echo $logo; ?>" alt="Logo">
    <h2><?php echo $school_name; ?></h2>
    <ul>
      <li><a class="active" onclick="showSection('home')"><i class="fa-solid fa-house"></i> Home</a></li>
      <li><a onclick="showSection('documents')"><i class="fa-solid fa-file"></i> View Documents</a></li>
      <li><a onclick="showSection('requestForm')"><i class="fa-solid fa-pen-to-square"></i> Request Form</a></li>
      <li><a onclick="showSection('notifications')"><i class="fa-solid fa-bell"></i> Notifications <span id="notificationCount" class="notification-count d-none" aria-live="polite"></span></a></li>
      <li><a onclick="showSection('profile')"><i class="fa-solid fa-user-circle"></i> My Profile</a></li>
      <li><a href="#logoutConfirmationModal" data-bs-toggle="modal" aria-controls="logoutConfirmationModal"><i class="fa-solid fa-right-from-bracket"></i> Logout</a></li>
    </ul>
  </div>

  <div class="main-content">
    <header id="dashboardHeader" class="dashboard-header">
      <h1>Welcome, <?php echo $escape($_SESSION['name'] ?? 'Student'); ?></h1>
      <nav class="dashboard-header-actions" aria-label="Quick navigation">
        <button type="button" class="dashboard-header-action" aria-label="Open notifications" title="Notifications" onclick="showSection('notifications')">
          <i class="fa-solid fa-bell" aria-hidden="true"></i>
          <span id="headerNotificationCount" class="header-notification-count d-none" aria-live="polite"></span>
        </button>
        <button type="button" class="dashboard-header-action" aria-label="Open profile" title="My Profile" onclick="showSection('profile')">
          <i class="fa-solid fa-user" aria-hidden="true"></i>
        </button>
      </nav>
    </header>
    <!-- Home -->
    <div id="home" class="section active">
      <div class="dashboard-overview">
        <section class="dashboard-status" aria-label="Student services">
          <div class="student-services-banner">
            <div class="student-services-copy">
              <span class="student-services-label">STUDENT SERVICES</span>
              <h2>Your Academic Documents, Made Easier.</h2>
              <p>Request your academic records and schedule your preferred pickup date with ease. Track your request and stay updated on its progress.</p>
              <a class="student-services-button" href="studdashboard.php?section=requestForm">Request Now <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            <svg class="student-services-art" viewBox="0 0 280 220" role="img" aria-label="Academic document with graduation cap and verification seal" xmlns="http://www.w3.org/2000/svg">
              <defs>
                <linearGradient id="servicePaper" x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0" stop-color="#fff"/>
                  <stop offset="1" stop-color="#edf5fd"/>
                </linearGradient>
                <linearGradient id="serviceSeal" x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0" stop-color="#5a9bd8"/>
                  <stop offset="1" stop-color="#2868ae"/>
                </linearGradient>
              </defs>
              <circle cx="151" cy="111" r="95" fill="#e6f1fc"/>
              <path d="M66 31h104l39 39v111a10 10 0 0 1-10 10H66a10 10 0 0 1-10-10V41a10 10 0 0 1 10-10Z" fill="url(#servicePaper)" stroke="#b9d1e9" stroke-width="2"/>
              <path d="M170 31v31a8 8 0 0 0 8 8h31" fill="#dcecfb" stroke="#b9d1e9" stroke-width="2"/>
              <path d="M83 94h79M83 109h66M83 124h48" fill="none" stroke="#b5cbe0" stroke-linecap="round" stroke-width="5"/>
              <path d="M83 62h42" fill="none" stroke="#3478c8" stroke-linecap="round" stroke-width="5"/>
              <circle cx="176" cy="151" r="30" fill="#d7e9f9"/>
              <circle cx="176" cy="148" r="23" fill="url(#serviceSeal)" stroke="#fff" stroke-width="3"/>
              <path d="m166 148 7 7 14-16" fill="none" stroke="#fff" stroke-linecap="round" stroke-linejoin="round" stroke-width="4"/>
              <path d="m154 166-4 24 16-9 10 15 4-25M194 166l4 24-16-9-6 10" fill="#8bb8e2" stroke="#5b91c3" stroke-linejoin="round" stroke-width="2"/>
              <path d="m105 47 35-14 35 14-35 14-35-14Z" fill="#2868ae"/>
              <path d="M117 53v15c13 10 34 10 47 0V53l-24 10-23-10Z" fill="#3478c8"/>
              <path d="m174 47 7 3v17" fill="none" stroke="#2868ae" stroke-linecap="round" stroke-width="3"/>
              <circle cx="181" cy="70" r="4" fill="#2868ae"/>
              <path d="M91 175h42" fill="none" stroke="#d1dfed" stroke-linecap="round" stroke-width="4"/>
            </svg>
          </div>
        </section>

        <aside class="card appointment-card" aria-labelledby="upcomingAppointmentTitle">
          <div class="card-body">
            <div class="appointment-heading">
              <span class="appointment-heading-icon" aria-hidden="true"><i class="fa-regular fa-calendar-check"></i></span>
              <h2 id="upcomingAppointmentTitle">Upcoming Pickup Appointment</h2>
            </div>
            <?php if ($appointmentLoadFailed): ?>
              <p class="appointment-empty" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Appointment details are temporarily unavailable.</span></p>
            <?php elseif ($appointment === null): ?>
              <p class="appointment-empty"><i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i><span>No upcoming pickup appointments.</span></p>
            <?php else:
                $appointmentTimestamp = strtotime($appointment['schedule_date'] . ' ' . $appointment['schedule_time']);
                $appointmentDate = $appointmentTimestamp === false
                    ? $escape($appointment['schedule_date'])
                    : date('M d, Y', $appointmentTimestamp);
                $appointmentTime = $appointmentTimestamp === false
                    ? $escape($appointment['schedule_time'])
                    : date('h:i A', $appointmentTimestamp);
            ?>
              <div class="appointment-document">
                <span class="appointment-label">Document</span>
                <div class="appointment-document-name"><?php echo $escape($appointment['document_type']); ?></div>
              </div>
              <dl>
                <div class="appointment-detail"><dt>Date</dt><dd><?php echo $appointmentDate; ?></dd></div>
                <div class="appointment-detail"><dt>Time</dt><dd><?php echo $appointmentTime; ?></dd></div>
                <div class="appointment-detail"><dt>Status</dt><dd><span class="appointment-status"><?php echo $escape($appointment['status']); ?></span></dd></div>
              </dl>
              <?php if ($appointment['status'] === 'Ready for Pickup'): ?>
                <p class="appointment-reminder"><i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i> Your document is ready. Please claim it at your scheduled time.</p>
              <?php endif; ?>
              <button type="button" class="btn appointment-progress-button js-view-progress" data-request-id="<?php echo (int) $appointment['id']; ?>">
                <i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i> View Progress
              </button>
            <?php endif; ?>
          </div>
        </aside>
      </div>

      <div class="card shadow-sm mt-4">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
              <h5 class="mb-1">Recent Requests</h5>
              <p class="text-muted small mb-0">Find a request by document, purpose, status, or ID.</p>
            </div>
          </div>
          <form method="get" action="studdashboard.php" class="request-filter-panel">
            <input type="hidden" name="page" value="1">
            <div class="request-filter-field">
              <label for="requestSearch">Search requests</label>
              <div class="request-search-control">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input id="requestSearch" type="search" name="search" class="form-control" value="<?php echo $escape($searchTerm); ?>" maxlength="100" placeholder="Document name, purpose, or ID">
              </div>
            </div>
            <div class="request-filter-field">
              <label for="requestStatusFilter">Filter by status</label>
              <select id="requestStatusFilter" name="status" class="form-select">
                <option value="">All statuses</option>
                <?php foreach ($requestStatuses as $requestStatus): ?>
                  <option value="<?php echo $escape($requestStatus); ?>" <?php echo $statusFilter === $requestStatus ? 'selected' : ''; ?>><?php echo $escape($requestStatus); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="request-filter-field">
              <label for="requestsPerPage">Rows per page</label>
              <select id="requestsPerPage" name="per_page" class="form-select" onchange="this.form.submit()">
                <?php foreach ($pageSizeOptions as $pageSizeOption): ?>
                  <option value="<?php echo $pageSizeOption; ?>" <?php echo $pageSize === $pageSizeOption ? 'selected' : ''; ?>><?php echo $pageSizeOption; ?> rows</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="request-filter-actions">
              <button type="submit" class="request-filter-submit"><i class="fa-solid fa-filter me-1" aria-hidden="true"></i> Apply</button>
              <?php if ($searchTerm !== '' || $statusFilter !== ''): ?>
                <a class="request-filter-clear" href="studdashboard.php?section=home">Clear</a>
              <?php endif; ?>
            </div>
          </form>
          <div class="table-responsive">
          <table class="table table-bordered text-center table-custom">
          <thead class="table-header">
            <tr>
              <th>Document</th>
              <th>Date</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
<?php if ($recentRequests === false): ?>
            <tr><td colspan="4">Recent requests are temporarily unavailable.</td></tr>
<?php elseif ($recentRequests->num_rows === 0): ?>
            <tr><td colspan="4"><?php echo $searchTerm !== '' || $statusFilter !== '' ? 'No requests match your search or selected filter.' : 'No requests found.'; ?></td></tr>
<?php else:
    $statusClasses = [
        'Pending' => 'badge bg-warning text-dark',
        'Approved' => 'badge bg-success',
        'Ready for Pickup' => 'badge bg-info text-dark',
        'Released' => 'badge bg-primary',
        'Declined' => 'badge bg-danger',
        'Voided' => 'badge bg-secondary',
    ];
    while ($req = $recentRequests->fetch_assoc()):
        $requestTimestamp = strtotime($req['request_date']);
        $displayDate = $requestTimestamp === false
            ? $escape($req['request_date'])
            : date('M d, Y h:i A', $requestTimestamp);
        $status = (string) $req['status'];
        $statusClass = $statusClasses[$status] ?? 'badge bg-secondary';
?>
            <tr>
              <td><?php echo $escape($req['document_type']); ?></td>
              <td><?php echo $displayDate; ?></td>
              <td><span class="<?php echo $statusClass; ?>"><?php echo $escape($status); ?></span></td>
              <td><button type="button" class="btn request-progress-table-button js-view-progress" data-request-id="<?php echo (int) $req['id']; ?>"><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i> View Progress</button></td>
            </tr>
<?php endwhile; endif; ?>

</tbody>
</table>
          </div>
          <?php if ($totalRequests !== null): ?>
            <div class="request-table-controls mt-3">
              <p class="request-results-label mb-0">Showing <?php echo $rangeStart; ?>–<?php echo $rangeEnd; ?> of <?php echo $totalRequests; ?> requests<?php echo $searchTerm !== '' || $statusFilter !== '' ? ' matching your filters' : ''; ?>.</p>
              <?php if ($totalPages > 1): ?>
                <nav aria-label="Recent requests pages">
                  <ul class="pagination pagination-sm request-pagination mb-0">
                    <li class="page-item <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>">
                      <?php if ($currentPage <= 1): ?>
                        <span class="page-link" aria-disabled="true">Previous</span>
                      <?php else: ?>
                        <a class="page-link" href="studdashboard.php?<?php echo $escape($paginationQuery); ?>&amp;page=<?php echo $currentPage - 1; ?>" aria-label="Previous page">Previous</a>
                      <?php endif; ?>
                    </li>
                    <?php if ($pageStart > 1): ?>
                      <li class="page-item"><a class="page-link" href="studdashboard.php?<?php echo $escape($paginationQuery); ?>&amp;page=1">1</a></li>
                      <?php if ($pageStart > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++): ?>
                      <li class="page-item <?php echo $pageNumber === $currentPage ? 'active' : ''; ?>">
                        <a class="page-link" href="studdashboard.php?<?php echo $escape($paginationQuery); ?>&amp;page=<?php echo $pageNumber; ?>" <?php echo $pageNumber === $currentPage ? 'aria-current="page"' : ''; ?>><?php echo $pageNumber; ?></a>
                      </li>
                    <?php endfor; ?>
                    <?php if ($pageEnd < $totalPages): ?>
                      <?php if ($pageEnd < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                      <li class="page-item"><a class="page-link" href="studdashboard.php?<?php echo $escape($paginationQuery); ?>&amp;page=<?php echo $totalPages; ?>"><?php echo $totalPages; ?></a></li>
                    <?php endif; ?>
                    <li class="page-item <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>">
                      <?php if ($currentPage >= $totalPages): ?>
                        <span class="page-link" aria-disabled="true">Next</span>
                      <?php else: ?>
                        <a class="page-link" href="studdashboard.php?<?php echo $escape($paginationQuery); ?>&amp;page=<?php echo $currentPage + 1; ?>" aria-label="Next page">Next</a>
                      <?php endif; ?>
                    </li>
                  </ul>
                </nav>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>


    <div id="notifications" class="section">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <h2 class="mb-0">Notifications</h2>
        <button id="markAllNotificationsRead" type="button" class="btn btn-outline-primary btn-sm">
          Mark all as read
        </button>
      </div>
      <div id="notificationLoadError" class="alert alert-warning d-none" role="alert">
        Notifications are temporarily unavailable. Please try again shortly.
      </div>
      <div id="notificationList" class="notification-list" aria-live="polite">
        <p class="text-muted">Loading notifications...</p>
      </div>
    </div>

    <div id="profile" class="section">
      <h2 class="mb-3">My Profile</h2>
      <?php if ($feedbackSection === 'profile'): ?>
        <?php foreach ($feedbackMessages as $feedback): ?>
          <div class="alert alert-<?php echo $escape($feedback['type']); ?> alert-dismissible fade show" role="<?php echo $feedback['type'] === 'danger' ? 'alert' : 'status'; ?>" aria-live="<?php echo $feedback['type'] === 'danger' ? 'assertive' : 'polite'; ?>">
            <?php echo $escape($feedback['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss notification"></button>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php if ($studentProfile === null): ?>
        <div class="alert alert-warning" role="alert">
          Your profile is temporarily unavailable. Please try again later.
        </div>
      <?php else: ?>
        <div class="card mb-4">
          <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
              <h5 class="mb-0">Account Information</h5>
              <button type="button" class="btn btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#editProfileForm" aria-expanded="false" aria-controls="editProfileForm">Edit Profile</button>
            </div>
            <dl class="profile-details mb-0">
              <div class="profile-detail"><dt>Full Name</dt><dd><?php echo $escape($studentProfile['name']); ?></dd></div>
              <div class="profile-detail"><dt>Student ID</dt><dd><?php echo $escape($studentProfile['student_id']); ?></dd></div>
              <div class="profile-detail"><dt>Email Address</dt><dd><?php echo $escape($studentProfile['email']); ?></dd></div>
              <div class="profile-detail"><dt>Account Type</dt><dd>Student</dd></div>
            </dl>
            <div class="collapse mt-4" id="editProfileForm">
              <form method="post" class="border-top pt-4">
                <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
                <input type="hidden" name="profile_action" value="update_profile">
                <div class="mb-3">
                  <label for="profileName" class="form-label">Full Name</label>
                  <input id="profileName" type="text" name="profile_name" class="form-control" maxlength="100" value="<?php echo $escape($studentProfile['name']); ?>" required>
                </div>
                <div class="mb-3">
                  <label for="profileEmail" class="form-label">Email Address</label>
                  <input id="profileEmail" type="email" name="profile_email" class="form-control" maxlength="100" value="<?php echo $escape($studentProfile['email']); ?>" required>
                </div>
                <button type="submit" class="btn btn-primary">Save Profile</button>
              </form>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-body">
            <h5 class="mb-3">Change Password</h5>
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
              <input type="hidden" name="profile_action" value="change_password">
              <div class="mb-3">
                <label for="currentPassword" class="form-label">Current Password</label>
                <input id="currentPassword" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
              </div>
              <div class="mb-3">
                <label for="newPassword" class="form-label">New Password</label>
                <input id="newPassword" type="password" name="new_password" class="form-control" minlength="8" autocomplete="new-password" required>
              </div>
              <div class="mb-3">
                <label for="confirmPassword" class="form-label">Confirm New Password</label>
                <input id="confirmPassword" type="password" name="confirm_password" class="form-control" minlength="8" autocomplete="new-password" required>
              </div>
              <button type="submit" class="btn btn-primary">Update Password</button>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Documents -->
    <div id="documents" class="section">
      <div class="card"><div class="card-body">
        <h2>Available Documents</h2>
        <div class="d-flex flex-wrap" style="gap:10px;">
          <a href="files/certificate_of_enrollment.pdf" target="_blank" class="card flex-fill text-center p-3">Certificate of Enrollment</a>
          <a href="files/st_rose_Certificate_of_Grades.pdf" target="_blank" class="card flex-fill text-center p-3">Certificate of Grades</a>
          <a href="files/st_rose_Good_Moral.pdf" target="_blank" class="card flex-fill text-center p-3">Good Moral Certificate</a>
          <a href="files/st_rose_TOR.pdf" target="_blank" class="card flex-fill text-center p-3">Transcript of Records</a>
        </div>
      </div></div>
    </div>

    <!-- Request Form -->
    <div id="requestForm" class="section">
    <?php if ($feedbackSection === 'requestForm'): ?>
      <?php foreach ($feedbackMessages as $feedback): ?>
        <div class="alert alert-<?php echo $escape($feedback['type']); ?> alert-dismissible fade show" role="<?php echo $feedback['type'] === 'danger' ? 'alert' : 'status'; ?>" aria-live="<?php echo $feedback['type'] === 'danger' ? 'assertive' : 'polite'; ?>">
          <?php echo $escape($feedback['message']); ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss notification"></button>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
    <div class="request-form-layout">
      <div class="card shadow-sm"><div class="card-body">
        <h2>Request Form</h2>
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
          <input type="text" name="fullname" placeholder="Full Name" class="form-control" value="<?php echo $escape($formValues['fullname'] ?? ($_SESSION['name'] ?? '')); ?>" required>
          <input type="email" name="email" placeholder="Email" class="form-control" value="<?php echo $escape($studentEmail); ?>" readonly required>
          <input type="text" name="address" placeholder="Address" class="form-control" value="<?php echo $escape($formValues['address'] ?? ''); ?>" required>
          <input type="text" name="studentid" placeholder="Student ID" class="form-control" value="<?php echo $escape($formValues['studentid'] ?? ($_SESSION['student_id'] ?? '')); ?>" required>
          <input type="text" name="cys" placeholder="Course/Year/Section" class="form-control" value="<?php echo $escape($formValues['cys'] ?? ''); ?>" required>
          <select name="document" class="form-select" required>
            <option value="">-- Choose Document --</option>
            <?php foreach (['Certificate of Enrollment', 'Certificate of Grades', 'Good Moral Certificate', 'Transcript of Records'] as $documentOption): ?>
              <option value="<?php echo $escape($documentOption); ?>" <?php echo ($formValues['document'] ?? '') === $documentOption ? 'selected' : ''; ?>><?php echo $escape($documentOption); ?></option>
            <?php endforeach; ?>
          </select>
          <input type="number" name="quantity" placeholder="Quantity (Max: 5)" class="form-control" min="1" max="5" value="<?php echo $escape($formValues['quantity'] ?? '1'); ?>" required>
          <textarea name="purpose" placeholder="Purpose" class="form-control"><?php echo $escape($formValues['purpose'] ?? ''); ?></textarea>

          <label>Select Date:</label>
          <input type="date" id="datePicker" name="selected_date" class="form-control" value="<?php echo $escape($formValues['selected_date'] ?? ''); ?>" required>

          <div id="timeSlots" style="margin-top:15px; display:none;">
            <label>Select Time:</label>
            <select id="timeSelect" name="selected_time" class="form-select" required>
              <option value="">-- Choose Time --</option>
              <?php foreach (['09:00 AM', '10:00 AM', '11:00 AM', '01:00 PM', '02:00 PM', '03:00 PM', '04:00 PM'] as $timeOption): ?>
                <option value="<?php echo $escape($timeOption); ?>" <?php echo ($formValues['selected_time'] ?? '') === $timeOption ? 'selected' : ''; ?>><?php echo $escape($timeOption); ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <button id="submitRequestButton" type="submit" name="submit_request" class="btn btn-dark w-100">Submit Request</button>
        </form>
      </div></div>

      <aside class="card shadow-sm request-instructions" aria-labelledby="requestInstructionsTitle">
        <div class="card-body">
          <h2 id="requestInstructionsTitle">Before You Submit</h2>
          <ul class="request-instruction-list">
            <li>
              <i class="fa-solid fa-user-check" aria-hidden="true"></i>
              <span>Make sure your personal details match the information in your registered account.</span>
            </li>
            <li>
              <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
              <span>State the purpose of your document request clearly.</span>
            </li>
            <li>
              <i class="fa-solid fa-list-check" aria-hidden="true"></i>
              <span>Review your details, document selection, and appointment before submitting.</span>
            </li>
          </ul>
        </div>
      </aside>
    </div>
  </div>

  <div class="modal fade progress-modal" id="requestProgressModal" tabindex="-1" aria-labelledby="requestProgressTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title" id="requestProgressTitle">Request Progress</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="requestProgressContent" aria-live="polite">
          <p class="text-muted mb-0">Select a request to view its progress.</p>
        </div>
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

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function showSection(id){
      document.querySelectorAll('.section').forEach(sec=>{
        sec.style.display='none';
        sec.classList.remove('active');
      });
      const section = document.getElementById(id);
      if (!section) return;
      section.style.display='block';
      section.classList.add('active');
      document.getElementById('dashboardHeader').hidden = id !== 'home';
      document.querySelectorAll('.sidebar ul li a[onclick]').forEach(link=>{
        link.classList.toggle('active', link.getAttribute('onclick') === `showSection('${id}')`);
      });
      if (id === 'notifications') loadNotifications();
    }

    const notificationCount = document.getElementById('notificationCount');
    const headerNotificationCount = document.getElementById('headerNotificationCount');
    const notificationList = document.getElementById('notificationList');
    const notificationLoadError = document.getElementById('notificationLoadError');
    const markAllNotificationsRead = document.getElementById('markAllNotificationsRead');
    const notificationsCsrfToken = <?php echo json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const requestProgressModal = document.getElementById('requestProgressModal');
    const requestProgressContent = document.getElementById('requestProgressContent');
    const requestProgressBootstrapModal = bootstrap.Modal.getOrCreateInstance(requestProgressModal);
    let requestProgressLoadId = 0;

    const progressSteps = [
      { label: 'Request Submitted', action: null, icon: 'fa-paper-plane' },
      { label: 'Request Approved', action: 'Approved', icon: 'fa-clipboard-check' },
      { label: 'Ready for Pickup', action: 'Ready for Pickup', icon: 'fa-box' },
      { label: 'Document Released', action: 'Released', icon: 'fa-handshake' }
    ];
    const progressCompletedCounts = {
      Pending: 1,
      Approved: 2,
      'Ready for Pickup': 3,
      Released: 4
    };
    const progressStatusClasses = {
      Pending: 'progress-status-pending',
      Approved: 'progress-status-approved',
      'Ready for Pickup': 'progress-status-ready',
      Released: 'progress-status-released',
      Declined: 'progress-status-declined',
      Voided: 'progress-status-voided'
    };

    function formatProgressTimestamp(value) {
      if (!value) return '';
      const timestamp = new Date(String(value).replace(' ', 'T'));
      if (Number.isNaN(timestamp.getTime())) return String(value);
      return new Intl.DateTimeFormat(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit'
      }).format(timestamp);
    }

    function renderRequestProgress(data) {
      const request = data.request;
      const history = Array.isArray(data.history) ? data.history : [];
      const status = String(request.status || '');
      const terminal = status === 'Declined' || status === 'Voided';
      const eventsByAction = new Map();
      history.forEach(event => {
        const action = String(event.action || '');
        if (!eventsByAction.has(action)) eventsByAction.set(action, []);
        eventsByAction.get(action).push(event);
      });

      requestProgressContent.replaceChildren();
      requestProgressContent.classList.remove('is-loading');

      const heading = document.createElement('header');
      heading.className = 'progress-request-heading';
      const requestIdentity = document.createElement('div');
      requestIdentity.className = 'min-w-0';
      const documentName = document.createElement('h3');
      documentName.textContent = String(request.document_type || 'Document request');
      const requestId = document.createElement('div');
      requestId.className = 'progress-request-id';
      requestId.textContent = `Request #${request.id}`;
      requestIdentity.append(documentName, requestId);

      const statusBadge = document.createElement('span');
      statusBadge.className = `progress-status-badge ${progressStatusClasses[status] || 'progress-status-unknown'}`;
      statusBadge.textContent = status || 'Status unavailable';
      heading.append(requestIdentity, statusBadge);
      requestProgressContent.appendChild(heading);

      const tracker = document.createElement('ol');
      tracker.className = 'request-progress-tracker';

      if (terminal) {
        const submitted = document.createElement('li');
        submitted.className = 'request-progress-step completed';
        const submittedIcon = document.createElement('span');
        submittedIcon.className = 'request-progress-icon';
        const checkIcon = document.createElement('i');
        checkIcon.className = 'fa-solid fa-check';
        checkIcon.setAttribute('aria-hidden', 'true');
        submittedIcon.appendChild(checkIcon);
        const submittedCopy = document.createElement('div');
        submittedCopy.className = 'request-progress-copy';
        const submittedTitle = document.createElement('h4');
        submittedTitle.textContent = 'Request Submitted';
        const submittedDate = document.createElement('p');
        submittedDate.textContent = formatProgressTimestamp(request.request_date);
        submittedCopy.append(submittedTitle, submittedDate);
        submitted.append(submittedIcon, submittedCopy);
        tracker.appendChild(submitted);
        requestProgressContent.appendChild(tracker);

        const terminalEventList = eventsByAction.get(status) || [];
        const terminalEvent = terminalEventList.length ? terminalEventList[terminalEventList.length - 1] : null;
        const terminalState = document.createElement('div');
        terminalState.className = 'request-progress-terminal';
        terminalState.setAttribute('role', 'status');
        const terminalIcon = document.createElement('i');
        terminalIcon.className = `fa-solid ${status === 'Declined' ? 'fa-circle-xmark' : 'fa-ban'}`;
        terminalIcon.setAttribute('aria-hidden', 'true');
        const terminalCopy = document.createElement('div');
        const terminalTitle = document.createElement('strong');
        terminalTitle.textContent = `Request ${status.toLowerCase()}`;
        const terminalReason = document.createElement('p');
        const requestReason = status === 'Declined' ? request.decline_reason : request.void_reason;
        const reason = terminalEvent && terminalEvent.reason
          ? String(terminalEvent.reason)
          : String(requestReason || '');
        terminalReason.textContent = reason || 'This request will not continue through the pickup and release process.';
        terminalCopy.append(terminalTitle, terminalReason);
        if (terminalEvent && terminalEvent.action_date) {
          const terminalDate = document.createElement('p');
          terminalDate.className = 'mt-2';
          terminalDate.textContent = formatProgressTimestamp(terminalEvent.action_date);
          terminalCopy.appendChild(terminalDate);
        }
        terminalState.append(terminalIcon, terminalCopy);
        requestProgressContent.appendChild(terminalState);
        return;
      }

      const completedCount = progressCompletedCounts[status] || 0;
      progressSteps.forEach((step, index) => {
        const isCompleted = index < completedCount;
        const isCurrentReady = status === 'Ready for Pickup' && index === 2;
        const isActive = isCurrentReady || (status !== 'Pending' && index === completedCount);
        const state = `${isCompleted ? 'completed' : 'pending'}${isActive ? ' active' : ''}`;
        const item = document.createElement('li');
        item.className = `request-progress-step ${state}`;
        const iconContainer = document.createElement('span');
        iconContainer.className = 'request-progress-icon';
        const icon = document.createElement('i');
        icon.className = `fa-solid ${isCompleted ? 'fa-check' : step.icon}`;
        icon.setAttribute('aria-hidden', 'true');
        iconContainer.appendChild(icon);

        const copy = document.createElement('div');
        copy.className = 'request-progress-copy';
        const title = document.createElement('h4');
        title.textContent = step.label;
        const detail = document.createElement('p');
        let timestamp = null;
        if (index === 0) {
          timestamp = request.request_date;
        } else {
          const matchingEvents = eventsByAction.get(step.action) || [];
          if (matchingEvents.length) timestamp = matchingEvents[0].action_date;
        }
        if (timestamp) {
          detail.textContent = formatProgressTimestamp(timestamp);
        } else if (state === 'completed') {
          detail.textContent = 'Completed';
        } else if (isActive) {
          detail.textContent = 'Next step';
        } else {
          detail.textContent = 'Pending';
        }
        copy.append(title, detail);
        item.append(iconContainer, copy);
        tracker.appendChild(item);
      });
      requestProgressContent.appendChild(tracker);
    }

    document.addEventListener('click', async event => {
      const progressButton = event.target.closest('.js-view-progress');
      if (!progressButton) return;

      const requestId = progressButton.dataset.requestId;
      if (!requestId || !/^[1-9]\d*$/.test(requestId)) return;
      const currentLoadId = ++requestProgressLoadId;
      requestProgressContent.classList.add('is-loading');
      requestProgressContent.replaceChildren();
      const loadingMessage = document.createElement('p');
      loadingMessage.className = 'text-muted mb-0';
      loadingMessage.textContent = 'Loading request progress...';
      requestProgressContent.appendChild(loadingMessage);
      requestProgressBootstrapModal.show();

      try {
        const response = await fetch(`studdashboard.php?progress_request_id=${encodeURIComponent(requestId)}`, {
          method: 'GET',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: { 'Accept': 'application/json' }
        });
        const data = await response.json();
        if (currentLoadId !== requestProgressLoadId) return;
        if (!response.ok) throw new Error(data.error || `Progress request failed (${response.status}).`);
        if (!data.request || !Array.isArray(data.history)) {
          throw new Error('The progress response was invalid. Please try again.');
        }
        renderRequestProgress(data);
      } catch (error) {
        if (currentLoadId !== requestProgressLoadId) return;
        console.error('Unable to load request progress:', error);
        requestProgressContent.classList.remove('is-loading');
        requestProgressContent.replaceChildren();
        const errorMessage = document.createElement('p');
        errorMessage.className = 'alert alert-warning request-progress-error';
        errorMessage.setAttribute('role', 'alert');
        errorMessage.textContent = error.message || 'Progress details are temporarily unavailable. Please try again.';
        requestProgressContent.appendChild(errorMessage);
      }
    });
    requestProgressModal.addEventListener('hidden.bs.modal', () => {
      requestProgressLoadId++;
    });

    function renderNotifications(notifications) {
      notificationList.replaceChildren();
      if (notifications.length === 0) {
        const emptyMessage = document.createElement('p');
        emptyMessage.className = 'text-muted';
        emptyMessage.textContent = 'You have no notifications yet.';
        notificationList.appendChild(emptyMessage);
        return;
      }

      notifications.forEach(notification => {
        const item = document.createElement('article');
        item.className = `notification-item${notification.is_read ? '' : ' unread'}`;

        const heading = document.createElement('div');
        heading.className = 'd-flex justify-content-between align-items-start gap-3';

        const title = document.createElement('h5');
        title.className = 'mb-0';
        title.textContent = notification.title;

        const readStatus = document.createElement('span');
        readStatus.className = `badge ${notification.is_read ? 'bg-secondary' : 'bg-primary'}`;
        readStatus.textContent = notification.is_read ? 'Read' : 'Unread';
        heading.append(title, readStatus);

        const message = document.createElement('p');
        message.textContent = notification.message;

        const createdAt = document.createElement('small');
        createdAt.className = 'text-muted';
        createdAt.textContent = notification.display_time;

        item.append(heading, message, createdAt);
        notificationList.appendChild(item);
      });
    }

    async function loadNotifications() {
      try {
        const response = await fetch('student_notifications.php', {
          method: 'GET',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: { 'Accept': 'application/json' }
        });
        if (!response.ok) throw new Error(`Notification request failed (${response.status}).`);
        const data = await response.json();
        if (!Array.isArray(data.notifications)) throw new Error('Notification response is invalid.');

        const unreadCount = Number(data.unread_count) || 0;
        const unreadLabel = unreadCount > 99 ? '99+' : String(unreadCount);
        notificationCount.textContent = unreadLabel;
        headerNotificationCount.textContent = unreadLabel;
        notificationCount.classList.toggle('d-none', unreadCount === 0);
        headerNotificationCount.classList.toggle('d-none', unreadCount === 0);
        markAllNotificationsRead.disabled = unreadCount === 0;
        notificationLoadError.classList.add('d-none');

        if (document.getElementById('notifications').style.display === 'block') {
          renderNotifications(data.notifications);
        }
      } catch (error) {
        console.error('Unable to refresh student notifications:', error);
        if (document.getElementById('notifications').style.display === 'block') {
          notificationLoadError.classList.remove('d-none');
        }
      }
    }

    markAllNotificationsRead.addEventListener('click', async function() {
      markAllNotificationsRead.disabled = true;
      const formData = new FormData();
      formData.append('action', 'mark_all_read');
      formData.append('csrf_token', notificationsCsrfToken);

      try {
        const response = await fetch('student_notifications.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: formData,
          headers: { 'Accept': 'application/json' }
        });
        if (!response.ok) throw new Error(`Mark-as-read request failed (${response.status}).`);
        const data = await response.json();
        const unreadCount = Number(data.unread_count) || 0;
        notificationCount.textContent = String(unreadCount);
        headerNotificationCount.textContent = String(unreadCount);
        notificationCount.classList.add('d-none');
        headerNotificationCount.classList.add('d-none');
        renderNotifications(data.notifications);
        notificationLoadError.classList.add('d-none');
      } catch (error) {
        console.error('Unable to mark student notifications as read:', error);
        notificationLoadError.classList.remove('d-none');
      } finally {
        markAllNotificationsRead.disabled = false;
      }
    });

    loadNotifications();
    window.setInterval(loadNotifications, 30000);

    let datePicker=document.getElementById("datePicker");
    let timeSlots=document.getElementById("timeSlots");
    let timeSelect=document.getElementById("timeSelect");
    let today=<?php echo json_encode(date('Y-m-d')); ?>;
    datePicker.setAttribute("min", today);

    datePicker.addEventListener("change", function() {
    let now = Date.now();
    timeSlots.style.display = "block";
    timeSelect.innerHTML = "";
    let slots = ["09:00 AM", "10:00 AM", "11:00 AM", "01:00 PM", "02:00 PM", "03:00 PM", "04:00 PM"];

    slots.forEach(time => {
        let opt = document.createElement("option");
        opt.value = time;
        opt.textContent = time;
        let [h, m] = time.split(":");
        let period = time.includes("PM") ? "PM" : "AM";
        let hour = parseInt(h);
        if (period === "PM" && hour !== 12) hour += 12;
        if (period === "AM" && hour === 12) hour = 0;
        let slotDate = Date.parse(`${this.value}T${String(hour).padStart(2, "0")}:${String(parseInt(m)).padStart(2, "0")}:00+08:00`);

        if (slotDate <= now) {
            opt.className = "past";
            opt.disabled = true;
        } else {
            opt.className = "available";
        }
        timeSelect.appendChild(opt);
    });
});

    if (new URLSearchParams(window.location.search).get("section") === "requestForm") {
      showSection("requestForm");
      if (datePicker.value) {
        datePicker.dispatchEvent(new Event("change"));
        timeSelect.value = <?php echo json_encode($formValues['selected_time'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
      }
    } else if (new URLSearchParams(window.location.search).get("section") === "profile") {
      showSection("profile");
    }

  </script>
</body>
</html>
