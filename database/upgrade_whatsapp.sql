USE leadpilot;
-- Run ONCE on an existing database. Skip if whatsapp_opt_in already exists.
ALTER TABLE businesses ADD COLUMN whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0 AFTER phone;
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


-- AI incoming-message auto-reply log. Safe to run more than once.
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
