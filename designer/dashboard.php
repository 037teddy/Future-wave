<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('designer');

$message = '';
if (isset($_GET['success']) && $_GET['success'] === 'claimed') {
    $message = '<div class="alert alert-success">Job successfully claimed!</div>';
} elseif (isset($_GET['error'])) {
    if ($_GET['error'] === 'already_assigned') {
        $message = '<div class="alert alert-error">This job has already been assigned to another designer.</div>';
    } elseif ($_GET['error'] === 'specialization_mismatch') {
        $message = '<div class="alert alert-error">This job does not match your specialization.</div>';
    }
}

$designer_id = current_user_id();

// Get designer's specialization
$stmt = $conn->prepare('SELECT specialization FROM users WHERE id = ?');
$stmt->bind_param('i', $designer_id);
$stmt->execute();
$designer = $stmt->get_result()->fetch_assoc();
$stmt->close();

$specialization = $designer['specialization'] ?? '';

$stmt = $conn->prepare(" 
    SELECT dr.id, dr.designer_id, dr.status, dr.instructions, dr.preferred_colors, dr.created_at,
           s.name AS service_name, c.full_name AS client_name,
           d.full_name AS designer_name
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    JOIN users c ON c.id = dr.client_id
    LEFT JOIN users d ON d.id = dr.designer_id
    ORDER BY dr.created_at DESC
");
$stmt->execute();
$jobs = $stmt->get_result();
$stmt->close();

$page_title = 'Client Requests';
require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <h2>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
    <p class="muted">Specialization: <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $specialization))) ?></p>
    <?= $message ?>
</div>

<div class="card">
    <h3>All Client Requests</h3>
    <table>
        <tr>
            <th>ID</th><th>Client</th><th>Service</th><th>Assigned Designer</th><th>Status</th><th>Requirements</th><th>Action</th>
        </tr>
        <?php if ($jobs->num_rows === 0): ?>
            <tr><td colspan="7" class="muted">No client requests yet.</td></tr>
        <?php endif; ?>
        <?php while ($j = $jobs->fetch_assoc()): ?>
            <tr>
                <td>#<?= $j['id'] ?></td>
                <td><?= htmlspecialchars($j['client_name']) ?></td>
                <td><?= htmlspecialchars($j['service_name']) ?></td>
                <td><?= htmlspecialchars($j['designer_name'] ?? 'Unassigned') ?></td>
                <td><span class="badge badge-<?= htmlspecialchars($j['status']) ?>"><?= htmlspecialchars(status_label($j['status'])) ?></span></td>
                <td><?= htmlspecialchars(mb_strimwidth($j['instructions'], 0, 60, '...')) ?>
                    <?= $j['preferred_colors'] ? ' <span class="muted">(Colours: ' . htmlspecialchars($j['preferred_colors']) . ')</span>' : '' ?>
                </td>
                <td class="actions">
                    <?php if ($j['status'] === 'pending_assignment' && $j['designer_name'] === null): ?>
                        <form method="POST" action="claim_job.php" style="display:inline;">
                            <input type="hidden" name="job_id" value="<?= $j['id'] ?>">
                            <button type="submit" class="btn btn-small">Claim Job</button>
                        </form>
                    <?php elseif ((int) ($j['designer_id'] ?? 0) === $designer_id && in_array($j['status'], ['assigned', 'in_progress', 'revision_requested'])): ?>
                        <a href="upload_preview.php?id=<?= $j['id'] ?>">Upload Preview</a>
                    <?php elseif ((int) ($j['designer_id'] ?? 0) === $designer_id && $j['status'] === 'paid'): ?>
                        <a href="upload_final.php?id=<?= $j['id'] ?>">Upload Final File</a>
                    <?php else: ?>
                        <span class="muted">&mdash;</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
