<?php
// Mailer function using direct SMTP socket connection (Brevo / Gmail / Custom SMTP)

function send_app_email(string $to, string $subject, string $html): bool
{
    $host = getenv('SMTP_HOST') ?: 'smtp-relay.brevo.com';
    $port = (int) (getenv('SMTP_PORT') ?: 587);
    require_once __DIR__ . '/secrets.php';
    $user = fw_secret('SMTP_USER');
    $pass = fw_secret('SMTP_PASS');
    $from = fw_secret('SMTP_FROM');
    $from_name = getenv('SMTP_FROM_NAME') ?: 'Future Wave Designs';

    // Clean up dev OTP
    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['dev_last_otp']);
    }

    if (!$host || !$user || !$pass || !$from) {
        error_log('SMTP is not configured. Set SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, and SMTP_FROM.');
        return false;
    }

    $implicit_tls = $port === 465;
    $transport = $implicit_tls ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $error, 15);
    if (!$socket) {
        error_log("SMTP connection to $host:$port failed: $error ($errno)");
        return false;
    }

    $read = static function ($socket, int $expected, &$response_out = '') {
        $last_code = null;
        $response_out = '';
        do {
            $line = fgets($socket, 512);
            if ($line === false || strlen($line) < 4) {
                return false;
            }
            $response_out .= $line;
            $last_code = (int) substr($line, 0, 3);
            $is_last_line = $line[3] === ' ';
        } while (!$is_last_line);

        return $last_code === $expected;
    };
    $write = static function ($socket, string $command) { fwrite($socket, $command . "\r\n"); };

    $resp = '';
    if (!$read($socket, 220, $resp)) { error_log("SMTP greeting failed: $resp"); fclose($socket); return false; }
    $write($socket, 'EHLO localhost');
    if (!$read($socket, 250, $resp)) { error_log("SMTP EHLO failed: $resp"); fclose($socket); return false; }
    if (!$implicit_tls) {
        $write($socket, 'STARTTLS');
        if (!$read($socket, 220, $resp) || !stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            error_log("SMTP STARTTLS failed: $resp");
            fclose($socket);
            return false;
        }
    }
    $write($socket, 'EHLO localhost');
    if (!$read($socket, 250, $resp)) { error_log("SMTP EHLO after TLS failed: $resp"); fclose($socket); return false; }
    $write($socket, 'AUTH LOGIN');
    if (!$read($socket, 334, $resp)) { error_log("SMTP AUTH LOGIN failed: $resp"); fclose($socket); return false; }
    $write($socket, base64_encode($user));
    if (!$read($socket, 334, $resp)) { error_log("SMTP user send failed: $resp"); fclose($socket); return false; }
    $write($socket, base64_encode($pass));
    if (!$read($socket, 235, $resp)) {
        error_log("SMTP authentication failed (check SMTP user/password): $resp");
        fclose($socket);
        return false;
    }
    $write($socket, 'MAIL FROM:<' . $from . '>');
    if (!$read($socket, 250, $resp)) { error_log("SMTP MAIL FROM failed: $resp"); fclose($socket); return false; }
    $write($socket, 'RCPT TO:<' . $to . '>');
    if (!$read($socket, 250, $resp)) { error_log("SMTP RCPT TO failed: $resp"); fclose($socket); return false; }
    $write($socket, 'DATA');
    if (!$read($socket, 354, $resp)) { error_log("SMTP DATA failed: $resp"); fclose($socket); return false; }

    $headers = 'From: ' . $from_name . ' <' . $from . ">\r\n" .
        'To: <' . $to . ">\r\n" .
        'Subject: ' . $subject . "\r\n" .
        "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n";
    fwrite($socket, $headers . $html . "\r\n.\r\n");
    $sent = $read($socket, 250, $resp);
    if (!$sent) {
        error_log("SMTP message body rejected: $resp");
        if (session_status() === PHP_SESSION_ACTIVE && preg_match('/>(\d{6})</', $html, $matches)) {
            $_SESSION['dev_last_otp'] = $matches[1];
        }
    }
    $write($socket, 'QUIT');
    fclose($socket);
    return $sent;
}
