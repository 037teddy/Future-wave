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

if (!is_request_paid($conn, $request_id)) {
    die('This request has not been paid for yet. The final file can only be uploaded after payment is confirmed.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['final_file']) || $_FILES['final_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please choose a valid file to upload.';
    } else {
        $ext = pathinfo($_FILES['final_file']['name'], PATHINFO_EXTENSION);
        $filename = "request{$request_id}_final." . $ext;
        $dest = __DIR__ . '/../uploads/final/' . $filename;
        $public_path = 'uploads/final/' . $filename;

        move_uploaded_file($_FILES['final_file']['tmp_name'], $dest);

        $stmt = $conn->prepare('INSERT INTO final_files (request_id, file_path) VALUES (?, ?)');
        $stmt->bind_param('is', $request_id, $public_path);
        $stmt->execute();
        $stmt->close();

        update_request_status($conn, $request_id, 'completed');
        header('Location: dashboard.php');
        exit;
    }
}

$page_title = 'Upload Final File';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

<div class="card" style="max-width:480px;">
    <h2>Upload Final Design - Request #<?= $request_id ?></h2>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="alert alert-success">Payment confirmed. You may now upload the final, unwatermarked design file.</div>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="request_id" value="<?= $request_id ?>">
        <div class="form-row">
            <label>Final Design File</label>
            <input type="file" name="final_file" required>
        </div>
        <button type="submit" class="btn">Upload Final File</button>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
