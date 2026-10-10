-- Align built modules with the company's Supply Chain Drive (docs 10–11). Fields may change once the
-- company confirms them; they are nullable so existing records stay valid.

-- Store items record the brand separately from the supplier (El Sherif, Alumil, Reynaers…).
ALTER TABLE materials ADD COLUMN brand VARCHAR(80) NULL AFTER die_no;
CREATE INDEX idx_materials_brand ON materials (brand);

-- Supplier registration numbers are often unknown at creation; approval requires them (VendorRepository).
ALTER TABLE vendors MODIFY commercial_register_no VARCHAR(100) NULL;
ALTER TABLE vendors MODIFY tax_card_no VARCHAR(100) NULL;

-- MTO "Material Allocation" paper fields (doc 10 D1).
ALTER TABLE mtos ADD COLUMN location_ref VARCHAR(255) NULL AFTER zone_id;
ALTER TABLE mtos ADD COLUMN opt_report_ref VARCHAR(190) NULL AFTER boq_ref;
ALTER TABLE mtos ADD COLUMN boq_type VARCHAR(20) NULL AFTER opt_report_ref;
ALTER TABLE mtos ADD COLUMN origin VARCHAR(190) NULL AFTER boq_type;
ALTER TABLE mto_items ADD COLUMN qty_with_spare DECIMAL(14,3) NULL AFTER qty;
ALTER TABLE mto_items ADD COLUMN weight_per_m DECIMAL(14,3) NULL AFTER length_m;
ALTER TABLE mto_items ADD COLUMN alloy VARCHAR(60) NULL AFTER finish;
ALTER TABLE mto_items ADD COLUMN drawing_ref VARCHAR(120) NULL AFTER alloy;

-- Units and categories used in the company stores.
INSERT INTO units (code, name, decimals)
    SELECT 'PAIR', 'Pair', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE code = 'PAIR' AND deleted_at IS NULL);
INSERT INTO units (code, name, decimals)
    SELECT 'M3', 'Cubic metre', 3 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE code = 'M3' AND deleted_at IS NULL);
INSERT INTO units (code, name, decimals)
    SELECT 'PACK', 'Pack / bag', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE code = 'PACK' AND deleted_at IS NULL);
INSERT INTO material_categories (name)
    SELECT 'Cladding (ACP)' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM material_categories WHERE name = 'Cladding (ACP)' AND deleted_at IS NULL);
INSERT INTO material_categories (name)
    SELECT 'Stainless steel' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM material_categories WHERE name = 'Stainless steel' AND deleted_at IS NULL);
INSERT INTO material_categories (name)
    SELECT 'Tools & consumables' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM material_categories WHERE name = 'Tools & consumables' AND deleted_at IS NULL);
