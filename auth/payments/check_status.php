<?php
/**
 * auth/payments/check_status.php
 * Polls the local DB (and Swift Wallet while still pending) for a request's M-Pesa payment.
 *
 * GET ?request_id=4  (or ?checkout_request_id=ws_CO_...)
 * Returns JSON { status: 'pending'|'completed'|'failed'|'unknown', request_id?, receipt?, error? }
 */
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/swift_wallet.php';

require_login();
header('Content-Type: application/json');

$request_id  = (int) ($_GET['request_id'] ?? 0);
$checkout_id = trim($_GET['checkout_request_id'] ?? '');
$user_id     = current_user_id();

// Latest payment row for this request, ownership checked through design_requests.
$by_request = $request_id > 0;
$stmt = $conn->prepare('
    SELECT p.*, TIMESTAMPDIFF(SECOND, p.initiated_at, NOW()) AS age_seconds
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

// ── Already resolved locally ─────────────────────────────────────────────────
if ($payment['status'] === 'paid') {
    echo json_encode(['status' => 'completed', 'request_id' => $payment['request_id'], 'receipt' => $payment['transaction_reference']]);
    exit;
}

$age_seconds = (int) ($payment['age_seconds'] ?? 0);
$has_gw_ref  = $payment['checkout_request_id'] || $payment['external_reference'];

if ($payment['status'] === 'failed') {
    // A recent attempt that failed for a non-final reason may still complete
    // (customer enters the PIN late) — keep re-checking it with the gateway.
    $reason  = (string) $payment['failure_reason'];
    $recheck = $payment['method'] === 'mpesa' && $has_gw_ref && $age_seconds < 1800
        && (swift_is_transient($reason) || $reason === 'failed');
    if (!$recheck) {
        echo json_encode(['status' => 'failed', 'error' => $reason ?: 'Payment failed.']);
        exit;
    }
}

// ── Still pending → ask Swift Wallet ─────────────────────────────────────────
if (!$swift_api_key || $payment['method'] !== 'mpesa' || !$has_gw_ref) {
    echo json_encode(['status' => 'pending', 'request_id' => $payment['request_id']]);
    exit;
}

[$http_code, $txn, $gateway_status, $receipt, $livemode_ok] =
    swift_fetch_transaction($payment['checkout_request_id'], $payment['external_reference']);

if (!$livemode_ok) {
    error_log('[FWD-Pay] check_status: livemode mismatch for payment ' . $payment['id']);
}

if ($http_code === 200 && $gateway_status === 'completed' && $livemode_ok) {
    $ref = (string) ($receipt ?: $payment['checkout_request_id']);
    try {
        $conn->begin_transaction();
        $stmt = $conn->prepare("UPDATE payments SET status = 'paid', paid_at = NOW(), transaction_reference = ?, failure_reason = NULL WHERE id = ? AND status IN ('pending', 'failed')");
        $stmt->bind_param('si', $ref, $payment['id']);
        $stmt->execute();
        $stmt->close();
        update_request_status($conn, $payment['request_id'], 'paid');
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollback();
        error_log('[FWD-Pay] check_status commit error: ' . $e->getMessage());
    }
    echo json_encode(['status' => 'completed', 'request_id' => $payment['request_id'], 'receipt' => $ref]);
    exit;
}

if (in_array($gateway_status, ['failed', 'cancelled'], true)) {
    $desc = trim((string) ($txn['result_desc'] ?? ''));

    // Not final yet: give the customer ~3 minutes to finish the M-Pesa prompt.
    if (swift_is_transient($desc) && $age_seconds < 180) {
        echo json_encode(['status' => 'pending', 'request_id' => $payment['request_id']]);
        exit;
    }

    $reason = substr($desc !== '' ? $desc : 'M-Pesa payment was ' . $gateway_status . '.', 0, 255);
    $stmt = $conn->prepare("UPDATE payments SET status = 'failed', failure_reason = ? WHERE id = ? AND status IN ('pending', 'failed')");
    $stmt->bind_param('si', $reason, $payment['id']);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['status' => 'failed', 'error' => $reason]);
    exit;
}

echo json_encode(['status' => 'pending', 'request_id' => $payment['request_id']]);
