<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: loginasstud.html');
    exit();
}

$viewerIsAdmin = ($_SESSION['role'] ?? '') === 'admin';
$viewerIsStudent = ($_SESSION['role'] ?? '') === 'student' &&
    !empty($_SESSION['email']) &&
    filter_var($_SESSION['email'], FILTER_VALIDATE_EMAIL);
if (!$viewerIsAdmin && !$viewerIsStudent) {
    header('Location: loginasstud.html');
    exit();
}

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($id === false || $id === null) {
    if ($viewerIsStudent) {
        header('Location: studdashboard.php?section=home');
    } else {
        header('Location: admindashboard.php?section=manageRequests&msg=invalid_request');
    }
    exit();
}

$studentUserId = (int) $_SESSION['user_id'];
if ($viewerIsStudent) {
    $stmt = $conn->prepare('SELECT * FROM requests WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $studentUserId);
} else {
    $stmt = $conn->prepare('SELECT * FROM requests WHERE id = ?');
    $stmt->bind_param('i', $id);
}
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$request) {
    if ($viewerIsStudent) {
        header('Location: studdashboard.php?section=home');
    } else {
        header('Location: admindashboard.php?section=manageRequests&msg=request_not_found');
    }
    exit();
}

$historyStmt = $conn->prepare(
    'SELECT action, reason, action_date
     FROM request_history
     WHERE request_id = ?
     ORDER BY action_date DESC, id DESC'
);
$historyStmt->bind_param('i', $id);
$historyStmt->execute();
$history = $historyStmt->get_result();
$historyStmt->close();

$escape = static function ($value): string {
    return htmlspecialchars((string) ($value ?? 'N/A'), ENT_QUOTES, 'UTF-8');
};
$status = (string) $request['status'];
$csrfToken = $_SESSION['csrf_token'];
$dateToday = date('Y-m-d');
$backUrl = $viewerIsAdmin
    ? 'admindashboard.php?section=manageRequests'
    : 'studdashboard.php?section=home';
$backLabel = $viewerIsAdmin ? 'Back to Manage Requests' : 'Back to Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Request Details</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    body {
       min-height: 100vh; 
       background: #f2f5f8; 
       color: #263445; 
       font-family: "Segoe UI", Arial, sans-serif;
      }
    .details-card { 
      border: 1px solid #e1e7ee; 
      border-radius: 16px; 
      box-shadow: 0 12px 35px rgba(26, 52, 80, .08); 
    }
    .details-card h1 { 
      color: #173b63; 
      font-size: 24px; 
      font-weight: 700; 
    }
    .table th { 
      width: 30%;
      background: #f4f7fa; 
    }
    .action-group { 
      display: flex; 
      align-items: flex-end;
      flex-wrap: wrap; 
      gap: 10px; 
    }
    .action-group > form {
      display: flex;
      align-items: flex-end;
      flex-wrap: wrap;
      gap: 8px;
      margin: 0;
    }
    .action-group .btn {
      min-height: 38px;
      white-space: nowrap;
    }
    .action-group label {
      flex: 0 1 210px;
    }
    .action-group label .form-control,
    .action-group label .form-select {
      min-width: 0;
    }
    .reason-field { 
      flex: 1 1 250px;
      width: min(100%, 330px);
      min-width: 0;
      min-height: 38px;
    }
    @media (max-width: 576px) {
      .action-group > form {
        width: 100%;
      }
      .action-group label,
      .reason-field {
        flex: 1 1 100%;
        width: 100%;
      }
    }
  </style>
</head>

