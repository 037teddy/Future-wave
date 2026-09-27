-- FUTURE WAVE DESIGNS - DATABASE SCHEMA
CREATE DATABASE IF NOT EXISTS future_wave_designs;
USE future_wave_designs;

-- Users: clients, designers, admin all in one table, differentiated by role
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role ENUM('client','designer','admin') NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    specialization VARCHAR(100) DEFAULT NULL, -- for designers, e.g. 'logo', 'business_card', 'both'
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    otp_hash VARCHAR(255) DEFAULT NULL,
    otp_expires DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Services offered
CREATE TABLE services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    description TEXT DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
);

-- Seed the two services (Logo Design at KSh 1 as requested, Business Card at KSh 3,500)
INSERT INTO services (name, price, description) VALUES
('Logo Design', 1.00, 'Professional logo design tailored to your brand.'),
('Business Card Design', 3500.00, 'Custom business card design, print-ready.');

-- Design requests: the core record tracking a client's job end to end
CREATE TABLE design_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    service_id INT NOT NULL,
    designer_id INT DEFAULT NULL,
    instructions TEXT NOT NULL,
    preferred_colors VARCHAR(255) DEFAULT NULL,
    status ENUM(
        'pending_assignment',
        'assigned',
        'in_progress',
        'preview_ready',
        'revision_requested',
        'approved',
        'payment_pending',
        'paid',
        'completed'
    ) NOT NULL DEFAULT 'pending_assignment',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES users(id),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (designer_id) REFERENCES users(id)
);

-- Watermarked previews uploaded by designers, versioned per revision round
CREATE TABLE previews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    version INT NOT NULL DEFAULT 1,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES design_requests(id)
);

-- Revision notes/requests left by the client on a preview
CREATE TABLE revision_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    preview_id INT NOT NULL,
    note TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES design_requests(id),
    FOREIGN KEY (preview_id) REFERENCES previews(id)
);

-- Final, unwatermarked design files - only downloadable once payment is confirmed
CREATE TABLE final_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES design_requests(id)
);

-- Payments - Full Swift Wallet integration structure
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

-- Simple messaging between client and designer per request
CREATE TABLE messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    sender_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES design_requests(id),
    FOREIGN KEY (sender_id) REFERENCES users(id)
);

-- Default admin account (password: Admin@123 - change immediately after setup)
INSERT INTO users (role, full_name, phone, email, password_hash, status) VALUES
('admin', 'System Administrator', '0700000000', 'admin@futurewave.local',
'$2y$10$wq0AoP3zhNhgkp7eADEteOo5z94Y0JgcnBYLL2Xtj9WfmC3DxhNLu', 'active');
