<?php
// Migration script to make email required and unique in users table
require_once __DIR__ . '/../config/db.php';

echo "Starting users table migration for email field...\n";

try {
    // Check if email column exists
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'email'");
    if ($result->num_rows === 0) {
        echo "Email column does not exist. Adding email column...\n";
        $conn->query("ALTER TABLE users ADD COLUMN email VARCHAR(150) AFTER full_name");
    } else {
        echo "Email column exists. Checking constraints...\n";
    }

    // Remove existing unique constraint on phone if it conflicts
    $result = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'phone'");
    if ($result->num_rows > 0) {
        echo "Removing old phone unique constraint to add both phone and email as unique...\n";
        $conn->query("ALTER TABLE users DROP INDEX phone");
    }

    // Make email NOT NULL if it's nullable
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'email'");
    $column_info = $result->fetch_assoc();
    if ($column_info['Null'] === 'YES') {
        echo "Making email field NOT NULL...\n";
        
        // First, update any NULL emails to a placeholder value
        $conn->query("UPDATE users SET email = CONCAT('user', id, '@temp.placeholder') WHERE email IS NULL OR email = ''");
        
        // Then make it NOT NULL
        $conn->query("ALTER TABLE users MODIFY COLUMN email VARCHAR(150) NOT NULL");
    }

    // Add unique constraint on email
    $result = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'email' AND Column_name = 'email'");
    if ($result->num_rows === 0) {
        echo "Adding unique constraint on email...\n";
        $conn->query("ALTER TABLE users ADD UNIQUE INDEX email (email)");
    }

    // Add unique constraint on phone
    $result = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'phone' AND Column_name = 'phone'");
    if ($result->num_rows === 0) {
        echo "Adding unique constraint on phone...\n";
        $conn->query("ALTER TABLE users ADD UNIQUE INDEX phone (phone)");
    }

    echo "Users table migration completed successfully!\n";
    echo "Note: Any existing users with NULL emails have been assigned temporary email addresses.\n";
    echo "Please update these users with valid email addresses.\n";

} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    echo "Please ensure there are no duplicate email addresses in the database before running this migration.\n";
}
