<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/swift_wallet.php';

header('Content-Type: application/json');

// Verify the signature over the exact raw body before trusting anything in it.
// X-SwiftWallet-Signature = lowercase hex HMAC-SHA256(raw body, webhook secret).
// Without this anyone could POST a fake "paid" callback and unlock the final files.
$raw      = (string) file_get_contents('php://input');
$received = strtolower(trim((string) ($_SERVER['HTTP_X_SWIFTWALLET_SIGNATURE'] ?? '')));
$expected = hash_hmac('sha256', $raw, (string) $swift_webhook_secret);
if ($swift_webhook_secret === '' || $received === '' || !hash_equals($expected, $received)) {
    error_log('[FWD-Pay] callback: rejected, bad or missing signature (delivery='
        . ($_SERVER['HTTP_X_SWIFTWALLET_DELIVERY'] ?? '-') . ')');
    http_response_code(401);
    echo json_encode(['error' => 'Invalid signature']);
    exit;
}

$payload = json_decode($raw, true) ?: [];

$result              = $payload['result'] ?? [];
$checkout_id         = $payload['checkout_request_id'] ?? null;
$external_reference  = $payload['external_reference'] ?? null;
$transaction_id      = $payload['transaction_id'] ?? null;
$status              = strtolower((string) ($payload['status'] ?? ''));
$success             = ($payload['success'] ?? false) === true;
$result_code         = isset($result['ResultCode']) ? (int) $result['ResultCode']
                        : (isset($payload['ResultCode']) ? (int) $payload['ResultCode'] : null);
$receipt             = $result['MpesaReceiptNumber'] ?? $payload['MpesaReceiptNumber'] ?? $transaction_id;
$failure_reason      = $result['ResultDesc'] ?? $payload['ResultDesc'] ?? 'Payment failed or was cancelled.';

$stmt = $conn->prepare('
    SELECT id, request_id, status AS payment_status
    FROM payments
    WHERE (? IS NOT NULL AND checkout_request_id = ?)
       OR (? IS NOT NULL AND external_reference = ?)
    ORDER BY id DESC LIMIT 1
');
$stmt->bind_param('ssss', $checkout_id, $checkout_id, $external_reference, $external_reference);
$stmt->execute();
$payment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$payment) {
    http_response_code(200);
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Payment reference not found']);
    exit;
}
if ($payment['payment_status'] === 'paid') {
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Already processed']);
    exit;
}

$paid = $result_code === 0 || ($success && $status === 'completed' && $receipt);

$conn->begin_transaction();
try {
    if ($paid) {
        $ref = $receipt ?: ($checkout_id ?: $transaction_id);
        $stmt = $conn->prepare("UPDATE payments SET status = 'paid', paid_at = NOW(), transaction_reference = ?, failure_reason = NULL WHERE id = ?");
        $stmt->bind_param('si', $ref, $payment['id']);
        $stmt->execute();
        $stmt->close();

        update_request_status($conn, $payment['request_id'], 'paid');
    } else {
        $reason_trunc = substr($failure_reason, 0, 255);
        $stmt = $conn->prepare("UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ? AND status = 'pending'");
        $stmt->bind_param('si', $reason_trunc, $payment['id']);
        $stmt->execute();
        $stmt->close();
    }
    $conn->commit();
} catch (Throwable $exception) {
    if ($conn->inTransaction()) $conn->rollback();
    error_log('Swift Wallet callback error: ' . $exception->getMessage());
}

http_response_code(200);
echo json_encode(['ResultCode' => 0, 'ResultDesc' => $paid ? 'Payment processed' : 'Payment failed']);