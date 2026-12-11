
<?php
require "db.php";


$email = "ja@gmail.com";


$newPassword = "ChangeThisAdmin123!";

$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "UPDATE admin SET password = ? WHERE email = ?"
);
$stmt->bind_param("ss", $hashedPassword, $email);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo "Admin password reset successfully.";
} else {
    echo "No password was changed. Check the email or current password hash.";
}

$stmt->close();
$conn->close();
?>
