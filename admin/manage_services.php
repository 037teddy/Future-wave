<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_price') {
    $service_id = (int) ($_POST['service_id'] ?? 0);
    $price      = (float) ($_POST['price'] ?? -1);

    if ($price < 0) {
        $errors[] = 'Price must be zero or greater.';
    } else {
        $stmt = $conn->prepare('UPDATE services SET price = ? WHERE id = ?');
        $stmt->bind_param('di', $price, $service_id);
        $stmt->execute();
        $stmt->close();
    }
}

if (isset($_GET['toggle_active'])) {
    $service_id = (int) $_GET['toggle_active'];
    $conn->query("UPDATE services SET is_active = 1 - is_active WHERE id = $service_id");
}

$services = $conn->query('SELECT * FROM services ORDER BY id');

$page_title = 'Manage Services';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

<div class="card">
    <h2>Manage Services</h2>

    <?php foreach ($errors as $e): ?>
        <div class="alert alert-error"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>

    <table>
        <tr><th>ID</th><th>Name</th><th>Price (KSh)</th><th>Active</th><th>Update Price</th><th>Action</th></tr>
        <?php while ($s = $services->fetch_assoc()): ?>
            <tr>
                <td><?= $s['id'] ?></td>
                <td><?= htmlspecialchars($s['name']) ?></td>
                <td><?= number_format($s['price'], 2) ?></td>
                <td><?= $s['is_active'] ? 'Yes' : 'No' ?></td>
                <td>
                    <form method="POST" style="display:flex; gap:8px; align-items:center; margin:0;">
                        <input type="hidden" name="action" value="update_price">
                        <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                        <input type="number" step="0.01" min="0" name="price" value="<?= $s['price'] ?>" style="max-width:110px;">
                        <button type="submit" class="btn btn-small">Save</button>
                    </form>
                </td>
                <td><a href="?toggle_active=<?= $s['id'] ?>">Toggle Active</a></td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
