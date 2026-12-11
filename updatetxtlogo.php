<?php
session_start();
require_once __DIR__ . '/db.php';

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: loginasstud.html');
    exit();
}

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$errorMessage = '';
$settingsResult = $conn->query('SELECT school_name, department_name, logo, department_logo FROM site_settings WHERE id = 1');
$settings = $settingsResult ? $settingsResult->fetch_assoc() : null;

if (!$settings) {
    http_response_code(500);
    error_log('Unable to load site settings for update form.');
    exit('Site settings are temporarily unavailable.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    $requestToken = $_POST['csrf_token'] ?? '';
    $schoolName = isset($_POST['school_name']) && is_string($_POST['school_name'])
        ? trim($_POST['school_name'])
        : '';
    $departmentName = isset($_POST['department_name']) && is_string($_POST['department_name'])
        ? trim($_POST['department_name'])
        : '';
    $uploadedPaths = [];

    if (
        !is_string($requestToken) ||
        !hash_equals($_SESSION['csrf_token'], $requestToken)
    ) {
        $errorMessage = 'The form could not be verified. Please reload the page and try again.';
    } elseif ($schoolName === '' || $departmentName === '') {
        $errorMessage = 'Please enter both the school name and department name.';
    } else {
        $newLogo = (string) $settings['logo'];
        $newDepartmentLogo = (string) ($settings['department_logo'] ?? '');
        $uploadFields = [
            'logo' => ['value' => &$newLogo, 'label' => 'School logo'],
            'department_logo' => ['value' => &$newDepartmentLogo, 'label' => 'Department logo'],
        ];
        $allowedMimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        foreach ($uploadFields as $field => &$uploadField) {
            if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $file = $_FILES[$field];
            if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['size'])) {
                $errorMessage = $uploadField['label'] . ' upload is invalid.';
                break;
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errorMessage = $uploadField['label'] . ' upload failed. Please try again.';
                break;
            }
            if ((int) $file['size'] > 5 * 1024 * 1024) {
                $errorMessage = $uploadField['label'] . ' must be 5 MB or smaller.';
                break;
            }

            $imageInfo = @getimagesize($file['tmp_name']);
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);
            if ($imageInfo === false || !isset($allowedMimeTypes[$mimeType])) {
                $errorMessage = $uploadField['label'] . ' must be a valid JPEG, PNG, GIF, or WebP image.';
                break;
            }

            $filename = bin2hex(random_bytes(16)) . '.' . $allowedMimeTypes[$mimeType];
            $destination = __DIR__ . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . $filename;
            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                $errorMessage = $uploadField['label'] . ' could not be saved. Please try again.';
                break;
            }

            $relativePath = 'img/' . $filename;
            $uploadField['value'] = $relativePath;
            $uploadedPaths[] = $destination;
        }
        unset($uploadField);

        if ($errorMessage === '') {
            try {
                $stmt = $conn->prepare(
                    'UPDATE site_settings
                     SET school_name = ?, department_name = ?, logo = ?, department_logo = ?
                     WHERE id = 1'
                );
                $stmt->bind_param('ssss', $schoolName, $departmentName, $newLogo, $newDepartmentLogo);
                $stmt->execute();
                $stmt->close();

                header('Location: admindashboard.php');
                exit();
            } catch (mysqli_sql_exception $e) {
                error_log('Unable to update site settings: ' . $e->getMessage());
                $errorMessage = 'Settings could not be saved. Please try again.';
            }
        }

        if ($errorMessage !== '') {
            foreach ($uploadedPaths as $uploadedPath) {
                if (is_file($uploadedPath)) {
                    unlink($uploadedPath);
                }
            }
        }
    }

    $settings['school_name'] = $schoolName;
    $settings['department_name'] = $departmentName;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Site Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --navy: #173b63;
            --navy-dark: #102b49;
            --page: #f2f5f8;
            --muted: #687586;
        }

        * {
            box-sizing: border-box;
        }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 24px;
            place-items: center;
            background: var(--page);
            color: #263445;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .update-card {
            width: min(100%, 540px);
            padding: clamp(24px, 5vw, 40px);
            border: 1px solid #e1e7ee;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 18px 48px rgba(26, 52, 80, .11);
        }

        .form-heading {
            margin-bottom: 28px;
            text-align: center;
        }

        .form-heading h1 {
            margin: 0 0 8px;
            color: var(--navy);
            font-size: 24px;
            font-weight: 700;
        }

        .form-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .form-label {
            color: #34465a;
            font-size: 14px;
            font-weight: 600;
        }

        .form-control {
            min-height: 46px;
            border-color: #d8e0e8;
            border-radius: 9px;
        }

        .form-control:focus {
            border-color: #6d91b5;
            box-shadow: 0 0 0 .2rem rgba(23, 59, 99, .12);
        }

        .form-text {
            color: var(--muted);
        }

        .btn-primary {
            min-height: 46px;
            border-color: var(--navy);
            border-radius: 9px;
            background: var(--navy);
            font-weight: 600;
        }

        .btn-primary:hover {
            border-color: var(--navy-dark);
            background: var(--navy-dark);
        }
    </style>
</head>
<body>
    <main class="update-card">
        <header class="form-heading">
            <h1>Update Site Settings</h1>
            <p>Manage the school and department names and logos.</p>
        </header>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" role="alert"><?php echo $escape($errorMessage); ?></div>
        <?php endif; ?>

        <form action="" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['csrf_token']); ?>">

            <div class="mb-3">
                <label for="schoolName" class="form-label">School name</label>
                <input id="schoolName" type="text" name="school_name" class="form-control" maxlength="255" value="<?php echo $escape($settings['school_name'] ?? ''); ?>" required>
            </div>

            <div class="mb-4">
                <label for="schoolLogo" class="form-label">School logo</label>
                <input id="schoolLogo" type="file" name="logo" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
                <div class="form-text">Optional. JPEG, PNG, GIF, or WebP; up to 5 MB.</div>
            </div>

            <div class="mb-3">
                <label for="departmentName" class="form-label">Department name</label>
                <input id="departmentName" type="text" name="department_name" class="form-control" maxlength="255" value="<?php echo $escape($settings['department_name'] ?? ''); ?>" required>
            </div>

            <div class="mb-4">
                <label for="departmentLogo" class="form-label">Department logo</label>
                <input id="departmentLogo" type="file" name="department_logo" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
                <div class="form-text">Optional. JPEG, PNG, GIF, or WebP; up to 5 MB.</div>
            </div>

            <button type="submit" name="update_settings" class="btn btn-primary w-100">Save changes</button>
            <a href="admindashboard.php" class="btn btn-link w-100 mt-2 text-decoration-none">Cancel and return to dashboard</a>
        </form>
    </main>
</body>
</html>
