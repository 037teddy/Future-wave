<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_designer') {
    $full_name      = trim($_POST['full_name'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $phone          = trim($_POST['phone'] ?? '');
    $password       = $_POST['password'] ?? '';
    $specialization = $_POST['specialization'] ?? 'both';

    if ($full_name === '' || $email === '' || $phone === '' || $password === '') {
        $errors[] = 'All fields are required to create a designer account.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $role = 'designer';
        $verified = 1;
        $stmt = $conn->prepare('INSERT INTO users (role, full_name, email, phone, password_hash, specialization, email_verified) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssssi', $role, $full_name, $email, $phone, $hash, $specialization, $verified);
        if (!$stmt->execute()) {
            $errors[] = 'Could not create designer account (phone number or email may already be in use).';
        }
        $stmt->close();
    }
}

if (isset($_GET['toggle_status'])) {
    $user_id = (int) $_GET['toggle_status'];
    $stmt = $conn->prepare("UPDATE users SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $stmt->close();
}

$users = $conn->query("SELECT id, role, full_name, email, phone, specialization, email_verified, status FROM users WHERE role IN ('client','designer') ORDER BY role, full_name");

$page_title = 'Manage Users';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

<?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= htmlspecialchars($e) ?></div>
<?php endforeach; ?>

<div class="card" style="max-width:520px;">
    <h3>Add Designer Account</h3>
    <form method="POST">
        <input type="hidden" name="action" value="add_designer">
        <div class="form-row">
            <label>Full Name</label>
            <input type="text" name="full_name" required>
        </div>
        <div class="form-row">
            <label>Email Address</label>
            <input type="email" name="email" required placeholder="designer@example.com">
        </div>
        <div class="form-row">
            <label>Phone Number</label>
            <input type="text" name="phone" required placeholder="07XXXXXXXX">
        </div>
        <div class="form-row">
            <label>Temporary Password</label>
            <input type="password" name="password" required>
        </div>
        <div class="form-row">
            <label>Specialization</label>
            <select name="specialization">
                <option value="logo">Logo Design</option>
                <option value="business_card">Business Card Design</option>
                <option value="both" selected>Both</option>
            </select>
        </div>
        <button type="submit" class="btn">Create Designer Account</button>
    </form>
</div>

<div class="card">
    <h3>All Users</h3>
    <table>
        <tr><th>ID</th><th>Role</th><th>Name</th><th>Email</th><th>Phone</th><th>Specialization</th><th>Verified</th><th>Status</th><th>Action</th></tr>
        <?php while ($u = $users->fetch_assoc()): ?>
            <tr>
                <td><?= $u['id'] ?></td>
                <td><?= htmlspecialchars($u['role']) ?></td>
                <td><?= htmlspecialchars($u['full_name']) ?></td>
                <td><?= htmlspecialchars($u['email'] ?? '-') ?></td>
                <td><?= htmlspecialchars($u['phone']) ?></td>
                <td><?= htmlspecialchars($u['specialization'] ?? '-') ?></td>
                <td><?= !empty($u['email_verified']) ? '<span style="color:var(--success);font-weight:600;">Yes</span>' : '<span style="color:var(--danger);">No</span>' ?></td>
                <td><span class="badge"><?= htmlspecialchars($u['status']) ?></span></td>
                <td><a href="?toggle_status=<?= $u['id'] ?>">Toggle Active/Inactive</a></td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
