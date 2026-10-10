CREATE TABLE IF NOT EXISTS project_stages (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, stage_key VARCHAR(30) NOT NULL,
 owner_user_id INT UNSIGNED NOT NULL, planned_start DATE NOT NULL, due_at DATE NOT NULL, notes TEXT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'planned', started_at DATETIME NULL, completed_at DATETIME NULL,
 completion_requested_at DATETIME NULL, completed_late TINYINT(1) NOT NULL DEFAULT 0, late_approval_id BIGINT UNSIGNED NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_stage VARCHAR(30) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN stage_key ELSE NULL END) STORED,
 UNIQUE KEY uq_project_stage (project_id,active_stage), KEY idx_stage_due (due_at,status),
 CONSTRAINT fk_stage_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_stage_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
 CONSTRAINT fk_stage_late_approval FOREIGN KEY (late_approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
