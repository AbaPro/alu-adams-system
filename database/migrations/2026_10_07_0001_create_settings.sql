-- Settings store (docs/07-SETTINGS.md). Other core tables follow in Phase 0.
CREATE TABLE IF NOT EXISTS settings (
    `key`        VARCHAR(120) PRIMARY KEY,
    `value`      LONGTEXT NULL,
    `type`       VARCHAR(20) NOT NULL DEFAULT 'string',
    `group`      VARCHAR(60) NOT NULL,
    is_secret    TINYINT(1) NOT NULL DEFAULT 0,
    updated_by   INT UNSIGNED NULL,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings_history (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key  VARCHAR(120) NOT NULL,
    old_value    LONGTEXT NULL,
    new_value    LONGTEXT NULL,
    changed_by   INT UNSIGNED NULL,
    reason       VARCHAR(500) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_settings_history_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`, `type`, `group`) VALUES
('company.name', 'ALU ADAMS', 'string', 'company'),
('app.default_locale', 'en', 'string', 'localization'),
('app.timezone', 'Africa/Cairo', 'string', 'localization'),
('app.date_format', 'd-M-Y', 'string', 'localization'),
('finance.currency', 'EGP', 'string', 'localization'),
('finance.vat_rate', '14', 'decimal', 'localization'),
('budget.warn_pct', '80', 'int', 'budget'),
('budget.block_at_pct', '100', 'int', 'budget'),
('lists.default_page_size', '25', 'int', 'lists'),
('storage.driver', 'local', 'string', 'storage'),
('security.ip_whitelist_enabled', '0', 'bool', 'security');
