-- Use on an existing Phase 2.2 Studio database. Fresh installations use schema.sql.
-- Each InnoDB ALTER is atomic. The checks allow a retry after either ALTER succeeds.
SET @phase31_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'api_providers' AND COLUMN_NAME = 'chat_protocol'),
    'SELECT ''Provider columns already installed'' AS phase31',
    'ALTER TABLE api_providers
        ADD COLUMN chat_protocol VARCHAR(20) NOT NULL DEFAULT '''' AFTER endpoint,
        ADD COLUMN models_endpoint VARCHAR(255) NOT NULL DEFAULT '''' AFTER chat_protocol'
);
PREPARE phase31 FROM @phase31_sql;
EXECUTE phase31;
DEALLOCATE PREPARE phase31;

SET @phase31_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ai_models' AND COLUMN_NAME = 'temperature'),
    'SELECT ''Model columns already installed'' AS phase31',
    'ALTER TABLE ai_models
        ADD COLUMN temperature DECIMAL(3,2) UNSIGNED NULL AFTER model_code,
        ADD COLUMN max_output_tokens INT UNSIGNED NOT NULL DEFAULT 2500 AFTER temperature,
        ADD COLUMN token_limit_param VARCHAR(24) NOT NULL DEFAULT ''max_tokens'' AFTER max_output_tokens'
);
PREPARE phase31 FROM @phase31_sql;
EXECUTE phase31;
DEALLOCATE PREPARE phase31;
