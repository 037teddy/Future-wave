<?php
// Swift Wallet (v3) / M-Pesa gateway configuration for Future Wave Designs.
//
// 'test' = sk_test_ key: M-Pesa is simulated, no real money moves (use on localhost).
// 'live' = sk_live_ key: real STK pushes and real money.
// Keys come from the environment or config/secrets.local.php (git-ignored); see config/secrets.example.php.

require_once __DIR__ . '/secrets.php';

$swift_mode           = fw_secret('SWIFT_MODE', 'test');
// Each key has its own webhook signing secret (whsec_...), shown once with the key.
// auth/payments/callback.php uses it to verify X-SwiftWallet-Signature.
$swift_api_key        = fw_secret('SWIFT_API_KEY');
$swift_webhook_secret = fw_secret('SWIFT_WEBHOOK_SECRET');
$swift_livemode       = $swift_mode === 'live';
$swift_base_url       = 'https://swiftwallet.co.ke/v3';

// Uses the public tunnel host automatically when the app is opened through it.
if (!defined('SWIFT_CALLBACK_URL')) {
	$scheme = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']))
		? $_SERVER['HTTP_X_FORWARDED_PROTO']
		: ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
	$host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';

	// Base path of the app, e.g. "/future_wave", worked out from the current URL.
	$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '/future_wave';
	$path = preg_replace('#/[^/]*\.php$#', '', $path);
	$path = preg_replace('#/(auth/payments|client|designer|admin)(/.*)?$#', '', $path);
	if (empty($path) || $path === '/') {
		$path = '/future_wave';
	}

	define('SWIFT_CALLBACK_URL', $scheme . '://' . $host . $path . '/auth/payments/callback.php');
}

// Swift Wallet only accepts public HTTPS callback URLs; localhost/private hosts are
// refused. On plain HTTP or a local/private host the callback is left out and the
// payment is confirmed by check_status.php / poll_pending.php polling instead
// (plus any webhook URL configured in the Swift Wallet dashboard).
$swift_callback_scheme = strtolower((string) parse_url(SWIFT_CALLBACK_URL, PHP_URL_SCHEME));
$swift_callback_host   = strtolower((string) (parse_url(SWIFT_CALLBACK_URL, PHP_URL_HOST) ?: ''));
$swift_callback_is_public = $swift_callback_host !== ''
	&& $swift_callback_host !== 'localhost'
	&& !str_ends_with($swift_callback_host, '.localhost')
	&& (filter_var($swift_callback_host, FILTER_VALIDATE_IP) === false
		|| filter_var($swift_callback_host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false);

$swift_stk_initiate_url = $swift_base_url . '/stk-initiate/';
$swift_transactions_url = $swift_base_url . '/transactions/';
$swift_callback_url     = ($swift_callback_scheme === 'https' && $swift_callback_is_public)
	? SWIFT_CALLBACK_URL
	: null;

// Normalize M-Pesa phone numbers to international format
function normalize_mpesa_phone($phone) {
	$phone = preg_replace('/\D/', '', (string) $phone);
	if (substr($phone, 0, 1) === '0') {
		$phone = '254' . substr($phone, 1);
	} elseif (strlen($phone) === 9) {
		$phone = '254' . $phone;
	}
	return preg_match('/^254[17]\d{8}$/', $phone) ? $phone : false;
}

/** Messages Swift Wallet reports while the customer has not entered the PIN yet. */
function swift_is_transient($desc) {
	return (bool) preg_match('/under processing|still processing|being processed|in progress|pending/i', (string) $desc);
}

/**
 * Look up one transaction on Swift Wallet by checkout_request_id (preferred) or
 * external_reference. Returns [http_code, transaction array|null, status, receipt, livemode_ok].
 */
function swift_fetch_transaction($checkout_id, $external_reference, $timeout = 15) {
	global $swift_transactions_url, $swift_api_key, $swift_livemode;

	$url = $checkout_id
		? $swift_transactions_url . '?checkout_request_id=' . urlencode((string) $checkout_id)
		: $swift_transactions_url . '?external_reference=' . urlencode((string) $external_reference);

	$ch = curl_init($url);
	curl_setopt_array($ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $swift_api_key, 'Accept: application/json'],
		CURLOPT_TIMEOUT        => $timeout,
		CURLOPT_SSL_VERIFYPEER => false,
		CURLOPT_SSL_VERIFYHOST => 0,
	]);
	$response  = curl_exec($ch);
	$http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);

	if ($http_code !== 200) {
		error_log('[FWD-Pay] transactions lookup HTTP=' . $http_code . ' body=' . substr((string) $response, 0, 500));
	}

	$data = json_decode($response ?: '', true);
	// v3 returns {"success":true,"transaction":{...}}; older shapes kept as fallbacks.
	$txn     = $data['transaction'] ?? $data['data']['transaction'] ?? ($data['data'][0] ?? null);
	$status  = strtolower((string) ($txn['status'] ?? ''));
	$receipt = $txn['mpesa_receipt_number']
		?? $txn['result']['MpesaReceiptNumber']
		?? $txn['mpesa_receipt']
		?? $txn['transaction_id']
		?? null;
	// A test-mode transaction must never complete a payment in live mode (and vice versa).
	$livemode_ok = !isset($txn['livemode']) || (bool) $txn['livemode'] === $swift_livemode;

	return [$http_code, $txn, $status, $receipt, $livemode_ok];
}
