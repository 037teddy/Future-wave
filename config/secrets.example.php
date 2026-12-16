<?php
// Copy this file to config/secrets.local.php (git-ignored) and fill in your keys.
// Environment variables with the same names take precedence.
return [
	// Swift Wallet: 'test' uses an sk_test_ key (simulated M-Pesa), 'live' an sk_live_ key.
	'SWIFT_MODE'           => 'test',
	'SWIFT_API_KEY'        => 'sk_test_...',
	'SWIFT_WEBHOOK_SECRET' => 'whsec_...',

	// SMTP (Brevo)
	'SMTP_USER'      => '',
	'SMTP_PASS'      => '',
	'SMTP_FROM'      => '',
];
