<?php
/**
 * Shared header. Expects (optionally) $page_title to be set before including.
 * Must be included AFTER includes/auth.php has run (so session vars exist).
 */
if (!isset($page_title)) {
    $page_title = 'Future Wave Designs';
}

// Figure out the site root ("/future_wave" if installed in a subfolder, "" if at web root)
// so links and asset paths work regardless of where the app is deployed.
if (!function_exists('fw_base_path')) {
    function fw_base_path() {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $parts = explode('/', trim($script, '/'));
        array_pop($parts); // remove the filename itself

        // Only strip one more level if we're inside one of the app's known
        // subfolders (index.php at the app root has no such folder to strip).
        $known_subfolders = ['auth', 'client', 'designer', 'admin', 'download'];
        if (!empty($parts) && in_array(end($parts), $known_subfolders, true)) {
            array_pop($parts);
        }

        $base = '/' . implode('/', $parts);
        return rtrim($base, '/');
    }
}
$fw_base = fw_base_path();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($page_title) ?> - Future Wave Designs</title>
<link rel="stylesheet" href="<?= $fw_base ?>/assets/css/style.css">
</head>
<body>
<div class="topbar">
    <a class="brand" href="<?= $fw_base ?>/index.php">Future Wave Designs</a>
    <nav>
        <?php if (is_logged_in()): ?>
            <?php if (current_user_role() === 'client'): ?>
                <a href="<?= $fw_base ?>/client/dashboard.php">Dashboard</a>
                <a href="<?= $fw_base ?>/client/submit_request.php">New Request</a>
            <?php elseif (current_user_role() === 'designer'): ?>
                <a href="<?= $fw_base ?>/designer/dashboard.php">My Jobs</a>
            <?php elseif (current_user_role() === 'admin'): ?>
                <a href="<?= $fw_base ?>/admin/dashboard.php">Dashboard</a>
                <a href="<?= $fw_base ?>/admin/manage_users.php">Users</a>
                <a href="<?= $fw_base ?>/admin/manage_services.php">Services</a>
            <?php endif; ?>
            <span class="muted" style="margin-left:18px;">Hi, <?= htmlspecialchars($_SESSION['full_name'] ?? '') ?></span>
            <a class="logout" href="<?= $fw_base ?>/auth/logout.php">Log Out</a>
        <?php else: ?>
            <a href="<?= $fw_base ?>/auth/login.php">Log In</a>
            <a href="<?= $fw_base ?>/auth/register.php">Register</a>
        <?php endif; ?>
    </nav>
</div>
<div class="container">
