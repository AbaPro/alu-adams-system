-- Phase 0 core tables (docs/04-DATA-MODEL.md §1)

CREATE TABLE IF NOT EXISTS departments (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120) NOT NULL,
    manager_user_id INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME NULL,
    UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug          VARCHAR(60) NOT NULL,
    name          VARCHAR(120) NOT NULL,
    description   VARCHAR(500) NULL,
    is_super      TINYINT(1) NOT NULL DEFAULT 0,
    is_system     TINYINT(1) NOT NULL DEFAULT 0,
    created_by    INT UNSIGNED NULL,
    updated_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME NULL,
    UNIQUE KEY uq_roles_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                 VARCHAR(150) NOT NULL,
    username             VARCHAR(60) NOT NULL,
    email                VARCHAR(190) NULL,
    phone                VARCHAR(30) NULL,
    job_title            VARCHAR(120) NULL,
    password_hash        VARCHAR(255) NOT NULL,
    role_id              INT UNSIGNED NULL,
    department_id        INT UNSIGNED NULL,
    manager_id           INT UNSIGNED NULL,
    is_active            TINYINT(1) NOT NULL DEFAULT 1,
    ip_exempt            TINYINT(1) NOT NULL DEFAULT 0,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    session_version      INT UNSIGNED NOT NULL DEFAULT 1,
    failed_logins        INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until         DATETIME NULL,
    totp_secret          VARCHAR(255) NULL,
    last_login_at        DATETIME NULL,
    last_login_ip        VARCHAR(45) NULL,
    password_changed_at  DATETIME NULL,
    created_by           INT UNSIGNED NULL,
    updated_by           INT UNSIGNED NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at           DATETIME NULL,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role_id),
    KEY idx_users_department (department_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id),
    CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key`         VARCHAR(120) NOT NULL,
    module        VARCHAR(60) NOT NULL,
    label         VARCHAR(190) NOT NULL,
    is_sensitive  TINYINT(1) NOT NULL DEFAULT 0,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permissions_key (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id        INT UNSIGNED NOT NULL,
    permission_id  INT UNSIGNED NOT NULL,
    scope          VARCHAR(20) NOT NULL DEFAULT 'all',
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_permissions (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    permission_id  INT UNSIGNED NOT NULL,
    effect         VARCHAR(10) NOT NULL DEFAULT 'grant',
    scope          VARCHAR(20) NULL,
    expires_at     DATETIME NULL,
    reason         VARCHAR(500) NULL,
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_permission (user_id, permission_id),
    CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_up_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- project_id FK is added when the projects table exists (Phase 2)
CREATE TABLE IF NOT EXISTS user_project_access (
    user_id     INT UNSIGNED NOT NULL,
    project_id  INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, project_id),
    KEY idx_upa_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ip_whitelist (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cidr        VARCHAR(64) NOT NULL,
    label       VARCHAR(120) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ip_whitelist_cidr (cidr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username    VARCHAR(190) NOT NULL,
    user_id     INT UNSIGNED NULL,
    ip          VARCHAR(45) NOT NULL,
    success     TINYINT(1) NOT NULL,
    reason      VARCHAR(40) NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_attempts_user (username, created_at),
    KEY idx_login_attempts_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NULL,
    ip           VARCHAR(45) NULL,
    entity_type  VARCHAR(60) NOT NULL,
    entity_id    BIGINT UNSIGNED NULL,
    action       VARCHAR(40) NOT NULL,
    before_json  LONGTEXT NULL,
    after_json   LONGTEXT NULL,
    reason       VARCHAR(1000) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_user (user_id, created_at),
    KEY idx_audit_action (action, created_at),
    KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attachments (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type    VARCHAR(60) NOT NULL,
    entity_id      BIGINT UNSIGNED NOT NULL,
    category       VARCHAR(40) NOT NULL DEFAULT 'document',
    disk           VARCHAR(20) NOT NULL DEFAULT 'local',
    path           VARCHAR(500) NOT NULL,
    original_name  VARCHAR(255) NOT NULL,
    mime           VARCHAR(120) NOT NULL,
    size           BIGINT UNSIGNED NOT NULL,
    sha256         CHAR(64) NOT NULL,
    note           VARCHAR(500) NULL,
    uploaded_by    INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     DATETIME NULL,
    deleted_by     INT UNSIGNED NULL,
    KEY idx_attachments_entity (entity_type, entity_id),
    KEY idx_attachments_hash (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    type         VARCHAR(60) NOT NULL,
    severity     VARCHAR(10) NOT NULL DEFAULT 'info',
    title        VARCHAR(255) NOT NULL,
    body         VARCHAR(1000) NULL,
    url          VARCHAR(500) NULL,
    entity_type  VARCHAR(60) NULL,
    entity_id    BIGINT UNSIGNED NULL,
    read_at      DATETIME NULL,
    emailed_at   DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user (user_id, read_at, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_preferences (
    user_id  INT UNSIGNED NOT NULL,
    type     VARCHAR(60) NOT NULL,
    in_app   TINYINT(1) NOT NULL DEFAULT 1,
    email    TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (user_id, type),
    CONSTRAINT fk_np_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alarms (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rule_key          VARCHAR(60) NOT NULL,
    dedupe_key        VARCHAR(190) NOT NULL,
    entity_type       VARCHAR(60) NULL,
    entity_id         BIGINT UNSIGNED NULL,
    severity          VARCHAR(10) NOT NULL DEFAULT 'warning',
    title             VARCHAR(255) NOT NULL,
    url               VARCHAR(500) NULL,
    escalation_level  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    first_raised_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_raised_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_by   INT UNSIGNED NULL,
    acknowledged_at   DATETIME NULL,
    resolved_at       DATETIME NULL,
    UNIQUE KEY uq_alarms_dedupe (dedupe_key),
    KEY idx_alarms_open (resolved_at, severity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_queue (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    to_email    VARCHAR(190) NOT NULL,
    to_name     VARCHAR(150) NULL,
    subject     VARCHAR(255) NOT NULL,
    html        LONGTEXT NOT NULL,
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error  VARCHAR(1000) NULL,
    send_after  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mail_queue_pending (sent_at, send_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cron_jobs (
    `key`         VARCHAR(60) PRIMARY KEY,
    last_run_at   DATETIME NULL,
    last_status   VARCHAR(20) NULL,
    last_message  VARCHAR(1000) NULL,
    locked_until  DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_index (
    entity_type     VARCHAR(60) NOT NULL,
    entity_id       BIGINT UNSIGNED NOT NULL,
    title           VARCHAR(255) NOT NULL,
    subtitle        VARCHAR(255) NULL,
    keywords        TEXT NULL,
    url             VARCHAR(500) NOT NULL,
    permission_key  VARCHAR(120) NOT NULL,
    project_id      INT UNSIGNED NULL,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (entity_type, entity_id),
    FULLTEXT KEY ft_search (title, subtitle, keywords)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saved_filters (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    list_key    VARCHAR(80) NOT NULL,
    name        VARCHAR(120) NOT NULL,
    query_json  TEXT NOT NULL,
    is_default  TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_saved_filters_user (user_id, list_key),
    CONSTRAINT fk_sf_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS number_sequences (
    seq_key     VARCHAR(60) NOT NULL,
    scope       VARCHAR(120) NOT NULL DEFAULT '',
    last_value  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (seq_key, scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS approvals (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type           VARCHAR(60) NOT NULL,
    entity_type    VARCHAR(60) NOT NULL,
    entity_id      BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(255) NOT NULL,
    payload_json   LONGTEXT NULL,
    amount         DECIMAL(15,2) NULL,
    requested_by   INT UNSIGNED NOT NULL,
    reason         VARCHAR(1000) NULL,
    status         VARCHAR(20) NOT NULL DEFAULT 'pending',
    current_step   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    decided_at     DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_approvals_entity (entity_type, entity_id),
    KEY idx_approvals_status (status, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS approval_steps (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    approval_id       BIGINT UNSIGNED NOT NULL,
    step_no           TINYINT UNSIGNED NOT NULL,
    approver_role_id  INT UNSIGNED NULL,
    approver_user_id  INT UNSIGNED NULL,
    status            VARCHAR(20) NOT NULL DEFAULT 'waiting',
    due_at            DATETIME NULL,
    decided_by        INT UNSIGNED NULL,
    decided_at        DATETIME NULL,
    note              VARCHAR(1000) NULL,
    KEY idx_approval_steps_approval (approval_id, step_no),
    KEY idx_approval_steps_pending (status, approver_role_id, approver_user_id),
    CONSTRAINT fk_as_approval FOREIGN KEY (approval_id) REFERENCES approvals (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
