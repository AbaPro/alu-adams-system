CREATE TABLE IF NOT EXISTS projects (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(60) NOT NULL, name VARCHAR(190) NOT NULL,
 client_id INT UNSIGNED NOT NULL, sub_client_id INT UNSIGNED NULL,
 project_manager_id INT UNSIGNED NOT NULL, operation_manager_id INT UNSIGNED NULL,
 site_address TEXT NULL, location_map_url VARCHAR(1000) NULL,
 start_date DATE NULL, planned_end_date DATE NULL,
 stage VARCHAR(30) NOT NULL DEFAULT 'estimation', status VARCHAR(30) NOT NULL DEFAULT 'active', notes TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_code VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN code ELSE NULL END) STORED,
 UNIQUE KEY uq_project_code (active_code), KEY idx_project_name (name), KEY idx_project_due (planned_end_date),
 CONSTRAINT fk_project_client FOREIGN KEY (client_id) REFERENCES clients(id),
 CONSTRAINT fk_project_subclient FOREIGN KEY (sub_client_id) REFERENCES clients(id),
 CONSTRAINT fk_project_manager FOREIGN KEY (project_manager_id) REFERENCES users(id),
 CONSTRAINT fk_project_operations FOREIGN KEY (operation_manager_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS project_zones (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL,
 code VARCHAR(60) NOT NULL, name VARCHAR(190) NOT NULL, parent_id INT UNSIGNED NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_code VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN code ELSE NULL END) STORED,
 UNIQUE KEY uq_project_zone (project_id, active_code),
 CONSTRAINT fk_zone_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_zone_parent FOREIGN KEY (parent_id) REFERENCES project_zones(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS project_members (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
 role_in_project VARCHAR(100) NOT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_user INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN user_id ELSE NULL END) STORED,
 UNIQUE KEY uq_project_member (project_id, active_user),
 CONSTRAINT fk_member_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_member_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
