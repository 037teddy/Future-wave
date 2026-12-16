<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('client');

$client_id  = current_user_id();
$request_id = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare("
    SELECT dr.*, s.name AS service_name, s.price, u.full_name AS designer_name
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    LEFT JOIN users u ON u.id = dr.designer_id
    WHERE dr.id = ? AND dr.client_id = ?
");
$stmt->bind_param('ii', $request_id, $client_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    die('Request not found.');
}

$stmt = $conn->prepare('SELECT * FROM previews WHERE request_id = ? ORDER BY version DESC');
$stmt->bind_param('i', $request_id);
$stmt->execute();
$previews = $stmt->get_result();
$stmt->close();

$page_title = 'Request #' . $request['id'];
require __DIR__ . '/../includes/header.php';
?>

<p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

<div class="card">
    <h2>Request #<?= $request['id'] ?> - <?= htmlspecialchars($request['service_name']) ?></h2>
    <p><strong>Status:</strong> <span class="badge badge-<?= htmlspecialchars($request['status']) ?>"><?= htmlspecialchars(status_label($request['status'])) ?></span></p>
    <p><strong>Price:</strong> KSh <?= number_format($request['price'], 2) ?></p>
    <p><strong>Assigned Designer:</strong> <?= htmlspecialchars($request['designer_name'] ?? 'Not yet assigned') ?></p>
    <p><strong>Instructions:</strong> <?= nl2br(htmlspecialchars($request['instructions'])) ?></p>
    <p><strong>Preferred Colours:</strong> <?= htmlspecialchars($request['preferred_colors'] ?: 'None specified') ?></p>
</div>

<div class="card">
    <h3>Preview History</h3>
    <?php if ($previews->num_rows === 0): ?>
        <p class="muted">No previews uploaded yet.</p>
    <?php endif; ?>
    <?php while ($p = $previews->fetch_assoc()): ?>
        <div>
            <p class="muted">Version <?= $p['version'] ?> - uploaded <?= htmlspecialchars($p['uploaded_at']) ?></p>
            <div class="protected-preview"><img class="preview-img" src="../preview.php?id=<?= (int) $p['id'] ?>" alt="Preview v<?= $p['version'] ?>" draggable="false"></div>
        </div>
    <?php endwhile; ?>

    <?php if ($request['status'] === 'preview_ready'): ?>
        <p><a class="btn" href="review_preview.php?id=<?= $request['id'] ?>">Review Latest Preview &raquo;</a></p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
