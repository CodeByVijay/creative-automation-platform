-- Apply once to the CreativeOps Studio database before publishing v0.4.8.
ALTER TABLE script_drafts
    ADD COLUMN client_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN working_revision INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN working_content JSON NULL,
    ADD UNIQUE KEY script_draft_client (admin_id, client_key);
