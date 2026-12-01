USE SubZero;

ALTER TABLE users
    ADD COLUMN role ENUM('super_admin', 'field_officer', 'outlet_manager', 'technician')
    NOT NULL DEFAULT 'field_officer'
    AFTER organization;

-- Promote a trusted account once, replacing the email with the administrator's
-- registered address. Do not grant super_admin through public registration.
-- UPDATE users SET role = 'super_admin' WHERE email = 'admin@example.com';
