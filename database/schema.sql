CREATE DATABASE IF NOT EXISTS leadpilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE leadpilot;

CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','member') NOT NULL DEFAULT 'member',
 valid_until DATE NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS businesses (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(190) NOT NULL,
 category VARCHAR(120) NOT NULL,
 location VARCHAR(190) NOT NULL,
 address VARCHAR(255) NULL,
 phone VARCHAR(40) NULL,
 whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0,
 website VARCHAR(255) NULL,
 source VARCHAR(80) NOT NULL DEFAULT 'Manual',
 status ENUM('New','Contacted','Pending') NOT NULL DEFAULT 'New',
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY unique_phone (phone),
 INDEX idx_category (category),
 INDEX idx_location (location),
 CONSTRAINT fk_business_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS whatsapp_drafts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(190) NOT NULL,
 audience VARCHAR(190) NOT NULL,
 message TEXT NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_draft_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NULL,
 action VARCHAR(120) NOT NULL,
 details VARCHAR(255) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Create the first administrator through setup_admin.php after importing this file.

CREATE TABLE IF NOT EXISTS whatsapp_message_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id INT UNSIGNED NULL,
 user_id INT UNSIGNED NULL,
 template_name VARCHAR(190) NOT NULL,
 recipient VARCHAR(40) NOT NULL,
 status ENUM('sent','failed') NOT NULL,
 provider_message_id VARCHAR(190) NULL,
 response_text TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_wa_log_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE SET NULL,
 CONSTRAINT fk_wa_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS whatsapp_inbound_messages (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 provider_message_id VARCHAR(190) NOT NULL UNIQUE,
 sender_phone VARCHAR(40) NOT NULL,
 message_text TEXT NOT NULL,
 status ENUM('received','replied','failed','unmatched','opted_out') NOT NULL DEFAULT 'received',
 reply_text TEXT NULL,
 reply_message_id VARCHAR(190) NULL,
 error_text TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_inbound_sender (sender_phone),
 INDEX idx_inbound_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS whatsapp_autoreply_optouts (
 phone VARCHAR(40) NOT NULL PRIMARY KEY,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
