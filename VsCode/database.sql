CREATE DATABASE IF NOT EXISTS SubZero
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE SubZero;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(60) NOT NULL,
    last_name VARCHAR(60) NOT NULL,
    email VARCHAR(254) NOT NULL,
    organization VARCHAR(100) NOT NULL,
    role ENUM('super_admin', 'field_officer', 'outlet_manager', 'technician') NOT NULL DEFAULT 'field_officer',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freezers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    serial_number VARCHAR(80) NOT NULL,
    location VARCHAR(160) NOT NULL,
    model VARCHAR(100) NULL,
    status ENUM('deployed', 'under_repair') NOT NULL DEFAULT 'deployed',
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_freezers_serial_number (serial_number),
    KEY idx_freezers_created_by_created_at (created_by, created_at),
    CONSTRAINT fk_freezers_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freezer_inspection_schedules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    assigned_to BIGINT UNSIGNED NULL,
    frequency_months TINYINT UNSIGNED NOT NULL DEFAULT 1,
    next_due_date DATE NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_active_inspection_schedule_freezer (freezer_id, is_active),
    KEY idx_inspection_schedules_due (is_active, next_due_date),
    CONSTRAINT fk_inspection_schedules_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_inspection_schedules_assigned_to
        FOREIGN KEY (assigned_to) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_inspection_schedules_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repair_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    reported_by BIGINT UNSIGNED NULL,
    assigned_technician_id BIGINT UNSIGNED NULL,
    assigned_by BIGINT UNSIGNED NULL,
    description TEXT NOT NULL,
    resolution_notes TEXT NULL,
    status ENUM('open', 'under_repair', 'deployed') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assigned_at TIMESTAMP NULL DEFAULT NULL,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_repair_requests_status_created_at (status, created_at),
    KEY idx_repair_requests_reported_by (reported_by, created_at),
    KEY idx_repair_requests_assigned_technician (assigned_technician_id, status),
    CONSTRAINT fk_repair_requests_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_repair_requests_reported_by
        FOREIGN KEY (reported_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_repair_requests_technician
        FOREIGN KEY (assigned_technician_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_repair_requests_assigned_by
        FOREIGN KEY (assigned_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient_id BIGINT UNSIGNED NOT NULL,
    repair_request_id BIGINT UNSIGNED NULL,
    message VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_user_notifications_recipient_created (recipient_id, created_at),
    CONSTRAINT fk_user_notifications_recipient
        FOREIGN KEY (recipient_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_user_notifications_repair
        FOREIGN KEY (repair_request_id) REFERENCES repair_requests (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mobile_api_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_api_tokens_hash (token_hash),
    KEY idx_mobile_api_tokens_user_expiry (user_id, expires_at),
    CONSTRAINT fk_mobile_api_tokens_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
