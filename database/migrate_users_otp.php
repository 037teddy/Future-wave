<?php
require_once __DIR__ . '/../config/db.php';

echo "Checking users table for OTP and verification columns...\n";

$columns = [
    'email_verified' => "ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER status",
    'otp_hash' => "ALTER TABLE users ADD COLUMN otp_hash VARCHAR(255) DEFAULT NULL AFTER email_verified",
    'otp_expires' => "ALTER TABLE users ADD COLUMN otp_expires DATETIME DEFAULT NULL AFTER otp_hash"
];

foreach ($columns as $column => $sql) {
    $res = $conn->query("SHOW COLUMNS FROM users LIKE '$column'");
    if ($res && $res->num_rows === 0) {
        echo "Adding column $column...\n";
        if ($conn->query($sql)) {
            echo "Added $column successfully.\n";
        } else {
            echo "Failed to add $column: " . $conn->error . "\n";
        }
    } else {
        echo "Column $column already exists.\n";
    }
}

// Make sure existing admin is marked email_verified = 1
$conn->query("UPDATE users SET email_verified = 1 WHERE role = 'admin'");

echo "Done.\n";
