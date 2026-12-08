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
