ALTER TABLE organizations
    ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
