CREATE TABLE IF NOT EXISTS vendors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(190) NOT NULL,
    category VARCHAR(60) NOT NULL,
    commercial_register_no VARCHAR(100) NOT NULL,
    tax_card_no VARCHAR(100) NOT NULL,
    vat_no VARCHAR(100) NULL,
    address TEXT NULL,
    city VARCHAR(120) NULL,
    phone VARCHAR(20) NULL,
    email VARCHAR(190) NULL,
    website VARCHAR(255) NULL,
    payment_terms_days INT UNSIGNED NOT NULL DEFAULT 0,
    credit_limit DECIMAL(15,2) NULL,
    rating TINYINT UNSIGNED NULL,
    is_approved_supplier TINYINT(1) NOT NULL DEFAULT 0,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    active_code VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN code ELSE NULL END) STORED,
    UNIQUE KEY uq_vendors_active_code (active_code),
    KEY idx_vendors_name (name),
    KEY idx_vendors_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contacts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_type VARCHAR(30) NOT NULL DEFAULT 'other',
    owner_id INT UNSIGNED NULL,
    organization VARCHAR(190) NULL,
    name VARCHAR(150) NOT NULL,
    position VARCHAR(120) NULL,
    phone VARCHAR(20) NULL,
    mobile VARCHAR(20) NOT NULL,
    whatsapp VARCHAR(20) NULL,
    email VARCHAR(190) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    primary_owner VARCHAR(100) GENERATED ALWAYS AS (
        CASE WHEN deleted_at IS NULL AND is_primary = 1 AND owner_id IS NOT NULL
             THEN CONCAT(owner_type, ':', owner_id) ELSE NULL END
    ) STORED,
    UNIQUE KEY uq_contacts_primary_owner (primary_owner),
    KEY idx_contacts_owner (owner_type, owner_id),
    KEY idx_contacts_name (name),
    CONSTRAINT chk_contacts_owner CHECK (
        (owner_type = 'other' AND owner_id IS NULL) OR (owner_type <> 'other' AND owner_id IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE systems ADD COLUMN vendor_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_systems_vendor FOREIGN KEY (vendor_id) REFERENCES vendors (id);
