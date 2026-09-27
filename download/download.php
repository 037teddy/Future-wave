<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

$request_id = (int) ($_GET['id'] ?? 0);
$user_id    = current_user_id();
$role       = current_user_role();

// Only the owning client (or an admin) may download this file
$stmt = $conn->prepare('SELECT * FROM design_requests WHERE id = ?');
$stmt->bind_param('i', $request_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    die('Request not found.');
}

if ($role === 'client' && (int) $request['client_id'] !== $user_id) {
    http_response_code(403);
    die('You do not have permission to download this file.');
}
if (!in_array($role, ['client', 'admin'])) {
    http_response_code(403);
    die('You do not have permission to download this file.');
}

// The core gate: payment MUST be confirmed server-side before any file is served.
// This never trusts a client-supplied "I have paid" flag - it checks the payments table.
if (!is_request_paid($conn, $request_id)) {
    http_response_code(402);
    die('Payment has not been confirmed for this request yet. The final design is locked until payment clears.');
}

$stmt = $conn->prepare('SELECT * FROM final_files WHERE request_id = ? ORDER BY uploaded_at DESC LIMIT 1');
$stmt->bind_param('i', $request_id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    die('Payment is confirmed, but the designer has not uploaded the final file yet. Please check back shortly.');
}

$full_path = __DIR__ . '/../' . $file['file_path'];

if (!file_exists($full_path)) {
    die('File not found on server. Please contact support.');
}

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($full_path) . '"');
header('Content-Length: ' . filesize($full_path));
readfile($full_path);
exit;
