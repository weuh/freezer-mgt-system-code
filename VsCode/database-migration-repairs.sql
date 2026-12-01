USE SubZero;

ALTER TABLE freezers
    ADD COLUMN status ENUM('deployed', 'under_repair')
    NOT NULL DEFAULT 'deployed'
    AFTER model;

CREATE TABLE IF NOT EXISTS repair_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    reported_by BIGINT UNSIGNED NOT NULL,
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
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_repair_requests_technician
        FOREIGN KEY (assigned_technician_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_repair_requests_assigned_by
        FOREIGN KEY (assigned_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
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
