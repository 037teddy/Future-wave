<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/swift_wallet.php';

require_login();
header('Content-Type: application/json');

$user_id = current_user_id();

if (!$swift_api_key) {
    echo json_encode(['checked' => 0, 'confirmed' => 0]);
    exit;
}

$stmt = $conn->prepare("
    SELECT p.id, p.request_id, p.checkout_request_id
    FROM payments p
    JOIN design_requests dr ON dr.id = p.request_id
    WHERE dr.client_id = ? AND p.method = 'mpesa' AND p.status = 'pending'
      AND p.checkout_request_id IS NOT NULL AND p.checkout_request_id <> ''
    ORDER BY p.id DESC LIMIT 20
");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$confirmed = 0;

foreach ($payments as $payment) {
    $url = $swift_transactions_url . '?checkout_request_id=' . urlencode($payment['checkout_request_id']);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $swift_api_key, 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data    = json_decode($response ?: '', true);
    $txn     = $data['data']['transaction'] ?? ($data['data'][0] ?? null);
    $status  = strtolower((string) ($txn['status'] ?? ''));
    $receipt = $txn['result']['MpesaReceiptNumber'] ?? $txn['mpesa_receipt'] ?? $txn['transaction_id'] ?? $payment['checkout_request_id'];

    if ($http_code === 200 && $status === 'completed') {
        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare("UPDATE payments SET status = 'paid', paid_at = NOW(), transaction_reference = ? WHERE id = ? AND status = 'pending'");
            $stmt->bind_param('si', $receipt, $payment['id']);
            $stmt->execute();
            $stmt->close();

            update_request_status($conn, $payment['request_id'], 'paid');
            $conn->commit();
            $confirmed++;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollback();
            error_log('poll_pending commit error: ' . $e->getMessage());
        }
    } elseif (in_array($status, ['failed', 'cancelled'], true)) {
        $stmt = $conn->prepare("UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ? AND status = 'pending'");
        $stmt->bind_param('si', $status, $payment['id']);
        $stmt->execute();
        $stmt->close();
    }
}

echo json_encode(['checked' => count($payments), 'confirmed' => $confirmed]);