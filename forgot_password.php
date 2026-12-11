<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['password_reset_csrf']) || !is_string($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['password_reset_csrf'];
$message = '';
$messageType = 'info';
$isResetForm = isset($_GET['token']) || (($_POST['action'] ?? '') === 'reset_password');
$token = '';

if ($isResetForm) {
    $candidateToken = $_POST['token'] ?? $_GET['token'] ?? '';
    $token = is_string($candidateToken) && preg_match('/\A[a-f0-9]{64}\z/', $candidateToken)
        ? $candidateToken
        : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? '';
    if (
        !is_string($submittedCsrf) ||
        !hash_equals($csrfToken, $submittedCsrf)
    ) {
        http_response_code(400);
        $message = 'Your request could not be verified. Please refresh the page and try again.';
        $messageType = 'error';
    } elseif (($_POST['action'] ?? '') === 'request_reset') {
        $email = $_POST['email'] ?? '';
        $email = is_string($email) ? trim($email) : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Enter a valid email address.';
            $messageType = 'error';
        } else {
            try {
                $studentStmt = $conn->prepare(
                    'SELECT id, name, email FROM students WHERE email = ? LIMIT 1'
                );
                $studentStmt->bind_param('s', $email);
                $studentStmt->execute();
                $student = $studentStmt->get_result()->fetch_assoc();
                $studentStmt->close();

                if ($student) {
                    $studentId = (int) $student['id'];
                    $rateLimitStmt = $conn->prepare(
                        'SELECT id
                         FROM password_reset_tokens
                         WHERE student_id = ?
                           AND created_at > CURRENT_TIMESTAMP - INTERVAL 1 MINUTE
                         LIMIT 1'
                    );
                    $rateLimitStmt->bind_param('i', $studentId);
                    $rateLimitStmt->execute();
                    $rateLimited = $rateLimitStmt->get_result()->num_rows > 0;
                    $rateLimitStmt->close();

                    if (!$rateLimited) {
                        $plainToken = bin2hex(random_bytes(32));
                        $tokenHash = hash('sha256', $plainToken);

                        $deleteStmt = $conn->prepare(
                            'DELETE FROM password_reset_tokens WHERE student_id = ?'
                        );
                        $deleteStmt->bind_param('i', $studentId);
                        $deleteStmt->execute();
                        $deleteStmt->close();

                        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                            ->modify('+1 hour')
                            ->format('Y-m-d H:i:s');
                        $insertStmt = $conn->prepare(
                            'INSERT INTO password_reset_tokens (student_id, token_hash, expires_at)
                             VALUES (?, ?, ?)'
                        );
                        $insertStmt->bind_param('iss', $studentId, $tokenHash, $expiresAt);
                        $insertStmt->execute();
                        $insertStmt->close();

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
                            error_log('Password reset email was not sent because SMTP settings are incomplete or invalid.');
                            $removeTokenStmt = $conn->prepare(
                                'DELETE FROM password_reset_tokens WHERE student_id = ?'
                            );
                            $removeTokenStmt->bind_param('i', $studentId);
                            $removeTokenStmt->execute();
                            $removeTokenStmt->close();
                        } else {
                            $configuredBaseUrl = rtrim((string) getenv('APP_BASE_URL'), '/');
                            if ($configuredBaseUrl !== '') {
                                $baseUrl = $configuredBaseUrl;
                            } else {
                                $scheme = (
                                    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                                    (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
                                ) ? 'https' : 'http';
                                $serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';
                                $scriptDirectory = str_replace(
                                    '\\',
                                    '/',
                                    dirname($_SERVER['SCRIPT_NAME'] ?? '/forgot_password.php')
                                );
                                $baseUrl = $scheme . '://' . $serverName .
                                    ($scriptDirectory === '/' ? '' : $scriptDirectory);
                            }
                            $resetUrl = $baseUrl . '/forgot_password.php?token=' . rawurlencode($plainToken);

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
                                $mail->addAddress($student['email'], $student['name']);
                                $mail->isHTML(true);
                                $mail->Subject = 'Reset your student account password';
                                $safeName = htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8');
                                $safeResetUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
                                $mail->Body = sprintf(
                                    '<p>Hello %s,</p><p>Use the link below to reset your password. This link expires in one hour and can only be used once.</p><p><a href="%s">Reset your password</a></p><p>If you did not request a password reset, you can ignore this email.</p>',
                                    $safeName,
                                    $safeResetUrl
                                );
                                $mail->AltBody = "Hello {$student['name']},\n\nReset your password using this link (valid for one hour):\n{$resetUrl}\n\nIf you did not request a password reset, you can ignore this email.";
                                $mail->send();
                            } catch (Exception $e) {
                                error_log('Password reset email failed: ' . $mail->ErrorInfo);
                                $removeTokenStmt = $conn->prepare(
                                    'DELETE FROM password_reset_tokens WHERE student_id = ?'
                                );
                                $removeTokenStmt->bind_param('i', $studentId);
                                $removeTokenStmt->execute();
                                $removeTokenStmt->close();
                            }
                        }
                    }
                }

                $message = 'If an account exists for that email, a password reset link will be sent shortly.';
                $messageType = 'success';
            } catch (mysqli_sql_exception $e) {
                error_log('Unable to process student password reset request: ' . $e->getMessage());
                http_response_code(500);
                $message = 'Password reset is temporarily unavailable. Please try again later.';
                $messageType = 'error';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'reset_password') {
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($token === '') {
            $message = 'This reset link is invalid or has expired. Request a new one.';
            $messageType = 'error';
        } elseif (!is_string($newPassword) || strlen($newPassword) < 8) {
            $message = 'Your new password must be at least 8 characters.';
            $messageType = 'error';
        } elseif (!is_string($confirmPassword) || $newPassword !== $confirmPassword) {
            $message = 'The password confirmation does not match.';
            $messageType = 'error';
        } else {
            try {
                $tokenHash = hash('sha256', $token);
                $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $conn->begin_transaction();
                $transactionStarted = true;

                $tokenStmt = $conn->prepare(
                    'SELECT student_id
                     FROM password_reset_tokens
                     WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP()
                     LIMIT 1
                     FOR UPDATE'
                );
                $tokenStmt->bind_param('s', $tokenHash);
                $tokenStmt->execute();
                $resetRecord = $tokenStmt->get_result()->fetch_assoc();
                $tokenStmt->close();

                if (!$resetRecord) {
                    $conn->rollback();
                    $message = 'This reset link is invalid or has expired. Request a new one.';
                    $messageType = 'error';
                } else {
                    $studentId = (int) $resetRecord['student_id'];
                    $updateStmt = $conn->prepare(
                        'UPDATE students SET password = ? WHERE id = ?'
                    );
                    $updateStmt->bind_param('si', $newPasswordHash, $studentId);
                    $updateStmt->execute();
                    if ($updateStmt->affected_rows !== 1) {
                        $updateStmt->close();
                        $conn->rollback();
                        $transactionStarted = false;
                        $message = 'This reset link is invalid or has expired. Request a new one.';
                        $messageType = 'error';
                    } else {
                        $updateStmt->close();

                        $deleteStmt = $conn->prepare(
                            'DELETE FROM password_reset_tokens WHERE student_id = ?'
                        );
                        $deleteStmt->bind_param('i', $studentId);
                        $deleteStmt->execute();
                        $deleteStmt->close();

                        $conn->commit();
                        $transactionStarted = false;
                        $isResetForm = false;
                        $token = '';
                        $message = 'Your password has been reset. You can now log in with your new password.';
                        $messageType = 'success';
                    }
                }
            } catch (mysqli_sql_exception $e) {
                if (!empty($transactionStarted)) {
                    $conn->rollback();
                }
                error_log('Unable to reset student password: ' . $e->getMessage());
                http_response_code(500);
                $message = 'Your password could not be reset right now. Please try again later.';
                $messageType = 'error';
            }
        }
    }
}

$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo $isResetForm ? 'Reset Password' : 'Forgot Password'; ?> | Student Account</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    * { box-sizing: border-box; }
    body {
      display: grid;
      min-height: 100vh;
      margin: 0;
      padding: 24px;
      place-items: center;
      background: linear-gradient(135deg, #eef4ff, #f8faff);
      color: #202b3c;
      font-family: Arial, sans-serif;
    }
    .reset-card {
      width: min(100%, 440px);
      padding: 38px;
      border: 1px solid #e1e7f0;
      border-radius: 18px;
      background: #fff;
      box-shadow: 0 18px 50px rgba(30, 58, 110, 0.13);
    }
    .reset-icon {
      display: grid;
      width: 54px;
      height: 54px;
      margin: 0 auto 18px;
      place-items: center;
      border-radius: 16px;
      background: #eaf1ff;
      color: #1b58dd;
      font-size: 22px;
    }
    h1 { margin: 0 0 12px; text-align: center; font-size: 26px; }
    .intro { margin: 0 0 22px; color: #718096; font-size: 14px; line-height: 1.6; text-align: center; }
    label { display: block; margin: 16px 0 7px; font-size: 13px; font-weight: 600; }
    input {
      width: 100%;
      padding: 13px 14px;
      border: 1px solid #e1e7f0;
      border-radius: 9px;
      background: #f7f9fd;
      color: #202b3c;
      font-size: 14px;
    }
    input:focus { border-color: #1b58dd; outline: 3px solid rgba(27, 88, 221, 0.12); }
    button {
      width: 100%;
      margin-top: 20px;
      padding: 14px;
      border: 0;
      border-radius: 9px;
      background: linear-gradient(135deg, #1b58dd, #1243b5);
      color: #fff;
      font-size: 15px;
      font-weight: 600;
      cursor: pointer;
    }
    button:hover { background: #1243b5; }
    .message { margin: 0 0 18px; padding: 12px; border-radius: 9px; font-size: 13px; line-height: 1.5; }
    .message.success { border: 1px solid #b7e4c7; background: #effaf2; color: #176d42; }
    .message.error { border: 1px solid #f5c2c7; background: #fff0f1; color: #a42834; }
    .back-link { display: block; margin-top: 20px; color: #1b58dd; font-size: 13px; font-weight: 600; text-align: center; text-decoration: none; }
    .back-link:hover { text-decoration: underline; }
    @media (max-width: 480px) { .reset-card { padding: 30px 22px; } }
  </style>
</head>
<body>
  <main class="reset-card">
    <div class="reset-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
    <h1><?php echo $isResetForm ? 'Reset your password' : 'Forgot your password?'; ?></h1>
    <p class="intro">
      <?php if ($isResetForm): ?>
        Choose a new password for your student account.
      <?php else: ?>
        Enter the email address linked to your student account and we’ll send you a reset link.
      <?php endif; ?>
    </p>

    <?php if ($message !== ''): ?>
      <p class="message <?php echo $escape($messageType); ?>" role="<?php echo $messageType === 'error' ? 'alert' : 'status'; ?>">
        <?php echo $escape($message); ?>
      </p>
    <?php endif; ?>

    <?php if ($isResetForm): ?>
      <form method="post" action="forgot_password.php">
        <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="token" value="<?php echo $escape($token); ?>">
        <label for="newPassword">New password</label>
        <input id="newPassword" type="password" name="new_password" minlength="8" autocomplete="new-password" required>
        <label for="confirmPassword">Confirm new password</label>
        <input id="confirmPassword" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
        <button type="submit">Reset Password</button>
      </form>
    <?php elseif ($messageType !== 'success'): ?>
      <form method="post" action="forgot_password.php">
        <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
        <input type="hidden" name="action" value="request_reset">
        <label for="email">Email address</label>
        <input id="email" type="email" name="email" autocomplete="email" maxlength="100" required>
        <button type="submit">Send Reset Link</button>
      </form>
    <?php endif; ?>

    <a class="back-link" href="loginasstud.html"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to login</a>
  </main>
</body>
</html>
