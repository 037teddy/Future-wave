-- Run this SQL in phpMyAdmin to update the payments table structure
-- This will add the necessary columns for Swift Wallet integration

-- First, check if table exists and drop it to recreate with correct structure
DROP TABLE IF EXISTS payments;

-- Create the updated payments table with all required fields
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
);
