<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$page_title = 'Home';
$services = $conn->query('SELECT name, price, description FROM services WHERE is_active = 1 ORDER BY id');
require __DIR__ . '/includes/header.php';
?>

<div class="landing-hero">
    <h1>Professional Design Work, Delivered Online</h1>
    <p class="subtitle">Request a design, review a watermarked preview, pay only once you're happy, then download your final files.</p>
    <?php if (!is_logged_in()): ?>
        <p style="margin-top:22px;">
            <a class="btn" href="auth/register.php">Get Started</a>
            <a class="btn btn-secondary" href="auth/login.php">Log In</a>
        </p>
    <?php else: ?>
        <p style="margin-top:22px;">
            <?php if (current_user_role() === 'client'): ?>
                <a class="btn" href="client/dashboard.php">Go to My Dashboard</a>
            <?php elseif (current_user_role() === 'designer'): ?>
                <a class="btn" href="designer/dashboard.php">Go to My Jobs</a>
            <?php elseif (current_user_role() === 'admin'): ?>
                <a class="btn" href="admin/dashboard.php">Go to Admin Dashboard</a>
            <?php endif; ?>
        </p>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Our Services</h2>
    <div class="service-grid">
        <?php while ($s = $services->fetch_assoc()): ?>
            <div class="service-card">
                <h3><?= htmlspecialchars($s['name']) ?></h3>
                <div class="price">KSh <?= number_format($s['price'], 2) ?></div>
                <p class="muted"><?= htmlspecialchars($s['description']) ?></p>
            </div>
        <?php endwhile; ?>
    </div>
</div>

<div class="card">
    <h2>How It Works</h2>
    <ol>
        <li>Register an account and submit your design requirements.</li>
        <li>We automatically assign a suitable designer to your job.</li>
        <li>Review a watermarked preview — approve it or request a revision.</li>
        <li>Pay securely once you're happy with the design.</li>
        <li>Download your final, full-quality files.</li>
    </ol>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
