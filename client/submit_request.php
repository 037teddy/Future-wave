<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('client');

$client_id = current_user_id();
$errors = [];

$services = $conn->query('SELECT id, name, price FROM services WHERE is_active = 1');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $service_id   = (int) ($_POST['service_id'] ?? 0);
    $instructions = trim($_POST['instructions'] ?? '');
    $colors       = trim($_POST['preferred_colors'] ?? '');

    if ($service_id <= 0 || $instructions === '') {
        $errors[] = 'Please select a service and describe your requirements.';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare('
            INSERT INTO design_requests (client_id, service_id, instructions, preferred_colors, status)
            VALUES (?, ?, ?, ?, ?)
        ');
        $status = 'pending_assignment';
        $stmt->bind_param('iisss', $client_id, $service_id, $instructions, $colors, $status);
        $stmt->execute();
        $request_id = $stmt->insert_id;
        $stmt->close();

        // Removed automatic designer assignment - designers will now claim jobs from their dashboard

        header('Location: dashboard.php');
        exit;
    }
}

$page_title = 'New Design Request';
require __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width:560px;">
    <h2>Submit a Design Request</h2>
    <p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

    <?php foreach ($errors as $e): ?>
        <div class="alert alert-error"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>

    <form method="POST">
        <div class="form-row">
            <label>Service</label>
            <select name="service_id" required>
                <option value="">-- Select a service --</option>
                <?php while ($s = $services->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?> - KSh <?= number_format($s['price'], 2) ?></option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="form-row">
            <label>Design Requirements / Instructions</label>
            <textarea name="instructions" rows="5" required></textarea>
        </div>

        <div class="form-row">
            <label>Preferred Colours (optional)</label>
            <input type="text" name="preferred_colors" placeholder="e.g. Blue and white">
        </div>

        <button type="submit" class="btn">Submit Request</button>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
