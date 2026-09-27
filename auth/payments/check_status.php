<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/swift_wallet.php';

require_login();
header('Content-Type: application/json');

$request_id  = (int) ($_GET['request_id'] ?? 0);
$checkout_id = trim($_GET['checkout_request_id'] ?? '');
$user_id     = current_user_id();

// Build query and bind types dynamically so the type matches the column type exactly:
// request_id is INT  → bind type 'ii'
// checkout_request_id is VARCHAR → bind type 'is'
$by_request = $request_id > 0;
$stmt = $conn->prepare('
    SELECT p.*
    FROM payments p
    JOIN design_requests dr ON dr.id = p.request_id
    WHERE dr.client_id = ? AND (' . ($by_request ? 'p.request_id = ?' : 'p.checkout_request_id = ?') . ')
    ORDER BY p.id DESC LIMIT 1
');
$needle = $by_request ? $request_id : $checkout_id;
$stmt->bind_param($by_request ? 'ii' : 'is', $user_id, $needle);
$stmt->execute();
$payment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$payment) {
    echo json_encode(['status' => 'unknown', 'error' => 'Payment not found.']);
    exit;
}

if ($payment['status'] === 'paid') {
    echo json_encode(['status' => 'completed', 'request_id' => $payment['request_id'], 'receipt' => $payment['transaction_reference']]);
    exit;
}
if ($payment['status'] === 'failed') {
    echo json_encode(['status' => 'failed', 'error' => $payment['failure_reason']]);
    exit;
}

// Still pending locally - ask Swift Wallet directly for the latest status
if (!$swift_api_key || !$payment['checkout_request_id']) {
    echo json_encode(['status' => 'pending', 'request_id' => $payment['request_id']]);
    exit;
}

$url = $swift_transactions_url . '?checkout_request_id=' . urlencode($payment['checkout_request_id']);
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $swift_api_key, 'Accept: application/json'],
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
]);
$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$data           = json_decode($response ?: '', true);
$txn            = $data['data']['transaction'] ?? ($data['data'][0] ?? null);
$gateway_status = strtolower((string) ($txn['status'] ?? ''));
$receipt        = $txn['result']['MpesaReceiptNumber'] ?? $txn['mpesa_receipt'] ?? $txn['transaction_id'] ?? null;

if ($http_code === 200 && $gateway_status === 'completed') {
    $ref = $receipt ?: $payment['checkout_request_id'];
    try {
        $conn->begin_transaction();
        $stmt = $conn->prepare("UPDATE payments SET status = 'paid', paid_at = NOW(), transaction_reference = ? WHERE id = ? AND status = 'pending'");
        $stmt->bind_param('si', $ref, $payment['id']);
        $stmt->execute();
        $stmt->close();
        update_request_status($conn, $payment['request_id'], 'paid');
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollback();
        error_log('check_status commit error: ' . $e->getMessage());
    }
    echo json_encode(['status' => 'completed', 'request_id' => $payment['request_id'], 'receipt' => $receipt]);
    exit;
}

if (in_array($gateway_status, ['failed', 'cancelled'], true)) {
    $stmt = $conn->prepare("UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ? AND status = 'pending'");
    $stmt->bind_param('si', $gateway_status, $payment['id']);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['status' => 'failed', 'error' => 'M-Pesa payment was ' . $gateway_status . '.']);
    exit;
}

echo json_encode(['status' => 'pending', 'request_id' => $payment['request_id']]);