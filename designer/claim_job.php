<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('designer');

$designer_id = current_user_id();
$job_id = (int) ($_POST['job_id'] ?? 0);

if ($job_id <= 0) {
    header('Location: dashboard.php');
    exit;
}

// Verify the job is still pending and not assigned
$stmt = $conn->prepare('SELECT id, service_id FROM design_requests WHERE id = ? AND status = ? AND designer_id IS NULL');
$status = 'pending_assignment';
$stmt->bind_param('is', $job_id, $status);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$job) {
    header('Location: dashboard.php?error=already_assigned');
    exit;
}

// Claim only if the request is still unassigned.
$stmt = $conn->prepare("UPDATE design_requests SET designer_id = ?, status = 'assigned' WHERE id = ? AND status = 'pending_assignment' AND designer_id IS NULL");
$stmt->bind_param('ii', $designer_id, $job_id);
$stmt->execute();
$claimed = $stmt->affected_rows === 1;
$stmt->close();

if (!$claimed) {
    header('Location: dashboard.php?error=already_assigned');
    exit;
}

header('Location: dashboard.php?success=claimed');
exit;
