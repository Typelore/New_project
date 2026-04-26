-- MySQL schema for Airport Visitor & Contractor Temporary Permit Management System
-- Import in PhpMyAdmin (MAMP). Default DB name: airport_permits

CREATE DATABASE IF NOT EXISTS `airport_permits` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `airport_permits`;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(160),
    role VARCHAR(50) NOT NULL,
    password VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_name VARCHAR(160) NOT NULL,
    requester_id VARCHAR(120),
    org_type VARCHAR(40),
    host_department VARCHAR(160),
    host_contact VARCHAR(160),
    start_date DATETIME,
    end_date DATETIME,
    reason TEXT,
    vehicle VARCHAR(160),
    attachments TEXT,
    status VARCHAR(40) DEFAULT 'submitted',
    permit_code VARCHAR(80),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_permit_code (permit_code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS approvals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    step VARCHAR(40) NOT NULL,
    decision VARCHAR(20) DEFAULT 'pending',
    comment TEXT,
    decided_at DATETIME,
    user_id INT UNSIGNED,
    CONSTRAINT fk_approvals_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
    INDEX idx_request_step (request_id, step)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS gate_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED,
    permit_code VARCHAR(80),
    gate VARCHAR(80),
    direction VARCHAR(20),
    officer_name VARCHAR(160),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_gate_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE SET NULL,
    INDEX idx_gate_request (request_id),
    INDEX idx_gate_permit (permit_code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED,
    user_id INT UNSIGNED,
    action VARCHAR(120) NOT NULL,
    meta JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_request (request_id)
) ENGINE=InnoDB;

-- Seed roles (you can also add via PhpMyAdmin)
INSERT INTO users(name,email,role) VALUES
('Permit Office Admin','permits@airport.local','permit_office'),
('Security Officer','security@airport.local','security'),
('Sponsor Dept','sponsor@airport.local','sponsor'),
('Gate Officer','gate@airport.local','gate'),
('Audit & Compliance','audit@airport.local','audit'),
('IT Support','it@airport.local','it'),
('Admin','admin@airport.local','admin');
