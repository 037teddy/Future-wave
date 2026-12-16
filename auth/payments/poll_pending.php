<?php
/**
 * auth/payments/poll_pending.php
 * Re-checks this client's pending M-Pesa payments with Swift Wallet and confirms
 * any that completed (catches payments whose callback never arrived, e.g. on localhost).
 */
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
    SELECT p.id, p.request_id, p.checkout_request_id, p.external_reference,
           TIMESTAMPDIFF(SECOND, p.initiated_at, NOW()) AS age_seconds
    FROM payments p
    JOIN design_requests dr ON dr.id = p.request_id
    WHERE dr.client_id = ? AND p.method = 'mpesa' AND p.status = 'pending'
      AND (COALESCE(p.checkout_request_id, '') <> '' OR COALESCE(p.external_reference, '') <> '')
    ORDER BY p.id DESC LIMIT 20
");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$confirmed = 0;

foreach ($payments as $payment) {
    [$http_code, $txn, $status, $receipt, $livemode_ok] =
        swift_fetch_transaction($payment['checkout_request_id'], $payment['external_reference'], 10);

    if ($http_code === 200 && $status === 'completed' && $livemode_ok) {
        $ref = (string) ($receipt ?: $payment['checkout_request_id']);
        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare("UPDATE payments SET status = 'paid', paid_at = NOW(), transaction_reference = ?, failure_reason = NULL WHERE id = ? AND status = 'pending'");
            $stmt->bind_param('si', $ref, $payment['id']);
            $stmt->execute();
            $stmt->close();

            update_request_status($conn, $payment['request_id'], 'paid');
            $conn->commit();
            $confirmed++;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollback();
            error_log('[FWD-Pay] poll_pending commit error: ' . $e->getMessage());
        }
    } elseif (in_array($status, ['failed', 'cancelled'], true)) {
        $desc = trim((string) ($txn['result_desc'] ?? ''));
        if (swift_is_transient($desc) && (int) $payment['age_seconds'] < 180) {
            continue; // customer may still be entering the PIN
        }
        $reason = substr($desc !== '' ? $desc : 'M-Pesa payment was ' . $status . '.', 0, 255);
        $stmt = $conn->prepare("UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ? AND status = 'pending'");
        $stmt->bind_param('si', $reason, $payment['id']);
        $stmt->execute();
        $stmt->close();
    }
}

echo json_encode(['checked' => count($payments), 'confirmed' => $confirmed]);
