CREATE TABLE IF NOT EXISTS site_visits (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, zone_id INT UNSIGNED NULL,
 date DATE NOT NULL, visited_by INT UNSIGNED NOT NULL, findings TEXT NULL, measurements_ok TINYINT(1) NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 CONSTRAINT fk_visit_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_visit_zone FOREIGN KEY (zone_id) REFERENCES project_zones(id),
 CONSTRAINT fk_visit_visitor FOREIGN KEY (visited_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS site_measurements (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, site_visit_id INT UNSIGNED NOT NULL, project_item_id INT UNSIGNED NULL,
 location VARCHAR(190) NOT NULL, width_mm DECIMAL(14,3) NOT NULL, height_mm DECIMAL(14,3) NOT NULL,
 qty INT UNSIGNED NOT NULL DEFAULT 1, notes TEXT NULL, expected_width_mm DECIMAL(14,3) NULL, expected_height_mm DECIMAL(14,3) NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_location VARCHAR(190) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN location ELSE NULL END) STORED,
 UNIQUE KEY uq_visit_location (site_visit_id,active_location),
 CONSTRAINT fk_measurement_visit FOREIGN KEY (site_visit_id) REFERENCES site_visits(id),
 CONSTRAINT fk_measurement_output FOREIGN KEY (project_item_id) REFERENCES project_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS submittal_series (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, type VARCHAR(30) NOT NULL,
 number VARCHAR(100) NOT NULL, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, UNIQUE KEY uq_submittal_number (number),
 CONSTRAINT fk_submittal_series_project FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS submittals (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, series_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 0, is_current TINYINT(1) NOT NULL DEFAULT 1, supersedes_id INT UNSIGNED NULL,
 title VARCHAR(190) NOT NULL, consultant VARCHAR(190) NOT NULL, response_due_at DATE NOT NULL, notes TEXT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, internally_approved_at DATETIME NULL,
 submitted_at DATETIME NULL, submitted_by INT UNSIGNED NULL, consultant_comments TEXT NULL,
 consultant_response_date DATE NULL, responded_at DATETIME NULL, responded_by INT UNSIGNED NULL,
 response_requested_at DATETIME NULL, late_approval_id BIGINT UNSIGNED NULL, responded_late TINYINT(1) NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_series INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN is_current=1 AND deleted_at IS NULL THEN series_id ELSE NULL END) STORED,
 UNIQUE KEY uq_submittal_revision (series_id,revision), UNIQUE KEY uq_current_submittal (active_series),
 KEY idx_submittal_due (status,response_due_at),
 CONSTRAINT fk_submittal_series FOREIGN KEY (series_id) REFERENCES submittal_series(id),
 CONSTRAINT fk_submittal_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_submittal_previous FOREIGN KEY (supersedes_id) REFERENCES submittals(id),
 CONSTRAINT fk_submittal_approval FOREIGN KEY (approval_id) REFERENCES approvals(id),
 CONSTRAINT fk_submittal_late_approval FOREIGN KEY (late_approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
