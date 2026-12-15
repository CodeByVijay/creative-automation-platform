-- Idempotent upgrade for multi-table Product Source relationships and filters.
-- Fresh installations use schema.sql.
SET @product_rel_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_source_config' AND COLUMN_NAME = 'relation_config'),
    'SELECT ''relation_config column already installed'' AS product_source_upgrade',
    'ALTER TABLE product_source_config ADD COLUMN relation_config TEXT NULL AFTER field_mapping'
);
PREPARE product_rel_stmt FROM @product_rel_sql;
EXECUTE product_rel_stmt;
DEALLOCATE PREPARE product_rel_stmt;
