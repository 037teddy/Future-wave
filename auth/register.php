<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$success = false;
$role = 'client';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';
    $role      = trim($_POST['role'] ?? '');

    // Basic required fields validation
    if ($full_name === '' || $email === '' || $phone === '' || $password === '') {
        $errors[] = 'All fields are required.';
    }

    // Email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Phone number validation (10 digits)
    if (!preg_match('/^07\d{8}$/', $phone)) {
        $errors[] = 'Phone number must be 10 digits starting with 07 (e.g., 0712345678).';
    }

    // Role validation
    if (!in_array($role, ['client', 'designer'], true)) {
        $errors[] = 'Invalid role selected.';
    }

    // Password validation
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    // Strong password validation
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special character.';
    }

    // Check for existing accounts
    if (empty($errors)) {
        $stmt = $conn->prepare('SELECT id FROM users WHERE phone = ? OR email = ?');
        $stmt->bind_param('ss', $phone, $email);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            $errors[] = 'An account with this phone number or email already exists.';
        }
        $stmt->close();
    }

    // Create account directly
    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $verified = 1;

        $stmt = $conn->prepare('INSERT INTO users (role, full_name, email, phone, password_hash, email_verified) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssssi', $role, $full_name, $email, $phone, $hash, $verified);

        if ($stmt->execute()) {
            $stmt->close();
            $_SESSION['flash_success'] = 'Registration successful! Please log in with your credentials.';
            header('Location: login.php');
            exit;
        } else {
            $errors[] = 'Registration failed. Please try again.';
            $stmt->close();
        }
    }
}

$page_title = 'Register';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-layout">
    <section class="auth-panel">
    <h2>Create an Account</h2>

    <?php if ($success): ?>
        <div class="alert alert-success">Registration successful. <a href="login.php">Log in here</a>.</div>
    <?php else: ?>
        <?php foreach ($errors as $e): ?>
            <div class="alert alert-error"><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>

        <form method="POST">
            <div class="form-row">
                <label>I want to register as:</label>
                <div class="role-selection">
                    <label class="radio-option">
                        <input type="radio" name="role" value="client" <?= $role === 'client' ? 'checked' : '' ?>>
                        <span>Client</span>
                    </label>
                    <label class="radio-option">
                        <input type="radio" name="role" value="designer" <?= $role === 'designer' ? 'checked' : '' ?>>
                        <span>Designer</span>
                    </label>
                </div>
            </div>
            <div class="form-row">
                <label>Full Name</label>
                <input type="text" name="full_name" required>
            </div>
            <div class="form-row">
                <label>Email Address</label>
                <input type="email" name="email" required placeholder="your@email.com">
            </div>
            <div class="form-row">
                <label>Phone Number</label>
                <input type="text" name="phone" required placeholder="07XXXXXXXX" maxlength="10">
            </div>
            <div class="form-row">
                <label>Password</label>
                <input type="password" name="password" required minlength="8" 
                       pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}"
                       title="Must contain at least 8 characters, including uppercase, lowercase, number, and special character">
            </div>
            <div class="form-row">
                <label>Confirm Password</label>
                <input type="password" name="confirm_password" required minlength="8">
            </div>
            <button type="submit" class="btn">Register</button>
        </form>
        <p class="muted" style="margin-top:14px;">Already have an account? <a href="login.php">Log in</a></p>
    <?php endif; ?>
    </section>
    <?php require __DIR__ . '/../includes/auth_slideshow.php'; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
