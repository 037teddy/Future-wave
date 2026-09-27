<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/mailer.php';

if (!isset($_SESSION['pending_otp_user_id'], $_SESSION['pending_otp_email'], $_SESSION['pending_otp_context'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int) $_SESSION['pending_otp_user_id'];
$email   = $_SESSION['pending_otp_email'];
$context = $_SESSION['pending_otp_context'];
$message = null;
$error   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['otp'] ?? '');

    $stmt = $conn->prepare('SELECT id, full_name, role, email, status, otp_hash, otp_expires FROM users WHERE id = ?');
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !preg_match('/^\d{6}$/', $code) || empty($user['otp_hash']) || !password_verify($code, $user['otp_hash'])) {
        $error = 'Invalid 6-digit verification code. Please check and try again.';
    } elseif (empty($user['otp_expires']) || strtotime($user['otp_expires']) < time()) {
        $error = 'This verification code has expired. Please click "Resend Code" below.';
    } else {
        // Mark verified and clear OTP
        $stmt = $conn->prepare('UPDATE users SET email_verified = 1, otp_hash = NULL, otp_expires = NULL WHERE id = ?');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $stmt->close();

        unset($_SESSION['pending_otp_user_id'], $_SESSION['pending_otp_email'], $_SESSION['pending_otp_context'], $_SESSION['dev_last_otp']);

        if ($context === 'reset') {
            $_SESSION['password_reset_user_id'] = $user_id;
            header('Location: reset_password.php');
            exit;
        } elseif ($context === 'login' || $context === 'register') {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];

            switch ($user['role']) {
                case 'client':
                    header('Location: ../client/dashboard.php');
                    break;
                case 'designer':
                    header('Location: ../designer/dashboard.php');
                    break;
                case 'admin':
                    header('Location: ../admin/dashboard.php');
                    break;
                default:
                    header('Location: ../index.php');
                    break;
            }
            exit;
        } else {
            $_SESSION['flash_success'] = 'Account verified successfully. Please log in.';
            header('Location: login.php');
            exit;
        }
    }
}

if (isset($_GET['resend'])) {
    $otp = sprintf('%06d', random_int(0, 999999));
    $otp_hash = password_hash($otp, PASSWORD_DEFAULT);

    $stmt = $conn->prepare('UPDATE users SET otp_hash = ?, otp_expires = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?');
    $stmt->bind_param('si', $otp_hash, $user_id);
    $stmt->execute();
    $stmt->close();

    $email_body = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e5ee; border-radius: 8px;">'
        . '<h2 style="color: #1b2a4a;">Your Verification Code</h2>'
        . '<p>Here is your new 6-digit verification code:</p>'
        . '<div style="background: #f4f6fb; padding: 16px; text-align: center; border-radius: 8px; margin: 20px 0;">'
        . '<span style="font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #ff7a3d;">' . $otp . '</span>'
        . '</div>'
        . '<p style="color: #667085; font-size: 14px;">This code will expire in 15 minutes.</p>'
        . '<hr style="border: none; border-top: 1px solid #e1e5ee; margin: 20px 0;">'
        . '<p style="color: #667085; font-size: 12px;">&copy; ' . date('Y') . ' Future Wave Designs. All rights reserved.</p>'
        . '</div>';

    $sent = send_app_email($email, 'Future Wave Designs - Verification Code', $email_body);
    $message = $sent ? 'A new verification code has been sent to your email.' : 'Unable to send email. Please check server configuration.';
}

$masked = preg_replace('/(^.).+(@.*$)/', '$1***$2', $email);
$page_title = 'Verify Email';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-layout">
    <section class="auth-panel">
        <h2>Enter Verification Code</h2>
        <p class="muted">A 6-digit code has been sent to <strong><?= htmlspecialchars($masked) ?></strong>.</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if (!empty($_SESSION['dev_last_otp'])): ?>
            <div class="alert alert-info" style="font-size:0.9rem; border-left:4px solid var(--accent);">
                <strong>Test Notice (SMTP offline):</strong> Your verification code is <strong style="font-size:1.15rem; color:var(--accent-dark);"><?= htmlspecialchars($_SESSION['dev_last_otp']) ?></strong>.
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-row" style="text-align:center;">
                <label for="otp">Verification Code</label>
                <input type="text" id="otp" name="otp" class="otp-input" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" autofocus required placeholder="000000">
            </div>
            <button type="submit" class="btn" style="width:100%; max-width:320px; margin: 0 auto; display:block;">Verify Code</button>
        </form>

        <div style="margin-top:20px; text-align:center;">
            <p><a href="otp_verify.php?resend=1">Resend Code</a></p>
            <p><a href="login.php" class="muted">&laquo; Back to Log In</a></p>
        </div>
    </section>
    <?php require __DIR__ . '/../includes/auth_slideshow.php'; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
