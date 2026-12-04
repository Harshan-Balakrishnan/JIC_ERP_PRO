-- Phase 5: online order identity, stock holds, payment review and ERP sale linkage.
-- Apply only to a backed-up, isolated staging database after migrations 001-008.
-- This migration creates order records; it does not enable any public endpoint.

DROP PROCEDURE IF EXISTS migrate_009_online_order_sale_item_locations;
DELIMITER $$
CREATE PROCEDURE migrate_009_online_order_sale_item_locations()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sale_items' AND COLUMN_NAME='stock_location_type') THEN
    ALTER TABLE sale_items ADD COLUMN stock_location_type ENUM('factory','branch','van') NULL AFTER line_total;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sale_items' AND COLUMN_NAME='stock_location_id') THEN
    ALTER TABLE sale_items ADD COLUMN stock_location_id INT NULL AFTER stock_location_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sale_items' AND INDEX_NAME='idx_sale_items_stock_location') THEN
    ALTER TABLE sale_items ADD INDEX idx_sale_items_stock_location (stock_location_type, stock_location_id, stock_id);
  END IF;
END$$
DELIMITER ;
CALL migrate_009_online_order_sale_item_locations();
DROP PROCEDURE migrate_009_online_order_sale_item_locations;

CREATE TABLE IF NOT EXISTS online_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(45) NOT NULL UNIQUE,
  channel ENUM('website','android') NOT NULL,
  firebase_project_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  firebase_uid VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  branch_id INT NOT NULL,
  fulfilment_type ENUM('pickup') NOT NULL DEFAULT 'pickup',
  customer_name VARCHAR(150) NOT NULL,
  customer_phone VARCHAR(30) NOT NULL,
  customer_note VARCHAR(255) NULL,
  currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'LKR',
  subtotal_minor BIGINT UNSIGNED NOT NULL,
  total_minor BIGINT UNSIGNED NOT NULL,
  status ENUM('pending_payment','payment_review','paid','preparing','ready','fulfilled','cancelled','expired','reconciliation_required') NOT NULL DEFAULT 'pending_payment',
  expires_at DATETIME NOT NULL,
  payment_verified_by INT NULL,
  payment_verified_at DATETIME NULL,
  sale_id BIGINT NULL UNIQUE,
  fulfilled_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_online_order_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_online_order_payment_reviewer FOREIGN KEY (payment_verified_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_online_order_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_online_order_customer (firebase_project_id, firebase_uid, created_at),
  INDEX idx_online_order_status_expiry (status, expires_at),
  INDEX idx_online_order_branch_date (branch_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  stock_id INT NOT NULL,
  sku VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  product_name VARCHAR(180) NOT NULL,
  public_location_id VARCHAR(80) NOT NULL,
  stock_location_type ENUM('factory','branch','van') NOT NULL,
  stock_location_id INT NULL,
  stock_business_date DATE NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price_minor BIGINT UNSIGNED NOT NULL,
  unit_cost_minor BIGINT UNSIGNED NOT NULL,
  line_total_minor BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_online_order_item_order FOREIGN KEY (order_id) REFERENCES online_orders(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_online_order_item_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_online_order_item_stock_location (stock_id, stock_location_type, stock_location_id, stock_business_date),
  INDEX idx_online_order_item_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_order_requests (
  channel ENUM('website','android') NOT NULL,
  firebase_project_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  firebase_uid VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  request_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (channel, firebase_project_id, firebase_uid, request_id),
  CONSTRAINT fk_online_order_request_order FOREIGN KEY (order_id) REFERENCES online_orders(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_online_order_request_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_order_payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  payment_method ENUM('bank_transfer') NOT NULL DEFAULT 'bank_transfer',
  bank_reference VARCHAR(120) NOT NULL,
  reference_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  amount_minor BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'LKR',
  status ENUM('verified','reversed','late_review') NOT NULL DEFAULT 'verified',
  verified_by INT NOT NULL,
  verified_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_online_order_payment_order FOREIGN KEY (order_id) REFERENCES online_orders(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_online_order_payment_user FOREIGN KEY (verified_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_online_order_bank_reference (reference_hash),
  UNIQUE KEY uq_online_order_payment_once (order_id),
  INDEX idx_online_order_payment_status (status, verified_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_order_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(60) NOT NULL,
  actor_user_id INT NULL,
  event_data JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_online_order_event_order FOREIGN KEY (order_id) REFERENCES online_orders(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_online_order_event_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_online_order_event_order_date (order_id, created_at),
  INDEX idx_online_order_event_type_date (event_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO permissions (name, description) VALUES
('orders.view','View online orders and their operational status'),
('orders.verify_payment','Verify an online order against bank-side payment records'),
('orders.fulfil','Fulfil paid online orders and post ERP sales'),
('orders.manage','Manage online order lifecycle and exceptions')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner')
AND p.name IN ('orders.view','orders.verify_payment','orders.fulfil','orders.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Manager'
AND p.name IN ('orders.view','orders.verify_payment','orders.fulfil');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Cashier'
AND p.name IN ('orders.view','orders.fulfil');
