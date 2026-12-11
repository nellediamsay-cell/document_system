
<?php
session_start();
require "db.php";

$redirectAuthError = static function (string $code): void {
    header('Location: loginasstud.html?auth_error=' . rawurlencode($code));
    exit();
};

if (isset($_POST['register'])) {

    $fullname   = trim($_POST['name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    $password   = $_POST['password'] ?? '';
    $confirm    = $_POST['confirm_password'] ?? '';

    if (
        $fullname === '' ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $student_id === '' ||
        $password === ''
    ) {
        $redirectAuthError('registration_incomplete');
    }

    // Student ID format: 25-1234
    if (!preg_match('/^[0-9]{2}-[0-9]{4}$/', $student_id)) {
        $redirectAuthError('invalid_student_id');
    }

    if ($password !== $confirm) {
        $redirectAuthError('password_mismatch');
    }

    if (strlen($password) < 8) {
        $redirectAuthError('password_too_short');
    }

    try {
    $check = $conn->prepare(
        "SELECT id FROM students WHERE email = ? LIMIT 1"
    );
    $check->bind_param("s", $email);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $check->close();
        $redirectAuthError('email_registered');
    }
    $check->close();

    $check = $conn->prepare(
        "SELECT id FROM students WHERE student_id = ? LIMIT 1"
    );
    $check->bind_param("s", $student_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $check->close();
        $redirectAuthError('student_id_registered');
    }
    $check->close();

    $check = $conn->prepare(
        "SELECT id FROM admin WHERE email = ? LIMIT 1"
    );
    $check->bind_param("s", $email);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $check->close();
        $redirectAuthError('email_reserved');
    }
    $check->close();

    $hashed = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        "INSERT INTO students (student_id, name, email, password)
         VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param(
        "ssss",
        $student_id,
        $fullname,
        $email,
        $hashed
    );

    if ($stmt->execute()) {
        $stmt->close();
        header("Location: loginasstud.html?registered=1");
        exit();
    }

    $stmt->close();
    $redirectAuthError('registration_failed');
    } catch (mysqli_sql_exception $e) {
        error_log('Unable to register student: ' . $e->getMessage());
        $redirectAuthError('registration_failed');
    }
}

if (isset($_POST['login'])) {

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $redirectAuthError('login_incomplete');
    }

    try {
    $stmt = $conn->prepare(
        "SELECT id, email, password
         FROM admin
         WHERE email = ?
         LIMIT 1"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $admin = $result->fetch_assoc();
    $stmt->close();

    if ($admin && password_verify($password, $admin['password'])) {

        $_SESSION = [];
        session_regenerate_id(true);

        $_SESSION['user_id'] = $admin['id'];
        $_SESSION['name']    = 'Admin';
        $_SESSION['role']    = 'admin';

        header("Location: admindashboard.php");
        exit();
    }

    $stmt = $conn->prepare(
        "SELECT id, student_id, name, email, password
         FROM students
         WHERE email = ?
         LIMIT 1"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $student = $result->fetch_assoc();
    $stmt->close();

    if ($student && password_verify($password, $student['password'])) {

        $_SESSION = [];
        session_regenerate_id(true);

        $_SESSION['user_id']    = $student['id'];
        $_SESSION['name']       = $student['name'];
        $_SESSION['email']      = $student['email'];
        $_SESSION['student_id'] = $student['student_id'];
        $_SESSION['role']       = 'student';

        header("Location: studdashboard.php");
        exit();
    }

    // Generic error message
    header("Location: loginasstud.html?error=invalid_login");
    exit();
    } catch (mysqli_sql_exception $e) {
        error_log('Unable to authenticate user: ' . $e->getMessage());
        $redirectAuthError('authentication_unavailable');
    }
}

header("Location: loginasstud.html");
exit();
?>
