-- JIC ERP PRO: add optional Tamil/Sinhala display names to products.
-- BACK UP the pos database first. Run once in phpMyAdmin > pos > SQL.
-- Adds columns only; existing English names and stock quantities are preserved.
ALTER TABLE stock
  ADD COLUMN product_name_ta VARCHAR(180) NULL AFTER product_name,
  ADD COLUMN product_name_si VARCHAR(180) NULL AFTER product_name_ta;
