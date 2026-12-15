-- Run in the Studio database to add persistent Product Source drafts.
CREATE TABLE IF NOT EXISTS product_source_drafts (
    id TINYINT UNSIGNED PRIMARY KEY,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    db_password TEXT NULL,
    configuration MEDIUMTEXT NULL,
    catalog_metadata MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO product_source_drafts (id) VALUES (1) ON DUPLICATE KEY UPDATE id = 1;
