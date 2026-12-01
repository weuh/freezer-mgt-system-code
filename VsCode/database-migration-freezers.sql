USE SubZero;

CREATE TABLE IF NOT EXISTS freezers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    serial_number VARCHAR(80) NOT NULL,
    location VARCHAR(160) NOT NULL,
    model VARCHAR(100) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_freezers_serial_number (serial_number),
    KEY idx_freezers_created_by_created_at (created_by, created_at),
    CONSTRAINT fk_freezers_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