<body class="py-4">
  <main class="container">
    <div class="card details-card p-3 p-md-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <h1 class="mb-0">Request Details</h1>
        <a href="<?php echo $escape($backUrl); ?>" class="btn btn-outline-primary"><?php echo $escape($backLabel); ?></a>
      </div>

      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <tbody>
            <tr><th>Request ID</th><td><?php echo $escape($request['id']); ?></td></tr>
            <tr><th>Requester Type</th><td>Student</td></tr>
            <tr><th>Full Name</th><td><?php echo $escape(trim($request['firstname'] . ' ' . $request['lastname'])); ?></td></tr>
            <tr><th>Student ID</th><td><?php echo $escape($request['studentid']); ?></td></tr>
            <tr><th>Course / Year / Section</th><td><?php echo $escape($request['course']); ?></td></tr>
            <tr><th>Email</th><td><?php echo $escape($request['email']); ?></td></tr>
            <tr><th>Address</th><td><?php echo $escape($request['address']); ?></td></tr>
            <tr><th>Document Type</th><td><?php echo $escape($request['document_type']); ?></td></tr>
            <tr><th>Quantity</th><td><?php echo $escape($request['quantity']); ?></td></tr>
            <tr><th>Purpose</th><td><?php echo $escape($request['other_request']); ?></td></tr>
            <tr><th>Date Submitted</th><td><?php echo $escape($request['request_date']); ?></td></tr>
            <tr><th>Pickup Date</th><td><?php echo $escape($request['schedule_date']); ?></td></tr>
            <tr><th>Pickup Time</th><td><?php echo $escape($request['schedule_time']); ?></td></tr>
            <tr><th>Status</th><td><span class="badge text-bg-primary"><?php echo $escape($status); ?></span></td></tr>
            <?php if (!empty($request['decline_reason'])): ?>
              <tr><th>Decline Reason</th><td><?php echo nl2br($escape($request['decline_reason'])); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($request['void_reason'])): ?>
              <tr><th>Void Reason</th><td><?php echo nl2br($escape($request['void_reason'])); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($request['released_at'])): ?>
              <tr><th>Released At</th><td><?php echo $escape($request['released_at']); ?></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($viewerIsAdmin): ?>
      <div class="action-group my-3">
        <?php if ($status === 'Pending'): ?>
          <form action="update_request.php" method="POST" onsubmit="return confirm('Approve this document request?');">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo $escape($id); ?>">
            <input type="hidden" name="action" value="approve">
            <button type="submit" class="btn btn-success">Approve</button>
          </form>
          <form action="update_request.php" method="POST" class="d-flex flex-wrap gap-2 align-items-start" onsubmit="return confirmDecline(this);">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo $escape($id); ?>">
            <input type="hidden" name="action" value="decline">
            <input type="hidden" name="return_section" value="manageRequests">
            <textarea name="reason" class="form-control reason-field" maxlength="2000" placeholder="Required decline reason" required></textarea>
            <button type="submit" class="btn btn-danger">Decline</button>
          </form>
          <form action="update_request.php" method="POST" onsubmit="return confirm('Void this pending request?');">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo $escape($id); ?>">
            <input type="hidden" name="action" value="void">
            <button type="submit" class="btn btn-outline-danger">Void</button>
          </form>
        <?php elseif ($status === 'Approved' || $status === 'Ready for Pickup'): ?>
          <form action="update_request.php" method="POST" class="d-flex flex-wrap gap-2 align-items-end" onsubmit="return confirm('Save this new pickup schedule?');">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo $escape($id); ?>">
            <input type="hidden" name="action" value="reschedule">
            <label class="form-label mb-0">New pickup date
              <input type="date" name="schedule_date" class="form-control" min="<?php echo $escape($dateToday); ?>" value="<?php echo $escape($request['schedule_date']); ?>" required>
            </label>
            <label class="form-label mb-0">New pickup time
              <select name="schedule_time" class="form-select" required>
                <?php foreach (['09:00' => '09:00 AM', '10:00' => '10:00 AM', '11:00' => '11:00 AM', '13:00' => '01:00 PM', '14:00' => '02:00 PM', '15:00' => '03:00 PM', '16:00' => '04:00 PM'] as $timeValue => $timeLabel): ?>
                  <option value="<?php echo $escape($timeValue); ?>" <?php echo substr((string) $request['schedule_time'], 0, 5) === $timeValue ? 'selected' : ''; ?>><?php echo $escape($timeLabel); ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button type="submit" class="btn btn-outline-primary">Reschedule</button>
          </form>
          <?php if ($status === 'Approved'): ?>
            <form action="update_request.php" method="POST" class="ms-auto align-self-end" onsubmit="return confirm('Confirm that the hard-copy document is prepared and ready for pickup?');">
              <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
              <input type="hidden" name="id" value="<?php echo $escape($id); ?>">
              <input type="hidden" name="action" value="ready">
              <button type="submit" class="btn btn-success">Mark as Ready for Pickup</button>
            </form>
          <?php else: ?>
            <form action="update_request.php" method="POST" onsubmit="return confirm('Confirm the hard-copy document has actually been handed to the requester?');">
              <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
              <input type="hidden" name="id" value="<?php echo $escape($id); ?>">
              <input type="hidden" name="action" value="release">
              <button type="submit" class="btn btn-primary">Mark as Released</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <h2 class="h5 mt-4">Status History</h2>
      <div class="table-responsive">
        <table class="table table-bordered">
          <thead><tr><th>Action</th><th>Reason / Details</th><th>Date</th></tr></thead>
          <tbody>
            <?php if ($history->num_rows === 0): ?>
              <tr><td colspan="3">No status history available.</td></tr>
            <?php else: ?>
              <?php while ($historyEntry = $history->fetch_assoc()): ?>
                <tr>
                  <td><?php echo $escape($historyEntry['action']); ?></td>
                  <td><?php echo nl2br($escape($historyEntry['reason'])); ?></td>
                  <td><?php echo $escape($historyEntry['action_date']); ?></td>
                </tr>
              <?php endwhile; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

  <script>
    function confirmDecline(form) {
      return form.elements.reason.value.trim() !== '' &&
        window.confirm('Decline this request using the entered reason?');
    }
  </script>
</body>
</html>
