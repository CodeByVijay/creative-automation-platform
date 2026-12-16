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
