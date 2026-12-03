-- Synthetic Phase 4 acceptance fixture only. NOT a production migration.
CREATE TABLE jic_p4_stock (
  sku VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  location_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  on_hand INT UNSIGNED NOT NULL,
  held INT UNSIGNED NOT NULL DEFAULT 0,
  unit_minor BIGINT UNSIGNED NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY(sku,location_id),
  CHECK(held <= on_hand)
) ENGINE=InnoDB;
CREATE TABLE jic_p4_reservations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  customer_ref VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  request_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  state ENUM('initializing','held','paid','fulfilled','released','expired') NOT NULL,
  expires_at BIGINT UNSIGNED NOT NULL,
  subtotal_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_request(channel,customer_ref,request_key)
) ENGINE=InnoDB;
CREATE TABLE jic_p4_lines (
  reservation_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  location_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_minor BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY(reservation_id,sku,location_id),
  FOREIGN KEY(reservation_id) REFERENCES jic_p4_reservations(id),
  FOREIGN KEY(sku,location_id) REFERENCES jic_p4_stock(sku,location_id)
) ENGINE=InnoDB;
CREATE TABLE jic_p4_credits (
  reservation_id BIGINT UNSIGNED PRIMARY KEY,
  reference_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  amount_minor BIGINT UNSIGNED NOT NULL,
  actor_ref VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  FOREIGN KEY(reservation_id) REFERENCES jic_p4_reservations(id)
) ENGINE=InnoDB;
CREATE TABLE jic_p4_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(32) NOT NULL,
  occurred_at BIGINT UNSIGNED NOT NULL,
  FOREIGN KEY(reservation_id) REFERENCES jic_p4_reservations(id)
) ENGINE=InnoDB;
