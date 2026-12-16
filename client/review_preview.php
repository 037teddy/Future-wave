<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('client');

$client_id  = current_user_id();
$request_id = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM design_requests WHERE id = ? AND client_id = ?");
$stmt->bind_param('ii', $request_id, $client_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    die('Request not found.');
}

$stmt = $conn->prepare('SELECT * FROM previews WHERE request_id = ? ORDER BY version DESC LIMIT 1');
$stmt->bind_param('i', $request_id);
$stmt->execute();
$preview = $stmt->get_result()->fetch_assoc();
$stmt->close();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $request['status'] === 'preview_ready') {
    $action = $_POST['action'] ?? '';

    if ($action === 'approve') {
        update_request_status($conn, $request_id, 'approved');
        header('Location: pay.php?id=' . $request_id);
        exit;

    } elseif ($action === 'request_revision') {
        $note = trim($_POST['note'] ?? '');
        if ($note === '') {
            $error = 'Please describe what changes you would like before submitting.';
        } else {
            $stmt = $conn->prepare('INSERT INTO revision_notes (request_id, preview_id, note) VALUES (?, ?, ?)');
            $stmt->bind_param('iis', $request_id, $preview['id'], $note);
            $stmt->execute();
            $stmt->close();

            update_request_status($conn, $request_id, 'revision_requested');
            header('Location: dashboard.php');
            exit;
        }
    }
}

$page_title = 'Review Preview';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="view_request.php?id=<?= $request_id ?>">&laquo; Back to Request</a></p>

<div class="card">
    <h2>Review Preview - Request #<?= $request_id ?></h2>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!$preview): ?>
        <p class="muted">No preview has been uploaded yet.</p>
    <?php elseif ($request['status'] !== 'preview_ready'): ?>
        <p class="muted">This request is not currently awaiting your review (status: <?= htmlspecialchars(status_label($request['status'])) ?>).</p>
    <?php else: ?>
        <div class="protected-preview"><img class="preview-img" src="../preview.php?id=<?= (int) $preview['id'] ?>" alt="Watermarked preview" draggable="false"></div>
        <p class="muted"><em>This is a watermarked preview. The full-quality file unlocks after payment.</em></p>

        <form method="POST" style="margin-bottom:20px;">
            <input type="hidden" name="request_id" value="<?= $request_id ?>">
            <button type="submit" name="action" value="approve" class="btn">Approve &amp; Proceed to Payment</button>
        </form>

        <form method="POST">
            <input type="hidden" name="request_id" value="<?= $request_id ?>">
            <div class="form-row">
                <label>Request a Revision</label>
                <textarea name="note" rows="4" placeholder="Describe the changes you'd like"></textarea>
            </div>
            <button type="submit" name="action" value="request_revision" class="btn btn-secondary">Submit Revision Request</button>
        </form>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
