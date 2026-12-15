ALTER TABLE memberships
    ADD COLUMN letter_person_code VARCHAR(100)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_bin
        NULL AFTER address_line_3,
    ADD UNIQUE INDEX memberships_org_letter_person_code_unique
        (organization_id, letter_person_code);
