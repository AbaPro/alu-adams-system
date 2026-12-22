-- Quotation items: choose how the billable quantity is measured (piece, m², linear metre, perimeter or manual),
-- keep the system-calculated quantity next to an optional justified override.
-- Existing lines keep their typed quantity as 'manual'.
ALTER TABLE quotation_items
  ADD COLUMN pricing_basis VARCHAR(20) NOT NULL DEFAULT 'manual' AFTER unit,
  ADD COLUMN pieces INT UNSIGNED NULL AFTER pricing_basis,
  ADD COLUMN length_mm DECIMAL(14,3) NULL AFTER height_mm,
  ADD COLUMN min_area_m2 DECIMAL(14,3) NULL AFTER area_m2,
  ADD COLUMN calculated_qty DECIMAL(14,3) NULL AFTER min_area_m2,
  ADD COLUMN qty_override DECIMAL(14,3) NULL AFTER calculated_qty,
  ADD COLUMN override_reason VARCHAR(500) NULL AFTER qty_override;
