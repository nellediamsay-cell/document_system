<?php
$host = "localhost"; 
$user = "root";  
$pass = "";     
$db   = "dashboard_db"; 
try {
    $conn = new mysqli($host, $user, $pass, $db);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    exit("The database is temporarily unavailable. Please try again later.");
}
?>
