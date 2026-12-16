-- Apply to the Studio database after Phase 3.2.
SET @phase33 = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='api_providers' AND COLUMN_NAME='stock_options'),
    'SELECT ''Stock options already installed''',
    'ALTER TABLE api_providers ADD COLUMN stock_options JSON NULL'
);
PREPARE phase33 FROM @phase33;
EXECUTE phase33;
DEALLOCATE PREPARE phase33;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('media_max_mb', '25'), ('media_storage_mb', '2048'), ('media_repeat', 'scenes'), ('media_recent_days', '14');

CREATE TABLE IF NOT EXISTS media_assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    provider_id INT UNSIGNED NULL,
    source ENUM('upload','stock','product') NOT NULL,
    source_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind ENUM('image','video') NOT NULL,
    title VARCHAR(160) NOT NULL,
    tags VARCHAR(255) NOT NULL DEFAULT '',
    source_metadata JSON NOT NULL,
    file_name VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    mime VARCHAR(32) CHARACTER SET ascii NOT NULL,
    bytes INT UNSIGNED NOT NULL,
    width INT UNSIGNED NOT NULL,
    height INT UNSIGNED NOT NULL,
    duration DECIMAL(10,3) UNSIGNED NULL,
    approved TINYINT(1) NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (admin_id, source, source_key),
    INDEX (admin_id, active, kind, id),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id),
    FOREIGN KEY (provider_id) REFERENCES api_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaign_media_plans (
    draft_id INT UNSIGNED PRIMARY KEY,
    script_version_id INT UNSIGNED NOT NULL,
    voiceover_id INT UNSIGNED NULL,
    revision INT UNSIGNED NOT NULL,
    target_seconds TINYINT UNSIGNED NOT NULL,
    aspect_ratio VARCHAR(8) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (draft_id) REFERENCES script_drafts(id),
    FOREIGN KEY (script_version_id) REFERENCES script_versions(id),
    FOREIGN KEY (voiceover_id) REFERENCES voiceover_generations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaign_media_scenes (
    draft_id INT UNSIGNED NOT NULL,
    scene_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    starts_at DECIMAL(8,3) UNSIGNED NOT NULL,
    ends_at DECIMAL(8,3) UNSIGNED NOT NULL,
    narration TEXT NOT NULL,
    subtitle VARCHAR(400) NOT NULL,
    visual TEXT NOT NULL,
    keywords VARCHAR(255) NOT NULL,
    products JSON NOT NULL,
    media_id INT UNSIGNED NULL,
    trim_start DECIMAL(10,3) UNSIGNED NULL,
    trim_end DECIMAL(10,3) UNSIGNED NULL,
    fit ENUM('fit','crop') NOT NULL,
    approved TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (draft_id, scene_key),
    UNIQUE (draft_id, position),
    INDEX (media_id, draft_id),
    FOREIGN KEY (draft_id) REFERENCES campaign_media_plans(draft_id),
    FOREIGN KEY (media_id) REFERENCES media_assets(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_search_cache (
    cache_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    kind ENUM('image','video') NOT NULL,
    results JSON NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX (expires_at),
    FOREIGN KEY (provider_id) REFERENCES api_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_usage_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    provider_id INT UNSIGNED NULL,
    account_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    action ENUM('search','cache_hit','download','reuse') NOT NULL,
    status ENUM('pending','success','failed') NOT NULL,
    bytes INT UNSIGNED NULL,
    diagnostic VARCHAR(48) CHARACTER SET ascii NULL,
    retry_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (account_key, action, created_at),
    INDEX (provider_id, action, created_at),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id),
    FOREIGN KEY (provider_id) REFERENCES api_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
