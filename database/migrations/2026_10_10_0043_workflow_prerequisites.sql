CREATE TABLE mto_submittals (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 mto_id INT UNSIGNED NOT NULL,
 submittal_id INT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_mto_submittal (mto_id, submittal_id),
 FOREIGN KEY (mto_id) REFERENCES mtos(id),
 FOREIGN KEY (submittal_id) REFERENCES submittals(id),
 FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE production_logs ADD COLUMN material_indent_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_production_log_indent FOREIGN KEY (material_indent_id) REFERENCES material_indents(id);

CREATE TABLE purchase_order_collections (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 po_id INT UNSIGNED NOT NULL,
 representative_id INT UNSIGNED NOT NULL,
 reference VARCHAR(190) NOT NULL,
 notes TEXT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 collected_at DATETIME NULL,
 collected_by INT UNSIGNED NULL,
 created_by INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 FOREIGN KEY (po_id) REFERENCES purchase_orders(id),
 FOREIGN KEY (representative_id) REFERENCES users(id),
 FOREIGN KEY (collected_by) REFERENCES users(id),
 FOREIGN KEY (created_by) REFERENCES users(id),
 KEY idx_collection_order (po_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
