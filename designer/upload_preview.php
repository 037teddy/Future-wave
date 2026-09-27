<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('designer');

$designer_id = current_user_id();
$request_id  = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$error = '';

$stmt = $conn->prepare('SELECT * FROM design_requests WHERE id = ? AND designer_id = ?');
$stmt->bind_param('ii', $request_id, $designer_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    die('Job not found or not assigned to you.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['preview_file']) || $_FILES['preview_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please choose a valid image file to upload.';
    } else {
        $allowed = ['image/png', 'image/jpeg', 'image/webp'];
        $mime = mime_content_type($_FILES['preview_file']['tmp_name']);

        if (!in_array($mime, $allowed)) {
            $error = 'Only PNG, JPEG, or WEBP files are allowed.';
        } else {
            $stmt = $conn->prepare('SELECT COALESCE(MAX(version), 0) + 1 AS next_version FROM previews WHERE request_id = ?');
            $stmt->bind_param('i', $request_id);
            $stmt->execute();
            $version = $stmt->get_result()->fetch_assoc()['next_version'];
            $stmt->close();

            $ext = pathinfo($_FILES['preview_file']['name'], PATHINFO_EXTENSION);
            $filename = "request{$request_id}_v{$version}." . $ext;
            $dest = __DIR__ . '/../uploads/previews/' . $filename;
            $public_path = 'uploads/previews/' . $filename;

            move_uploaded_file($_FILES['preview_file']['tmp_name'], $dest);

            $stmt = $conn->prepare('INSERT INTO previews (request_id, file_path, version) VALUES (?, ?, ?)');
            $stmt->bind_param('isi', $request_id, $public_path, $version);
            $stmt->execute();
            $stmt->close();

            update_request_status($conn, $request_id, 'preview_ready');
            header('Location: dashboard.php');
            exit;
        }
    }
}

$page_title = 'Upload Preview';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

<div class="card" style="max-width:520px;">
    <h2>Upload Watermarked Preview - Request #<?= $request_id ?></h2>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <p><strong>Client Instructions:</strong> <?= nl2br(htmlspecialchars($request['instructions'])) ?></p>
    <p><strong>Preferred Colours:</strong> <?= htmlspecialchars($request['preferred_colors'] ?: 'None specified') ?></p>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="request_id" value="<?= $request_id ?>">
        <div class="form-row">
            <label>Watermarked Preview Image</label>
            <input type="file" name="preview_file" accept="image/png,image/jpeg,image/webp" required>
        </div>
        <button type="submit" class="btn">Upload Preview</button>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
