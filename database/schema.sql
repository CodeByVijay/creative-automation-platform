-- Import into a new, empty CreativeOps database selected by the operator.
-- MySQL 8.x or MariaDB 10.11 / InnoDB. Schema and initial values through Phase 3.3.
CREATE TABLE admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(254) CHARACTER SET ascii NOT NULL UNIQUE,
    password_hash VARCHAR(255) CHARACTER SET ascii NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    attempts SMALLINT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_settings (
    setting_key VARCHAR(60) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_providers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    service_type VARCHAR(16) NOT NULL,
    base_url VARCHAR(512) NOT NULL DEFAULT '',
    endpoint VARCHAR(255) NOT NULL DEFAULT '',
    chat_protocol VARCHAR(20) NOT NULL DEFAULT '',
    tts_protocol VARCHAR(20) NOT NULL DEFAULT '',
    stock_options JSON NULL,
    models_endpoint VARCHAR(255) NOT NULL DEFAULT '',
    video_endpoint VARCHAR(255) NOT NULL DEFAULT '',
    auth_method VARCHAR(12) NOT NULL,
    auth_name VARCHAR(80) NOT NULL DEFAULT '',
    api_key TEXT NULL,
    headers TEXT NULL,
    timeout_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    price_inr DECIMAL(14,6) UNSIGNED NULL,
    price_unit VARCHAR(50) NOT NULL DEFAULT '',
    daily_budget_inr DECIMAL(12,2) UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE (service_type, name),
    INDEX (service_type, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ai_models (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    model_code VARCHAR(160) NOT NULL,
    temperature DECIMAL(3,2) UNSIGNED NULL,
    max_output_tokens INT UNSIGNED NOT NULL DEFAULT 2500,
    token_limit_param VARCHAR(24) NOT NULL DEFAULT 'max_tokens',
    input_inr_per_million DECIMAL(14,6) UNSIGNED NULL,
    output_inr_per_million DECIMAL(14,6) UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE (provider_id, model_code),
    FOREIGN KEY (provider_id) REFERENCES api_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE voice_configurations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    model_code VARCHAR(160) NOT NULL,
    voice_code VARCHAR(160) NOT NULL,
    language VARCHAR(35) NOT NULL,
    gender VARCHAR(12) NOT NULL,
    style VARCHAR(100) NOT NULL DEFAULT '',
    speed DECIMAL(4,2) UNSIGNED NULL,
    pitch_min DECIMAL(5,2) NULL,
    pitch_max DECIMAL(5,2) NULL,
    temperature_min DECIMAL(4,2) UNSIGNED NULL,
    temperature_max DECIMAL(4,2) UNSIGNED NULL,
    sample_rate INT UNSIGNED NULL,
    output_format VARCHAR(12) NOT NULL DEFAULT '',
    inr_per_thousand_chars DECIMAL(14,6) UNSIGNED NULL,
    tts_settings JSON NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE (provider_id, model_code, voice_code, language),
    FOREIGN KEY (provider_id) REFERENCES api_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prompt_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    campaign_type VARCHAR(32) NOT NULL,
    instructions TEXT NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (campaign_type, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE brand_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    business_name VARCHAR(120) NOT NULL DEFAULT '',
    website_url VARCHAR(512) NOT NULL DEFAULT '',
    primary_color CHAR(7) NOT NULL DEFAULT '#1E3A8A',
    secondary_color CHAR(7) NOT NULL DEFAULT '#4F46E5',
    cta VARCHAR(100) NOT NULL DEFAULT 'Shop Now',
    contact VARCHAR(120) NOT NULL DEFAULT '',
    subtitle_style VARCHAR(24) NOT NULL DEFAULT 'modern_bold',
    logo_url VARCHAR(512) NOT NULL DEFAULT '',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_source_config (
    id TINYINT UNSIGNED PRIMARY KEY,
    db_host VARCHAR(253) NOT NULL,
    db_port SMALLINT UNSIGNED NOT NULL,
    db_name VARCHAR(64) NOT NULL,
    db_username VARCHAR(128) NOT NULL,
    db_password TEXT NOT NULL,
    source_name VARCHAR(64) NOT NULL,
    field_mapping TEXT NOT NULL,
    relation_config TEXT NULL,
    image_base_url VARCHAR(512) NOT NULL DEFAULT '',
    website_url VARCHAR(512) NOT NULL DEFAULT '',
    active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_source_drafts (
    id TINYINT UNSIGNED PRIMARY KEY,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    db_password TEXT NULL,
    configuration MEDIUMTEXT NULL,
    catalog_metadata MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO product_source_drafts (id) VALUES (1);

CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NULL,
    event_name VARCHAR(48) NOT NULL,
    record_type VARCHAR(40) NOT NULL,
    record_id INT UNSIGNED NULL,
    changed_fields TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (created_at),
    INDEX (record_type, record_id, created_at),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (setting_key, setting_value) VALUES
    ('video_duration', '35'), ('typical_min', '30'), ('typical_max', '40'),
    ('daily_video_target', '2'), ('monthly_budget_inr', '100.00'), ('aspect_ratio', '9:16'),
    ('video_width', '1080'), ('video_height', '1920'), ('timezone', 'Asia/Kolkata'),
    ('simultaneous_renders', '1'), ('render_schedule', 'nighttime'),
    ('render_start', '01:00'), ('render_end', '05:00'), ('temp_retention_hours', '24'),
    ('media_source', 'catalog_and_stock'), ('media_cache_days', '7'), ('default_tts_voice', '');
INSERT INTO brand_settings (id) VALUES (1);
INSERT INTO api_providers (name, service_type, base_url, endpoint, chat_protocol, models_endpoint, video_endpoint, auth_method, auth_name) VALUES
    ('Auvryn Claude', 'script', 'https://auvryn.online/api/v1', '/chat/completions', 'openai_chat', '/models', '', 'bearer', ''),
    ('Sarvam AI', 'tts', 'https://api.sarvam.ai', '/text-to-speech', '', '', '', 'header', 'api-subscription-key'),
    ('Pixabay', 'stock', 'https://pixabay.com', '/api/', '', '', '/api/videos/', 'query', 'key');
CREATE TABLE IF NOT EXISTS script_drafts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 admin_id INT UNSIGNED NOT NULL,
 title VARCHAR(120) NOT NULL,
 approved TINYINT(1) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 client_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 working_revision INT UNSIGNED NOT NULL DEFAULT 0,
 working_content JSON NULL,
 UNIQUE KEY script_draft_client (admin_id, client_key),
 INDEX (admin_id, updated_at),
 FOREIGN KEY (admin_id) REFERENCES admin_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS script_versions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 draft_id INT UNSIGNED NOT NULL,
 content JSON NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (draft_id,id),
 FOREIGN KEY (draft_id) REFERENCES script_drafts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS api_usage_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 provider_id INT UNSIGNED NOT NULL,
 model_id INT UNSIGNED NULL,
 cost_inr DECIMAL(18,8) UNSIGNED NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'reserved',
 prompt_tokens INT UNSIGNED NULL,
 output_tokens INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (created_at,provider_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE api_providers SET tts_protocol = 'sarvam_rest', price_unit = 'per 1K chars'
    WHERE service_type = 'tts' AND name = 'Sarvam AI';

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

INSERT INTO app_settings (setting_key, setting_value) VALUES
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

UPDATE api_providers SET stock_options=JSON_OBJECT('protocol','pixabay')
    WHERE service_type='stock' AND name='Pixabay';

-- CreativeOps Studio 4.1. Run against the Studio database after Phase 3.3.
CREATE TABLE IF NOT EXISTS render_music (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    title VARCHAR(120) NOT NULL,
    license_note VARCHAR(255) NOT NULL,
    file_name VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    bytes INT UNSIGNED NOT NULL,
    duration DECIMAL(10,3) UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (admin_id, title),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaign_render_preferences (
    draft_id INT UNSIGNED PRIMARY KEY,
    preferences JSON NOT NULL,
    FOREIGN KEY (draft_id) REFERENCES script_drafts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS render_jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    draft_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NOT NULL,
    script_version_id INT UNSIGNED NOT NULL,
    voiceover_id INT UNSIGNED NOT NULL,
    music_id INT UNSIGNED NULL,
    campaign_name VARCHAR(120) NOT NULL,
    aspect_ratio VARCHAR(8) NOT NULL,
    snapshot JSON NOT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status ENUM('scheduled','queued','preparing','rendering','finalizing','completed','failed','cancelled') NOT NULL,
    scheduled_at DATETIME NOT NULL,
    schedule_mode ENUM('now','overnight','custom') NOT NULL,
    window_until DATETIME NULL,
    schedule_window JSON NULL,
    stage VARCHAR(100) NOT NULL DEFAULT '',
    progress TINYINT UNSIGNED NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    worker_slot TINYINT UNSIGNED NULL,
    run_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    heartbeat_at DATETIME NULL,
    error_message VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    output_dir VARCHAR(48) CHARACTER SET ascii NULL,
    output_bytes BIGINT UNSIGNED NULL,
    thumbnail_bytes INT UNSIGNED NULL,
    output_seconds DECIMAL(10,3) UNSIGNED NULL,
    output_width SMALLINT UNSIGNED NULL,
    output_height SMALLINT UNSIGNED NULL,
    processing_ms INT UNSIGNED NULL,
    recorded_cost DECIMAL(18,8) UNSIGNED NULL,
    UNIQUE (admin_id, request_key),
    INDEX (status, scheduled_at, id),
    INDEX (draft_id, id),
    INDEX (admin_id, status, id),
    FOREIGN KEY (draft_id) REFERENCES script_drafts(id),
    FOREIGN KEY (admin_id) REFERENCES admin_users(id),
    FOREIGN KEY (script_version_id) REFERENCES script_versions(id),
    FOREIGN KEY (voiceover_id) REFERENCES voiceover_generations(id),
    FOREIGN KEY (music_id) REFERENCES render_music(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS render_job_media (
    job_id INT UNSIGNED NOT NULL,
    media_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (job_id, media_id),
    INDEX (media_id),
    FOREIGN KEY (job_id) REFERENCES render_jobs(id) ON DELETE CASCADE,
    FOREIGN KEY (media_id) REFERENCES media_assets(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('render_ffmpeg', ''), ('render_ffprobe', ''), ('render_qrencode', ''), ('render_brand_logo', ''),
    ('render_output_folder', 'renders'), ('render_work_folder', 'render-work'),
    ('render_fps', '25'), ('render_video_codec', 'libx264'), ('render_audio_codec', 'aac'),
    ('render_preset', 'veryfast'), ('render_crf', '22'), ('render_audio_kbps', '128'),
    ('render_threads', '1'), ('render_max_seconds', '90'), ('render_timeout', '900'),
    ('render_attempts', '3'), ('render_retry_delay', '5'), ('render_storage_mb', '4096'),
    ('render_free_mb', '256'), ('render_short_video', 'hold'), ('render_fit_color', '#151923'),
    ('render_font', 'Noto Sans Devanagari'), ('render_subtitle_size', '4'),
    ('render_subtitle_color', '#FFFFFF'), ('render_subtitle_background', '#161822'),
    ('render_transition', 'crossfade'), ('render_voice_volume', '100'), ('render_music_volume', '20');
