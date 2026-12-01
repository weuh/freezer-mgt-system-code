USE SubZero;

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
    KEY idx_inspection_schedules_assigned_to (assigned_to, next_due_date),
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
