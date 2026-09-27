<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/mailer.php';

$message = null;
$error = null;
$email_input = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_input = trim($_POST['email'] ?? '');

    if (!filter_var($email_input, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $conn->prepare('SELECT id, full_name, email, status FROM users WHERE email = ?');
        $stmt->bind_param('s', $email_input);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && $user['status'] === 'active') {
            $otp = sprintf('%06d', random_int(0, 999999));
            $otp_hash = password_hash($otp, PASSWORD_DEFAULT);

            $stmt = $conn->prepare('UPDATE users SET otp_hash = ?, otp_expires = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?');
            $stmt->bind_param('si', $otp_hash, $user['id']);
            $stmt->execute();
            $stmt->close();

            $email_body = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e5ee; border-radius: 8px;">'
                . '<h2 style="color: #1b2a4a;">Password Reset Request</h2>'
                . '<p>Hello ' . htmlspecialchars($user['full_name']) . ',</p>'
                . '<p>We received a request to reset your Future Wave Designs account password. Use the code below to proceed:</p>'
                . '<div style="background: #f4f6fb; padding: 16px; text-align: center; border-radius: 8px; margin: 20px 0;">'
                . '<span style="font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #ff7a3d;">' . $otp . '</span>'
                . '</div>'
                . '<p style="color: #667085; font-size: 14px;">This code expires in 15 minutes. If you did not request a password reset, you can safely ignore this email.</p>'
                . '<hr style="border: none; border-top: 1px solid #e1e5ee; margin: 20px 0;">'
                . '<p style="color: #667085; font-size: 12px;">&copy; ' . date('Y') . ' Future Wave Designs. All rights reserved.</p>'
                . '</div>';

            $sent = send_app_email($user['email'], 'Future Wave Designs - Password Reset Code', $email_body);

            if ($sent) {
                $_SESSION['pending_otp_user_id'] = (int) $user['id'];
                $_SESSION['pending_otp_email']   = $user['email'];
                $_SESSION['pending_otp_context'] = 'reset';
                header('Location: otp_verify.php');
                exit;
            } else {
                $error = 'Failed to send reset email. Please check mail settings.';
            }
        } else {
            // Still show confirmation message to avoid user enumeration
            $message = 'If that email address is registered, a password reset code has been sent. Please check your inbox.';
        }
    }
}

$page_title = 'Forgot Password';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-layout">
    <section class="auth-panel">
        <h2>Forgot Password?</h2>
        <p class="muted">Enter your registered email address and we will send you a 6-digit verification code to reset your password.</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-row">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($email_input) ?>" required placeholder="your@email.com" autofocus>
            </div>
            <button type="submit" class="btn">Send Reset Code</button>
        </form>

        <p class="muted" style="margin-top:16px;">Remember your password? <a href="login.php">Log in</a></p>
    </section>
    <?php require __DIR__ . '/../includes/auth_slideshow.php'; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
