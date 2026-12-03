-- JIC ERP Pro migration 007: add optional Tamil/Sinhala product display names safely.
-- MySQL/MariaDB-compatible approach; checks each column before adding it.
-- BACK UP the target database before running. This migration does not modify product or stock data.

DROP PROCEDURE IF EXISTS migrate_007_product_multilingual_names;
DELIMITER $$
CREATE PROCEDURE migrate_007_product_multilingual_names()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock' AND COLUMN_NAME = 'product_name_ta'
  ) THEN
    ALTER TABLE stock ADD COLUMN product_name_ta VARCHAR(180) NULL AFTER product_name;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock' AND COLUMN_NAME = 'product_name_si'
  ) THEN
    ALTER TABLE stock ADD COLUMN product_name_si VARCHAR(180) NULL AFTER product_name_ta;
  END IF;
END$$
DELIMITER ;

CALL migrate_007_product_multilingual_names();
DROP PROCEDURE migrate_007_product_multilingual_names;
