<?php
session_start();
include "db.php";

$result = $conn->query("SELECT * FROM requests WHERE status='Voided' ORDER BY request_date DESC");

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Voided Requests Archive</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light p-4">
  <div class="container">
    <h2 class="mb-4">Voided Requests History</h2>
    <a href="admindashboard.php" class="btn btn-primary mb-3">← Back to Dashboard</a>
    <table class="table table-bordered table-striped text-center">
      <thead class="table-dark">
        <tr>
          <th>#</th>
          <th>Student Name</th>
          <th>Document Type</th>
          <th>Date Requested</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>

        <?php
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $id       = $row['id'];
                $fullname = "{$row['firstname']} {$row['lastname']}";
                $document = $row['document_type'];
                $date     = $row['request_date'];
                $status   = $row['status'];

                echo "<tr>
                        <td>$id</td>
                        <td>$fullname</td>
                        <td>$document</td>
                        <td>$date</td>
                        <td><span class='badge bg-secondary'>$status</span></td>
                      </tr>";
            }
        } else {
            echo "<tr><td colspan='5'>No voided requests found.</td></tr>";
        }
        ?>
        
      </tbody>
    </table>
  </div>

</body>
</html>
