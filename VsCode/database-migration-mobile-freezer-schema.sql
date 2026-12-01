-- Run once after database.sql and database-migration-user-status.sql.
USE SubZero;

CREATE TABLE IF NOT EXISTS roles (
    role_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_name VARCHAR(30) NOT NULL,
    description VARCHAR(150) NOT NULL,
    PRIMARY KEY (role_id),
    UNIQUE KEY uq_roles_name (role_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO roles (role_name, description) VALUES
    ('super_admin', 'Manage the whole system and all records'),
    ('field_officer', 'Register freezers and complete field visits'),
    ('outlet_manager', 'View outlet freezers and report faults'),
    ('technician', 'Handle assigned repair and maintenance work')
ON DUPLICATE KEY UPDATE description = VALUES(description);

CREATE TABLE IF NOT EXISTS permissions (
    permission_id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    permission_code VARCHAR(60) NOT NULL,
    description VARCHAR(150) NOT NULL,
    PRIMARY KEY (permission_id),
    UNIQUE KEY uq_permissions_code (permission_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO permissions (permission_code, description) VALUES
    ('user.manage', 'Manage user accounts and roles'),
    ('region.manage', 'Create and update regions'),
    ('outlet.manage', 'Create and update outlets'),
    ('freezer.manage', 'Register and update freezers'),
    ('freezer.view_assigned', 'View freezers assigned to the user'),
    ('visit.create', 'Complete field visits'),
    ('visit.view_assigned', 'View assigned field visits'),
    ('fault.report', 'Report freezer faults'),
    ('fault.manage', 'Review and manage fault reports'),
    ('alert.view_assigned', 'View relevant freezer alerts'),
    ('alert.acknowledge', 'Acknowledge and resolve alerts'),
    ('maintenance.assign', 'Assign maintenance work'),
    ('maintenance.view_assigned', 'View assigned maintenance work'),
    ('maintenance.update_assigned', 'Update assigned maintenance work'),
    ('device.manage', 'Register and manage mobile devices'),
    ('audit.view', 'View audit records'),
    ('notification.view_own', 'View personal notifications')
ON DUPLICATE KEY UPDATE description = VALUES(description);

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id TINYINT UNSIGNED NOT NULL,
    permission_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_role_permissions_role
        FOREIGN KEY (role_id) REFERENCES roles (role_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_permission
        FOREIGN KEY (permission_id) REFERENCES permissions (permission_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r CROSS JOIN permissions p
WHERE r.role_name = 'super_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r JOIN permissions p ON p.permission_code IN (
    'freezer.manage', 'freezer.view_assigned', 'visit.create',
    'visit.view_assigned', 'fault.report', 'alert.view_assigned',
    'alert.acknowledge', 'notification.view_own'
)
WHERE r.role_name = 'field_officer';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r JOIN permissions p ON p.permission_code IN (
    'freezer.view_assigned', 'fault.report', 'fault.manage',
    'alert.view_assigned', 'alert.acknowledge', 'notification.view_own'
)
WHERE r.role_name = 'outlet_manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r JOIN permissions p ON p.permission_code IN (
    'freezer.view_assigned', 'fault.manage', 'alert.view_assigned',
    'alert.acknowledge', 'maintenance.view_assigned',
    'maintenance.update_assigned', 'notification.view_own'
)
WHERE r.role_name = 'technician';

ALTER TABLE users
    ADD COLUMN role_id TINYINT UNSIGNED NULL AFTER role,
    ADD COLUMN full_name VARCHAR(121)
        GENERATED ALWAYS AS (CONCAT(first_name, ' ', last_name)) STORED AFTER last_name,
    ADD COLUMN phone VARCHAR(20) NULL AFTER email,
    ADD COLUMN reports_to BIGINT UNSIGNED NULL AFTER role_id,
    ADD COLUMN last_login_at DATETIME NULL,
    ADD COLUMN updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

UPDATE users u
JOIN roles r ON BINARY r.role_name = BINARY u.role
SET u.role_id = r.role_id;

ALTER TABLE users
    MODIFY COLUMN role_id TINYINT UNSIGNED NOT NULL,
    ADD KEY idx_users_reports_to (reports_to),
    ADD CONSTRAINT fk_users_role
        FOREIGN KEY (role_id) REFERENCES roles (role_id),
    ADD CONSTRAINT fk_users_reports_to
        FOREIGN KEY (reports_to) REFERENCES users (id)
        ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS regions (
    region_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id INT UNSIGNED NULL,
    region_name VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (region_id),
    KEY idx_regions_parent (parent_id),
    CONSTRAINT fk_regions_parent
        FOREIGN KEY (parent_id) REFERENCES regions (region_id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS outlets (
    outlet_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT UNSIGNED NULL,
    region_id INT UNSIGNED NULL,
    outlet_name VARCHAR(120) NOT NULL,
    owner_name VARCHAR(120) NULL,
    owner_phone VARCHAR(20) NULL,
    address VARCHAR(255) NOT NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (outlet_id),
    KEY idx_outlets_owner (owner_user_id),
    KEY idx_outlets_region (region_id),
    CONSTRAINT fk_outlets_owner
        FOREIGN KEY (owner_user_id) REFERENCES users (id)
        ON DELETE SET NULL,
    CONSTRAINT fk_outlets_region
        FOREIGN KEY (region_id) REFERENCES regions (region_id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS devices (
    device_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    device_token VARCHAR(255) NOT NULL,
    platform ENUM('android', 'ios', 'web') NOT NULL,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (device_id),
    UNIQUE KEY uq_devices_token (device_token),
    KEY idx_devices_user (user_id),
    CONSTRAINT fk_devices_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS freezer_models (
    model_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    manufacturer VARCHAR(80) NOT NULL,
    model_name VARCHAR(80) NOT NULL,
    capacity_litres INT UNSIGNED NULL,
    power_rating_w INT UNSIGNED NULL,
    PRIMARY KEY (model_id),
    UNIQUE KEY uq_freezer_models_name (manufacturer, model_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE freezers
    ADD COLUMN asset_tag VARCHAR(40) NULL,
    ADD COLUMN model_id INT UNSIGNED NULL,
    ADD COLUMN current_outlet_id INT UNSIGNED NULL,
    ADD COLUMN condition_rating ENUM('excellent', 'good', 'fair', 'poor') NULL,
    ADD COLUMN purchase_date DATE NULL,
    ADD COLUMN warranty_expiry DATE NULL,
    ADD COLUMN last_audit_at DATETIME NULL,
    ADD COLUMN updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD UNIQUE KEY uq_freezers_asset_tag (asset_tag),
    ADD KEY idx_freezers_model (model_id),
    ADD KEY idx_freezers_outlet (current_outlet_id),
    ADD CONSTRAINT fk_freezers_model
        FOREIGN KEY (model_id) REFERENCES freezer_models (model_id)
        ON DELETE SET NULL,
    ADD CONSTRAINT fk_freezers_outlet
        FOREIGN KEY (current_outlet_id) REFERENCES outlets (outlet_id)
        ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS freezer_assignments (
    assignment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    outlet_id INT UNSIGNED NOT NULL,
    assigned_by BIGINT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    returned_at DATETIME NULL,
    return_reason VARCHAR(255) NULL,
    agreement_ref VARCHAR(60) NULL,
    PRIMARY KEY (assignment_id),
    KEY idx_assignments_freezer (freezer_id, assigned_at),
    KEY idx_assignments_outlet (outlet_id, assigned_at),
    CONSTRAINT fk_assignments_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id),
    CONSTRAINT fk_assignments_outlet
        FOREIGN KEY (outlet_id) REFERENCES outlets (outlet_id),
    CONSTRAINT fk_assignments_user
        FOREIGN KEY (assigned_by) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS freezer_status_history (
    history_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    old_status VARCHAR(20) NULL,
    new_status VARCHAR(20) NOT NULL,
    changed_by BIGINT UNSIGNED NULL,
    remarks VARCHAR(255) NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_status_history_freezer (freezer_id, changed_at),
    CONSTRAINT fk_status_history_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id),
    CONSTRAINT fk_status_history_user
        FOREIGN KEY (changed_by) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS field_visits (
    visit_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    outlet_id INT UNSIGNED NULL,
    officer_id BIGINT UNSIGNED NULL,
    visit_datetime DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    gps_latitude DECIMAL(10,7) NULL,
    gps_longitude DECIMAL(10,7) NULL,
    freezer_found BOOLEAN NOT NULL DEFAULT FALSE,
    condition_rating ENUM('excellent', 'good', 'fair', 'poor') NULL,
    is_working BOOLEAN NULL,
    temperature_c DECIMAL(4,1) NULL,
    is_stocked_correctly BOOLEAN NULL,
    notes TEXT NULL,
    is_synced BOOLEAN NOT NULL DEFAULT TRUE,
    synced_at DATETIME NULL,
    PRIMARY KEY (visit_id),
    KEY idx_visits_officer_date (officer_id, visit_datetime),
    KEY idx_visits_freezer_date (freezer_id, visit_datetime),
    CONSTRAINT fk_visits_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id),
    CONSTRAINT fk_visits_outlet
        FOREIGN KEY (outlet_id) REFERENCES outlets (outlet_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_visits_officer
        FOREIGN KEY (officer_id) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS visit_photos (
    photo_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    visit_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    caption VARCHAR(120) NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (photo_id),
    CONSTRAINT fk_visit_photos_visit
        FOREIGN KEY (visit_id) REFERENCES field_visits (visit_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fault_reports (
    fault_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    reported_by BIGINT UNSIGNED NULL,
    fault_type ENUM('temperature', 'power', 'mechanical', 'other') NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    status ENUM('open', 'assigned', 'in_progress', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    reported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (fault_id),
    KEY idx_faults_status_priority (status, priority),
    KEY idx_faults_freezer (freezer_id, reported_at),
    CONSTRAINT fk_faults_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id),
    CONSTRAINT fk_faults_reporter
        FOREIGN KEY (reported_by) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS alerts (
    alert_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    freezer_id BIGINT UNSIGNED NOT NULL,
    outlet_id INT UNSIGNED NULL,
    alert_type ENUM('temperature', 'power', 'door', 'device', 'other') NOT NULL,
    anomaly_type ENUM('low', 'high', 'offline', 'failure', 'other') NOT NULL,
    detected_value DECIMAL(6,2) NULL,
    source ENUM('device', 'field_visit', 'manual') NOT NULL DEFAULT 'device',
    severity ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
    message VARCHAR(255) NOT NULL,
    is_resolved BOOLEAN NOT NULL DEFAULT FALSE,
    acknowledged_by BIGINT UNSIGNED NULL,
    acknowledged_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    PRIMARY KEY (alert_id),
    KEY idx_alerts_open (is_resolved, severity, created_at),
    KEY idx_alerts_freezer (freezer_id, created_at),
    CONSTRAINT fk_alerts_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id),
    CONSTRAINT fk_alerts_outlet
        FOREIGN KEY (outlet_id) REFERENCES outlets (outlet_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_alerts_acknowledged_by
        FOREIGN KEY (acknowledged_by) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS maintenance_jobs (
    job_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fault_id INT UNSIGNED NULL,
    alert_id INT UNSIGNED NULL,
    freezer_id BIGINT UNSIGNED NOT NULL,
    assigned_by BIGINT UNSIGNED NULL,
    technician_id BIGINT UNSIGNED NULL,
    job_type VARCHAR(60) NOT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    scheduled_date DATE NULL,
    assigned_at DATETIME NULL,
    acknowledged_at DATETIME NULL,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,
    status ENUM('open', 'assigned', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'open',
    work_done TEXT NULL,
    parts_used VARCHAR(255) NULL,
    cost DECIMAL(10,2) NULL,
    PRIMARY KEY (job_id),
    KEY idx_jobs_technician_status (technician_id, status),
    KEY idx_jobs_schedule (scheduled_date, status),
    CONSTRAINT fk_jobs_fault
        FOREIGN KEY (fault_id) REFERENCES fault_reports (fault_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_jobs_alert
        FOREIGN KEY (alert_id) REFERENCES alerts (alert_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_jobs_freezer
        FOREIGN KEY (freezer_id) REFERENCES freezers (id),
    CONSTRAINT fk_jobs_assigned_by
        FOREIGN KEY (assigned_by) REFERENCES users (id)
        ON DELETE SET NULL,
    CONSTRAINT fk_jobs_technician
        FOREIGN KEY (technician_id) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
    notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    alert_id INT UNSIGNED NULL,
    job_id INT UNSIGNED NULL,
    title VARCHAR(100) NOT NULL,
    body VARCHAR(255) NOT NULL,
    channel ENUM('in_app', 'email', 'sms', 'push') NOT NULL DEFAULT 'in_app',
    recipient_phone VARCHAR(20) NULL,
    delivery_status ENUM('pending', 'sent', 'failed', 'read') NOT NULL DEFAULT 'pending',
    provider_message_id VARCHAR(80) NULL,
    error_message VARCHAR(255) NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    sent_at DATETIME NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_user (user_id, created_at),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL,
    CONSTRAINT fk_notifications_alert
        FOREIGN KEY (alert_id) REFERENCES alerts (alert_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_notifications_job
        FOREIGN KEY (job_id) REFERENCES maintenance_jobs (job_id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
    log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    table_name VARCHAR(60) NOT NULL,
    record_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_audit_user_date (user_id, created_at),
    KEY idx_audit_record (table_name, record_id),
    CONSTRAINT fk_audit_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELIMITER //

CREATE TRIGGER users_role_before_insert
BEFORE INSERT ON users
FOR EACH ROW
BEGIN
    SET NEW.role_id = (SELECT role_id FROM roles WHERE BINARY role_name = BINARY NEW.role LIMIT 1);
END//

CREATE TRIGGER users_role_before_update
BEFORE UPDATE ON users
FOR EACH ROW
BEGIN
    IF NEW.role <> OLD.role THEN
        SET NEW.role_id = (SELECT role_id FROM roles WHERE BINARY role_name = BINARY NEW.role LIMIT 1);
    ELSEIF NEW.role_id <> OLD.role_id THEN
        SET NEW.role = (SELECT role_name FROM roles WHERE role_id = NEW.role_id LIMIT 1);
    END IF;
END//

DELIMITER ;
