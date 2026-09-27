<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/swift_wallet.php';

require_login();
if (current_user_role() !== 'client') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Only clients can initiate payment.']);
    exit;
}

header('Content-Type: application/json');

$data         = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$request_id   = (int) ($data['request_id'] ?? 0);
$phone_input  = trim($data['phone_number'] ?? '');
$user_id      = current_user_id();

if (!$request_id || !$phone_input) {
    echo json_encode(['success' => false, 'error' => 'Request and M-Pesa phone number are required.']);
    exit;
}

$phone = normalize_mpesa_phone($phone_input);
if (!$phone) {
    echo json_encode(['success' => false, 'error' => 'Use a valid Kenyan number such as 0712345678 or +254712345678.']);
    exit;
}

// Confirm this request belongs to the logged-in client and is actually payable
$stmt = $conn->prepare("
    SELECT dr.id, dr.status, s.price, s.name AS service_name, u.full_name
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    JOIN users u ON u.id = dr.client_id
    WHERE dr.id = ? AND dr.client_id = ?
");
$stmt->bind_param('ii', $request_id, $user_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Debug output
error_log("Payment initiation: Request ID: $request_id, User ID: $user_id, Request found: " . ($request ? 'yes' : 'no'));
error_log("Swift Wallet config: API Key set: " . ($swift_api_key ? 'yes' : 'no') . ", Callback URL: " . $swift_callback_url);

if (!$request || !in_array($request['status'], ['approved', 'payment_pending'])) {
    echo json_encode(['success' => false, 'error' => 'This request is not awaiting payment.']);
    exit;
}

if (!$swift_api_key) {
    echo json_encode(['success' => false, 'error' => 'Swift Wallet API key is not configured.']);
    exit;
}

// Allow localhost for development, but warn if callback URL contains localhost
if (strpos($swift_callback_url, 'localhost') !== false || strpos($swift_callback_url, '127.0.0.1') !== false) {
    // For development, we'll still proceed but rely on polling instead of callbacks
    // This is acceptable for testing
}

$external_reference = 'FWD-' . str_pad((string) $request_id, 8, '0', STR_PAD_LEFT) . '-' . time();
$payload = [
    'amount'             => (int) ceil((float) $request['price']),
    'phone_number'       => $phone,
    'external_reference' => $external_reference,
    'customer_name'      => $request['full_name'],
    'callback_url'       => $swift_callback_url,
];

// Reuse an existing pending payment row for this request, or create a new one
try {
    $stmt = $conn->prepare("SELECT id FROM payments WHERE request_id = ? AND status = 'pending' LIMIT 1");
    $stmt->bind_param('i', $request_id);
    $stmt->execute();
    $existing_payment_id = $stmt->get_result()->fetch_assoc()['id'] ?? null;
    $stmt->close();

    if ($existing_payment_id) {
        $stmt = $conn->prepare("
            UPDATE payments
            SET amount = ?, method = 'mpesa', phone_number = ?, external_reference = ?, failure_reason = NULL
            WHERE id = ?
        ");
        $stmt->bind_param('dssi', $request['price'], $phone, $external_reference, $existing_payment_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("
            INSERT INTO payments (request_id, amount, method, phone_number, external_reference, status)
            VALUES (?, ?, 'mpesa', ?, ?, 'pending')
        ");
        $stmt->bind_param('idss', $request_id, $request['price'], $phone, $external_reference);
        $stmt->execute();
        $stmt->close();
    }
} catch (Exception $e) {
    error_log("Database error in payment creation: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    exit;
}

$ch = curl_init($swift_stk_initiate_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Accept: application/json',
        'Authorization: Bearer ' . $swift_api_key,
    ],
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_VERBOSE        => true,
]);

$verbose_log = fopen('php://temp', 'w+');
curl_setopt($ch, CURLOPT_STDERR, $verbose_log);

$response   = curl_exec($ch);
$http_code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);

rewind($verbose_log);
$verbose_output = stream_get_contents($verbose_log);
fclose($verbose_log);

curl_close($ch);

error_log("Swift Wallet API Request: URL: $swift_stk_initiate_url, Payload: " . json_encode($payload));
error_log("Swift Wallet API Response: HTTP Code: $http_code, Response: $response");
error_log("CURL Verbose: $verbose_output");

if ($curl_error) {
    echo json_encode(['success' => false, 'error' => 'Could not reach the Swift Wallet service: ' . $curl_error]);
    exit;
}

if (!$response) {
    echo json_encode(['success' => false, 'error' => 'No response from Swift Wallet service.']);
    exit;
}

$api_response = json_decode($response, true);
if (!is_array($api_response)) {
    echo json_encode(['success' => false, 'error' => 'Swift Wallet returned an invalid response.']);
    exit;
}

if (($http_code !== 200 && $http_code !== 201) || ($api_response['success'] ?? false) !== true) {
    $error = $api_response['message'] ?? $api_response['error'] ?? 'Swift Wallet payment initiation failed.';
    $stmt = $conn->prepare("UPDATE payments SET status = 'failed', failure_reason = ? WHERE request_id = ? AND status = 'pending'");
    $err_trunc = substr($error, 0, 255);
    $stmt->bind_param('si', $err_trunc, $request_id);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => false, 'error' => $error]);
    exit;
}

$checkout_id = $api_response['checkout_request_id'] ?? null;
$stmt = $conn->prepare('UPDATE payments SET checkout_request_id = ? WHERE request_id = ? AND external_reference = ?');
$stmt->bind_param('sis', $checkout_id, $request_id, $external_reference);
$stmt->execute();
$stmt->close();

update_request_status($conn, $request_id, 'payment_pending');

echo json_encode([
    'success'              => true,
    'message'              => 'M-Pesa prompt sent. Enter your PIN on your phone.',
    'request_id'           => $request_id,
    'checkout_request_id'  => $checkout_id,
]);