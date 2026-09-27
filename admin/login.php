<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT id, full_name, role, password_hash, status FROM users WHERE phone = ? AND role = 'admin'");
    $stmt->bind_param('s', $phone);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        // Deliberately vague: don't reveal whether the phone number exists
        // or belongs to a non-admin account.
        $error = 'Invalid admin credentials.';
    } elseif ($user['status'] !== 'active') {
        $error = 'This admin account has been deactivated.';
    } else {
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role']      = $user['role'];

        header('Location: dashboard.php');
        exit;
    }
}

$page_title = 'Admin Login';
require __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width:400px; margin:0 auto;">
    <h2>Admin Login</h2>
    <p class="muted">This login is for system administrators only.</p>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-row">
            <label>Admin Phone Number</label>
            <input type="text" name="phone" required autofocus>
        </div>
        <div class="form-row">
            <label>Password</label>
            <input type="password" name="password" required>
        </div>
        <button type="submit" class="btn">Log In as Admin</button>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
