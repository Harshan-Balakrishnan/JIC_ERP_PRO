-- JANUSHAN ERP PRO Production Migration 001: security hardening
-- MySQL/MariaDB-compatible: avoids ALTER TABLE ... IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL,
  user_id INT NULL,
  ip_address VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_user_time (username, ip_address, attempted_at),
  INDEX idx_login_attempts_success (success, attempted_at),
  CONSTRAINT fk_login_attempts_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS migrate_001_security_hardening;
DELIMITER $$
CREATE PROCEDURE migrate_001_security_hardening()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='failed_login_count') THEN
    ALTER TABLE users ADD COLUMN failed_login_count INT NOT NULL DEFAULT 0 AFTER last_login_at;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='password_changed_at') THEN
    ALTER TABLE users ADD COLUMN password_changed_at DATETIME NULL AFTER failed_login_count;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='force_password_change') THEN
    ALTER TABLE users ADD COLUMN force_password_change TINYINT(1) NOT NULL DEFAULT 0 AFTER password_changed_at;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND COLUMN_NAME='reference_type') THEN
    ALTER TABLE activity_logs ADD COLUMN reference_type VARCHAR(60) NULL AFTER description;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND COLUMN_NAME='reference_id') THEN
    ALTER TABLE activity_logs ADD COLUMN reference_id BIGINT NULL AFTER reference_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND INDEX_NAME='idx_logs_reference') THEN
    ALTER TABLE activity_logs ADD INDEX idx_logs_reference (reference_type, reference_id);
  END IF;
END$$
DELIMITER ;
CALL migrate_001_security_hardening();
DROP PROCEDURE migrate_001_security_hardening;

UPDATE users SET force_password_change = 1 WHERE username = 'owner' AND email = 'owner@janushan.local';
