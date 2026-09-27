<?php
// Migration script to update payments table structure for Swift Wallet integration
require_once __DIR__ . '/../config/db.php';

echo "Starting payments table migration...\n";

try {
    // Check if the table exists
    $result = $conn->query("SHOW TABLES LIKE 'payments'");
    if ($result->num_rows === 0) {
        echo "Payments table does not exist. Creating new table...\n";
        
        $conn->query("
            CREATE TABLE payments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
                method VARCHAR(50) DEFAULT 'mpesa',
                phone_number VARCHAR(20) DEFAULT NULL,
                external_reference VARCHAR(150) DEFAULT NULL,
                checkout_request_id VARCHAR(150) DEFAULT NULL,
                transaction_reference VARCHAR(150) DEFAULT NULL,
                failure_reason VARCHAR(255) DEFAULT NULL,
                paid_at DATETIME DEFAULT NULL,
                initiated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (request_id) REFERENCES design_requests(id)
            )
        ");
        echo "Payments table created successfully.\n";
    } else {
        echo "Payments table exists. Checking structure...\n";
        
        // Add new columns if they don't exist
        $columns_to_add = [
            'method' => "ALTER TABLE payments ADD COLUMN method VARCHAR(50) DEFAULT 'mpesa'",
            'phone_number' => "ALTER TABLE payments ADD COLUMN phone_number VARCHAR(20) DEFAULT NULL",
            'external_reference' => "ALTER TABLE payments ADD COLUMN external_reference VARCHAR(150) DEFAULT NULL",
            'checkout_request_id' => "ALTER TABLE payments ADD COLUMN checkout_request_id VARCHAR(150) DEFAULT NULL",
            'transaction_reference' => "ALTER TABLE payments ADD COLUMN transaction_reference VARCHAR(150) DEFAULT NULL",
            'failure_reason' => "ALTER TABLE payments ADD COLUMN failure_reason VARCHAR(255) DEFAULT NULL",
            'paid_at' => "ALTER TABLE payments ADD COLUMN paid_at DATETIME DEFAULT NULL"
        ];
        
        foreach ($columns_to_add as $column => $sql) {
            $check = $conn->query("SHOW COLUMNS FROM payments LIKE '$column'");
            if ($check->num_rows === 0) {
                echo "Adding column: $column\n";
                $conn->query($sql);
            } else {
                echo "Column $column already exists.\n";
            }
        }
        
        // Drop old columns if they exist
        $columns_to_drop = ['provider', 'transaction_ref', 'raw_callback_payload', 'confirmed_at'];
        foreach ($columns_to_drop as $column) {
            $check = $conn->query("SHOW COLUMNS FROM payments LIKE '$column'");
            if ($check->num_rows > 0) {
                echo "Dropping old column: $column\n";
                $conn->query("ALTER TABLE payments DROP COLUMN $column");
            }
        }
        
        echo "Payments table structure updated successfully.\n";
    }
    
    echo "Migration completed successfully!\n";
    
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
