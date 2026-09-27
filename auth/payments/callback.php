<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json');
$payload = json_decode(file_get_contents('php://input'), true) ?: [];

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