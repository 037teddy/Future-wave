<?php
// Session bootstrap + role-based access helpers used across the system
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function current_user_id() {
    return $_SESSION['user_id'] ?? null;
}

function current_user_role() {
    return $_SESSION['role'] ?? null;
}

// Call at the top of any page that requires a specific role.
// Redirects to login (or blocks access) if the check fails.
function require_role($role) {
    if (!is_logged_in()) {
        header('Location: /auth/login.php');
        exit;
    }
    if (current_user_role() !== $role) {
        http_response_code(403);
        die('Access denied: this page is only available to ' . htmlspecialchars($role) . ' accounts.');
    }
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: /auth/login.php');
        exit;
    }
}
