-- Phase 1: apply only to a backed-up staging database, before the updated POS client/API.
-- The unique cashier/request ID is claimed and completed in the same InnoDB transaction
-- as the sale, stock ledger, loyalty and journal postings. No historic sale rows are modified.
CREATE TABLE IF NOT EXISTS pos_sale_requests (
  cashier_id BIGINT UNSIGNED NOT NULL,
  request_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  sale_id BIGINT UNSIGNED NULL,
  result_json MEDIUMTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (cashier_id, request_key),
  KEY idx_pos_sale_request_sale (sale_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
