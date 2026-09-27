<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_role('client');

$client_id = current_user_id();
$request_id = (int) ($_POST['request_id'] ?? 0);

if ($request_id <= 0) {
    header('Location: ../../client/pay.php?id=' . $request_id . '&error=invalid_request');
    exit;
}

// Verify the request belongs to the client
$stmt = $conn->prepare("
    SELECT dr.id, dr.status, s.price
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    WHERE dr.id = ? AND dr.client_id = ?
");
$stmt->bind_param('ii', $request_id, $client_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    header('Location: ../../client/pay.php?id=' . $request_id . '&error=request_not_found');
    exit;
}

if (!in_array($request['status'], ['approved', 'payment_pending'])) {
    header('Location: ../../client/pay.php?id=' . $request_id . '&error=invalid_status');
    exit;
}

// Update request status to payment_pending
update_request_status($conn, $request_id, 'payment_pending');

// Create a manual payment record
$stmt = $conn->prepare("
    INSERT INTO payments (request_id, amount, method, status)
    VALUES (?, ?, 'manual', 'pending')
");
$stmt->bind_param('id', $request_id, $request['price']);
$stmt->execute();
$stmt->close();

header('Location: ../../client/pay.php?id=' . $request_id . '&success=manual_payment_submitted');
exit;
