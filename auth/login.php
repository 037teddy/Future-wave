<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$error = '';
$flash_success = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_input = trim($_POST['login_input'] ?? '');
    $password = $_POST['password'] ?? '';

    // Allow login with either phone or email
    $stmt = $conn->prepare('SELECT id, full_name, email, role, password_hash, status, email_verified FROM users WHERE phone = ? OR email = ?');
    $stmt->bind_param('ss', $login_input, $login_input);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $error = 'Invalid phone number/email or password.';
    } elseif ($user['status'] !== 'active') {
        $error = 'This account has been deactivated. Contact the administrator.';
    } else {
        // Send OTP verification code on login
        require_once __DIR__ . '/../config/mailer.php';

        $otp = sprintf('%06d', random_int(0, 999999));
        $otp_hash = password_hash($otp, PASSWORD_DEFAULT);

        $stmt = $conn->prepare('UPDATE users SET otp_hash = ?, otp_expires = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?');
        $stmt->bind_param('si', $otp_hash, $user['id']);
        $stmt->execute();
        $stmt->close();

        $email_body = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e5ee; border-radius: 8px;">'
            . '<h2 style="color: #1b2a4a;">Login Verification Code</h2>'
            . '<p>Hello ' . htmlspecialchars($user['full_name']) . ',</p>'
            . '<p>A login request was made for your Future Wave Designs account. Enter the 6-digit verification code below to complete your login:</p>'
            . '<div style="background: #f4f6fb; padding: 16px; text-align: center; border-radius: 8px; margin: 20px 0;">'
            . '<span style="font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #ff7a3d;">' . $otp . '</span>'
            . '</div>'
            . '<p style="color: #667085; font-size: 14px;">This code will expire in 15 minutes. If you did not attempt to log in, please secure your account immediately.</p>'
            . '<hr style="border: none; border-top: 1px solid #e1e5ee; margin: 20px 0;">'
            . '<p style="color: #667085; font-size: 12px;">&copy; ' . date('Y') . ' Future Wave Designs. All rights reserved.</p>'
            . '</div>';

        send_app_email($user['email'], 'Future Wave Designs - Login Verification Code', $email_body);

        $_SESSION['pending_otp_user_id'] = (int) $user['id'];
        $_SESSION['pending_otp_email']   = $user['email'];
        $_SESSION['pending_otp_context'] = 'login';

        header('Location: otp_verify.php');
        exit;
    }
}

$page_title = 'Log In';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-layout">
    <section class="auth-panel">
    <h2>Log In</h2>

    <?php if ($flash_success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flash_success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-row">
            <label>Phone Number or Email</label>
            <input type="text" name="login_input" required placeholder="07XXXXXXXX or your@email.com">
        </div>
        <div class="form-row">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <label style="margin-bottom:0;">Password</label>
                <a href="forgot_password.php" style="font-size:0.85rem;">Forgot password?</a>
            </div>
            <input type="password" name="password" required style="margin-top:6px;">
        </div>
        <button type="submit" class="btn">Log In</button>
    </form>
    <p class="muted" style="margin-top:14px;">New user? <a href="register.php">Create an account</a></p>
    </section>
    <?php require __DIR__ . '/../includes/auth_slideshow.php'; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
