USE SubZero;

UPDATE repair_requests
SET status = 'open'
WHERE status = 'reported';

ALTER TABLE repair_requests
    MODIFY COLUMN status ENUM('open', 'under_repair', 'deployed')
    NOT NULL DEFAULT 'open';
