<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');

$totals = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM users WHERE role = 'client') AS total_clients,
        (SELECT COUNT(*) FROM users WHERE role = 'designer') AS total_designers,
        (SELECT COUNT(*) FROM design_requests) AS total_requests,
        (SELECT COUNT(*) FROM design_requests WHERE status = 'pending_assignment') AS unassigned,
        (SELECT COUNT(*) FROM payments WHERE status = 'paid') AS total_paid
")->fetch_assoc();

$recent = $conn->query("
    SELECT dr.id, dr.status, dr.created_at, s.name AS service_name,
           c.full_name AS client_name, d.full_name AS designer_name
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    JOIN users c ON c.id = dr.client_id
    LEFT JOIN users d ON d.id = dr.designer_id
    ORDER BY dr.created_at DESC
    LIMIT 20
");

$page_title = 'Admin Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <h2>Admin Dashboard</h2>
    <p><a class="btn btn-secondary" href="manage_users.php">Manage Users</a>
       <a class="btn btn-secondary" href="manage_services.php">Manage Services</a></p>
</div>

<div class="card">
    <h3>Overview</h3>
    <div class="service-grid">
        <div class="service-card"><div class="price"><?= $totals['total_clients'] ?></div><p class="muted">Total Clients</p></div>
        <div class="service-card"><div class="price"><?= $totals['total_designers'] ?></div><p class="muted">Total Designers</p></div>
        <div class="service-card"><div class="price"><?= $totals['total_requests'] ?></div><p class="muted">Design Requests</p></div>
        <div class="service-card"><div class="price"><?= $totals['unassigned'] ?></div><p class="muted">Unassigned Requests</p></div>
        <div class="service-card"><div class="price"><?= $totals['total_paid'] ?></div><p class="muted">Confirmed Payments</p></div>
    </div>
</div>

<div class="card">
    <h3>Recent Requests</h3>
    <table>
        <tr><th>ID</th><th>Client</th><th>Designer</th><th>Service</th><th>Status</th><th>Date</th></tr>
        <?php while ($r = $recent->fetch_assoc()): ?>
            <tr>
                <td>#<?= $r['id'] ?></td>
                <td><?= htmlspecialchars($r['client_name']) ?></td>
                <td><?= htmlspecialchars($r['designer_name'] ?? 'Unassigned') ?></td>
                <td><?= htmlspecialchars($r['service_name']) ?></td>
                <td><span class="badge badge-<?= htmlspecialchars($r['status']) ?>"><?= htmlspecialchars(status_label($r['status'])) ?></span></td>
                <td><?= htmlspecialchars($r['created_at']) ?></td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
