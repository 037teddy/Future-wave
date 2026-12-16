<?php
// Reads a secret from the environment, then from config/secrets.local.php.
// secrets.local.php is git-ignored: copy config/secrets.example.php to it and fill in your keys.

function fw_secret(string $name, string $default = ''): string
{
	static $local = null;
	if ($local === null) {
		$file  = __DIR__ . '/secrets.local.php';
		$local = is_file($file) ? (array) require $file : [];
	}
	$env = getenv($name);
	if ($env !== false && $env !== '') {
		return $env;
	}
	return isset($local[$name]) && $local[$name] !== '' ? (string) $local[$name] : $default;
}
