<?php
// Swift Wallet Configuration for Future Wave Designs
// M-Pesa gateway configuration

$swift_api_key = getenv('SWIFT_API_KEY') ?: '';
$swift_base_url = 'https://swiftwallet.co.ke/v3';

// Uses the public tunnel host automatically when the app is opened through it.
// A localhost callback cannot be reached by Swift Wallet; status polling still works.
if (!defined('SWIFT_CALLBACK_URL')) {
	$scheme = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']))
		? $_SERVER['HTTP_X_FORWARDED_PROTO']
		: ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
	$host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
	
	// Determine the base path more reliably
	$request_uri = $_SERVER['REQUEST_URI'] ?? '';
	$path_parts = parse_url($request_uri, PHP_URL_PATH);
	$path = $path_parts ?: '/future_wave';
	
	// Remove file name and auth/payments/client etc to get base path
	$path = preg_replace('#/[^/]*\.php$#', '', $path); // Remove .php files
	$path = preg_replace('#/auth/payments.*$#', '', $path); // Remove auth/payments
	$path = preg_replace('#/client.*$#', '', $path); // Remove client
	$path = preg_replace('#/designer.*$#', '', $path); // Remove designer
	
	// Ensure we have a valid base path
	if (empty($path) || $path === '/') {
		$path = '/future_wave';
	}
	
	define('SWIFT_CALLBACK_URL', $scheme . '://' . $host . $path . '/auth/payments/callback.php');
}

$swift_stk_initiate_url = $swift_base_url . '/stk-initiate/';
$swift_transactions_url = $swift_base_url . '/transactions/';
$swift_callback_url = SWIFT_CALLBACK_URL;

// Normalize M-Pesa phone numbers to international format
function normalize_mpesa_phone($phone) {
	$phone = preg_replace('/[\s\-\+]/', '', $phone);
	if (substr($phone, 0, 1) === '0') {
		$phone = '254' . substr($phone, 1);
	} elseif (substr($phone, 0, 3) !== '254') {
		$phone = '254' . $phone;
	}
	return preg_match('/^254[17]\d{8}$/', $phone) ? $phone : false;
}
