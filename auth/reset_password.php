<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user_id = (int) ($_SESSION['password_reset_user_id'] ?? 0);
if (!$user_id) {
    header('Location: forgot_password.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = 'Password must contain at least one uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = 'Password must contain at least one lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = 'Password must contain at least one number.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $error = 'Password must contain at least one special character.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $hash, $user_id);
        $stmt->execute();
        $stmt->close();

        unset($_SESSION['password_reset_user_id']);
        $_SESSION['flash_success'] = 'Password changed successfully! Please log in with your new password.';
        header('Location: login.php');
        exit;
    }
}

$page_title = 'Reset Password';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-layout">
    <section class="auth-panel">
        <h2>Set New Password</h2>
        <p class="muted">Please enter and confirm your new password.</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-row">
                <label for="password">New Password</label>
                <input type="password" id="password" name="password" required minlength="8"
                       pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}"
                       title="Must contain at least 8 characters, including uppercase, lowercase, number, and special character" autofocus>
                <small class="muted" style="display:block; margin-top:4px;">Minimum 8 characters with uppercase, lowercase, number, and symbol.</small>
            </div>
            <div class="form-row">
                <label for="confirm_password">Confirm New Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="8">
            </div>
            <button type="submit" class="btn">Update Password</button>
        </form>

        <p class="muted" style="margin-top:16px;"><a href="login.php">&laquo; Back to Log In</a></p>
    </section>
    <?php require __DIR__ . '/../includes/auth_slideshow.php'; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
