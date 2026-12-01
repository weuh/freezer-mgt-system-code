USE SubZero;

ALTER TABLE users
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1
    AFTER role;

ALTER TABLE freezers
    DROP FOREIGN KEY fk_freezers_created_by,
    MODIFY COLUMN created_by BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_freezers_created_by_status
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE repair_requests
    DROP FOREIGN KEY fk_repair_requests_reported_by,
    DROP FOREIGN KEY fk_repair_requests_technician,
    DROP FOREIGN KEY fk_repair_requests_assigned_by,
    MODIFY COLUMN reported_by BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_repair_requests_reported_by_status
        FOREIGN KEY (reported_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_repair_requests_technician_status
        FOREIGN KEY (assigned_technician_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_repair_requests_assigned_by_status
        FOREIGN KEY (assigned_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL;
