-- Apply to the Studio database after the Phase 3.1 schema and history upgrades.
SET @phase32_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'api_providers' AND COLUMN_NAME = 'tts_protocol'),
    'SELECT ''TTS protocol already installed'' AS phase32',
    'ALTER TABLE api_providers ADD COLUMN tts_protocol VARCHAR(20) NOT NULL DEFAULT '''''
);
PREPARE phase32 FROM @phase32_sql;
EXECUTE phase32;
DEALLOCATE PREPARE phase32;

SET @phase32_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'voice_configurations' AND COLUMN_NAME = 'tts_settings'),
    'SELECT ''Voice settings already installed'' AS phase32',
    'ALTER TABLE voice_configurations ADD COLUMN tts_settings JSON NULL'
);
PREPARE phase32 FROM @phase32_sql;
EXECUTE phase32;
DEALLOCATE PREPARE phase32;

SET @phase32_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'api_usage_logs' AND COLUMN_NAME = 'model_id' AND IS_NULLABLE = 'NO'),
    'ALTER TABLE api_usage_logs MODIFY COLUMN model_id INT UNSIGNED NULL',
    'SELECT ''Usage model already nullable'' AS phase32'
);
PREPARE phase32 FROM @phase32_sql;
EXECUTE phase32;
DEALLOCATE PREPARE phase32;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('default_tts_voice', '');

CREATE TABLE IF NOT EXISTS voiceover_generations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    draft_id INT UNSIGNED NULL,
    script_version_id INT UNSIGNED NULL,
    usage_id BIGINT UNSIGNED NOT NULL UNIQUE,
    voice_id INT UNSIGNED NOT NULL,
    provider_name VARCHAR(100) NOT NULL,
    voice_name VARCHAR(100) NOT NULL,
    model_code VARCHAR(160) NOT NULL,
    voice_code VARCHAR(160) NOT NULL,
    language VARCHAR(35) NOT NULL,
    kind ENUM('preview', 'voiceover') NOT NULL,
    narration TEXT NOT NULL,
    parameters JSON NOT NULL,
    character_count SMALLINT UNSIGNED NOT NULL,
    target_seconds TINYINT UNSIGNED NOT NULL,
    estimated_cost_inr DECIMAL(18,8) UNSIGNED NOT NULL,
    status ENUM('pending', 'ready', 'failed') NOT NULL DEFAULT 'pending',
    provider_request_id VARCHAR(120) NULL,
    diagnostic VARCHAR(160) NULL,
    audio_file VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
    audio_format VARCHAR(12) NULL,
    audio_bytes INT UNSIGNED NULL,
    duration_seconds DECIMAL(10,3) UNSIGNED NULL,
    selected TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (draft_id, admin_id, kind, id),
    INDEX (admin_id, status, created_at),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id),
    FOREIGN KEY (draft_id) REFERENCES script_drafts(id),
    FOREIGN KEY (script_version_id) REFERENCES script_versions(id),
    FOREIGN KEY (usage_id) REFERENCES api_usage_logs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
