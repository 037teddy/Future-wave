<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('client');

$client_id = current_user_id();

$stmt = $conn->prepare("
    SELECT dr.id, dr.status, dr.created_at, s.name AS service_name, s.price
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    WHERE dr.client_id = ?
    ORDER BY dr.created_at DESC
");
$stmt->bind_param('i', $client_id);
$stmt->execute();
$requests = $stmt->get_result();
$stmt->close();

$page_title = 'My Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <h2>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
    <p><a class="btn" href="submit_request.php">+ New Design Request</a></p>
</div>

<div class="card">
    <h3>My Requests</h3>
    <table>
        <tr>
            <th>ID</th><th>Service</th><th>Price</th><th>Status</th><th>Requested On</th><th>Action</th>
        </tr>
        <?php if ($requests->num_rows === 0): ?>
            <tr><td colspan="6" class="muted">You have no design requests yet.</td></tr>
        <?php endif; ?>
        <?php while ($r = $requests->fetch_assoc()): ?>
            <tr>
                <td>#<?= $r['id'] ?></td>
                <td><?= htmlspecialchars($r['service_name']) ?></td>
                <td>KSh <?= number_format($r['price'], 2) ?></td>
                <td><span class="badge badge-<?= htmlspecialchars($r['status']) ?>"><?= htmlspecialchars(status_label($r['status'])) ?></span></td>
                <td><?= htmlspecialchars($r['created_at']) ?></td>
                <td class="actions">
                    <a href="view_request.php?id=<?= $r['id'] ?>">View</a>
                    <?php if ($r['status'] === 'preview_ready'): ?>
                        <a href="review_preview.php?id=<?= $r['id'] ?>">Review Preview</a>
                    <?php endif; ?>
                    <?php if (in_array($r['status'], ['approved', 'payment_pending'])): ?>
                        <a href="pay.php?id=<?= $r['id'] ?>">Pay Now</a>
                    <?php endif; ?>
                    <?php if ($r['status'] === 'paid' || $r['status'] === 'completed'): ?>
                        <a href="../download/download.php?id=<?= $r['id'] ?>">Download</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
