<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once dirname(__DIR__) . '/includes/settings.php';

function product_fields(): array
{
    return [
        'id' => 'Product ID',
        'name' => 'Product Name',
        'description' => 'Description',
        'category' => 'Category',
        'sku' => 'SKU',
        'price' => 'Price',
        'image' => 'Product Image',
        'weight' => 'Weight',
        'quantity' => 'Quantity',
        'availability' => 'Availability',
        'status' => 'Active / Published Status',
        'variant_name' => 'Variant Name',
        'variant_sku' => 'Variant SKU',
        'variant_price' => 'Variant Price',
        'variant_image' => 'Variant Image',
        'variant_weight' => 'Variant Weight',
        'variant_quantity' => 'Variant Quantity',
        'variant_availability' => 'Variant Availability',
        'variant_status' => 'Variant Status',
        'media_id' => 'Image ID',
        'media_url' => 'Image URL / File Path',
        'media_is_primary' => 'Primary Image Flag',
        'media_sort_order' => 'Sort Order',
        'media_alt' => 'Alt Text',
        'media_type' => 'Media Type',
        'attribute_name' => 'Attribute Name',
        'attribute_value' => 'Attribute Value',
    ];
}

/**
 * Resolve a product or gallery image path into a safe HTTP(S) URL using image_base_url.
 */
function product_resolve_image_url(string $rawPath, string $baseUrl = ''): string
{
    $path = trim(str_replace('\\', '/', $rawPath));
    if ($path === '' || preg_match('/\A(?:javascript|data|vbscript):/i', $path)) {
        return '';
    }
    if (preg_match('#\Ahttps?://#i', $path)) {
        return $path;
    }
    if (strpos($path, '//') === 0) {
        return 'https:' . $path;
    }

    $base = trim($baseUrl);
    if ($base === '') {
        return '';
    }
    $base = rtrim($base, '/');
    $cleanPath = ltrim($path, '/');

    // Prevent duplicate base URL when stored without scheme (e.g. cdn.example.com/products/img.jpg).
    $baseNoScheme = ltrim((string) preg_replace('#\Ahttps?://#i', '', $base), '/');
    if ($baseNoScheme !== '' && stripos($cleanPath, $baseNoScheme . '/') === 0) {
        $cleanPath = substr($cleanPath, strlen($baseNoScheme) + 1);
    } else {
        $basePath = trim((string) parse_url($base, PHP_URL_PATH), '/');
        if ($basePath !== '' && stripos($cleanPath, $basePath . '/') === 0) {
            $cleanPath = substr($cleanPath, strlen($basePath) + 1);
        }
    }

    $cleanPath = preg_replace('#/+#', '/', $cleanPath);
    return $cleanPath === '' ? '' : ($base . '/' . ltrim((string) $cleanPath, '/'));
}

function product_is_truthy_flag($value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (int) $value === 1;
    }
    $norm = strtolower(trim((string) $value));
    return in_array($norm, ['1', 'true', 'yes', 'y', 'on', 'primary'], true);
}

function product_relationship_types(): array
{
    return [
        'one_to_one' => 'One-to-One (1:1)',
        'one_to_many' => 'One-to-Many (1:N)',
        'many_to_one' => 'Many-to-One (N:1)',
    ];
}

function product_relationship_roles(): array
{
    return [
        'general' => 'General / Lookup',
        'category' => 'Categories',
        'variants' => 'Variants',
        'media' => 'Media / Images',
        'attributes' => 'Attributes',
        'pricing' => 'Pricing',
        'availability' => 'Availability / Stock',
    ];
}

function product_filter_operators(): array
{
    return [
        '=' => 'Equals (=)',
        '!=' => 'Not equals (!=)',
        '>' => 'Greater than (>)',
        '>=' => 'Greater or equal (>=)',
        '<' => 'Less than (<)',
        '<=' => 'Less or equal (<=)',
        'IS NOT NULL' => 'Is not empty',
        'IS NULL' => 'Is empty',
    ];
}

function product_source(PDO $db): ?array
{
    $query = $db->prepare('SELECT * FROM product_source_config WHERE id = 1');
    $query->execute();
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function product_identifier(string $value): bool
{
    return preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_$-]{0,63}\z/', $value) === 1;
}

function product_allowed_tables(): array
{
    $configured = private_config()['product_allowed_tables'] ?? [];
    if (!is_array($configured)) {
        return [];
    }
    $tables = [];
    foreach ($configured as $table) {
        if (is_string($table) && product_identifier($table)) {
            $tables[] = $table;
        }
    }
    return array_values(array_unique($tables));
}

function product_sensitive_table_name(string $table): bool
{
    $lower = strtolower($table);
    $blocked = [
        'customer', 'order', 'payment', 'invoice', 'transaction', 'user', 'admin',
        'auth', 'session', 'token', 'password', 'billing', 'card', 'address',
        'cart', 'checkout', 'refund', 'wallet', 'ledger', 'payout', 'shipment',
    ];
    foreach ($blocked as $keyword) {
        if (strpos($lower, $keyword) !== false) {
            return true;
        }
    }
    return false;
}

function product_database_connection_error(PDOException $exception): InvalidArgumentException
{
    $driverCode = (int) ($exception->errorInfo[1] ?? 0);
    if (in_array($driverCode, [1045, 1698, 1251, 2054], true)) {
        return new InvalidArgumentException('Invalid database credentials or unsupported authentication plugin. Check the username and password.');
    }
    if ($driverCode === 1044) {
        return new InvalidArgumentException('Insufficient permissions: this MySQL account does not have access to the specified database.');
    }
    if ($driverCode === 1049) {
        return new InvalidArgumentException('Database not found. Check the database name.');
    }
    if (in_array($driverCode, [2002, 2003, 2005, 2006, 2013, 2026], true)) {
        return new InvalidArgumentException('Could not connect to the product database server. Check the host, port and TLS/network settings.');
    }
    $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
    if ($sqlState === '28000') {
        return new InvalidArgumentException('Invalid database credentials. Check the username and password.');
    }
    if ($sqlState === '42000') {
        return new InvalidArgumentException('Insufficient permissions or unknown database. Check the database name and account grants.');
    }
    return new InvalidArgumentException('Could not connect to the product database. Check the host, port, database, username and password.');
}

function connect_product_database(array $source): PDO
{
    $host = $source['db_host'];
    $port = filter_var($source['db_port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if (!preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?\z/', $host) || !$port
        || !product_identifier($source['db_name'])) {
        throw new InvalidArgumentException('Enter a valid database host, port and database name.');
    }
    $ca = null;
    if ($host !== 'localhost' && $host !== '127.0.0.1') {
        $ca = private_config()['product_tls_ca'] ?? '';
        if (!is_string($ca) || !is_readable($ca)) {
            throw new InvalidArgumentException('A trusted TLS certificate bundle is required for remote product databases.');
        }
    }

    // Use TCP even for localhost so the configured port is always respected.
    $address = $host === 'localhost' ? '127.0.0.1' : $host;
    return new PDO('mysql:host=' . $address . ';port=' . $port . ';dbname=' . $source['db_name'] . ';charset=utf8mb4',
        $source['db_username'], decrypted_setting($source['db_password'], 'product-password'), mysql_connection_options(2, $ca));
}

function product_schema_pattern_matches(string $grantSchema, string $database): bool
{
    // Reject unescaped '%' wildcards in schema-level grants.
    if (preg_match('/(?<!\\\\)%/', $grantSchema) === 1) {
        return false;
    }
    // cPanel escapes '_' as '\_' in mysql.db / INFORMATION_SCHEMA.SCHEMA_PRIVILEGES.TABLE_SCHEMA.
    $unescaped = strtr($grantSchema, ['\\_' => '_', '\\%' => '%']);
    return $unescaped === $database;
}

function product_reject_excessive_grant(string $grantee, string $source, string $schema, string $privilege, string $grantable): void
{
    error_log(sprintf(
        'CreativeOps product DB permission rejected [grantee=%s, source=%s, schema=%s, privilege=%s, grantable=%s].',
        $grantee,
        $source,
        $schema,
        $privilege,
        $grantable
    ));
    throw new InvalidArgumentException('Excessive permissions: this MySQL account has write, administrative, or grant privileges. Use a dedicated read-only account with only SELECT permission.');
}

function product_account_grant_mode(PDO $productDb, string $database): array
{
    $identity = $productDb->prepare("SELECT COALESCE(CURRENT_ROLE(), 'NONE') AS active_roles,
        CONCAT(QUOTE(LEFT(CURRENT_USER(), CHAR_LENGTH(CURRENT_USER()) - CHAR_LENGTH(SUBSTRING_INDEX(CURRENT_USER(), '@', -1)) - 1)),
            '@', QUOTE(SUBSTRING_INDEX(CURRENT_USER(), '@', -1))) AS grantee");
    $identity->execute();
    $account = $identity->fetch(PDO::FETCH_ASSOC);
    if (!$account || empty($account['grantee'])) {
        throw new InvalidArgumentException('Unable to verify the MySQL account identity.');
    }
    $grantee = (string) $account['grantee'];
    $activeRoles = strtoupper(trim((string) ($account['active_roles'] ?? 'NONE')));
    if ($activeRoles !== '' && $activeRoles !== 'NONE') {
        error_log(sprintf('CreativeOps product DB permission rejected [grantee=%s, active_roles=%s].', $grantee, $activeRoles));
        throw new InvalidArgumentException('Excessive permissions: disable active MySQL roles and use a dedicated read-only account.');
    }

    $userStmt = $productDb->prepare('SELECT PRIVILEGE_TYPE, IS_GRANTABLE FROM INFORMATION_SCHEMA.USER_PRIVILEGES WHERE GRANTEE = ?');
    $userStmt->execute([$grantee]);
    foreach ($userStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $priv = strtoupper((string) ($row['PRIVILEGE_TYPE'] ?? ''));
        $grantable = strtoupper((string) ($row['IS_GRANTABLE'] ?? 'NO'));
        if ($priv !== 'USAGE' || $grantable === 'YES') {
            product_reject_excessive_grant($grantee, 'USER_PRIVILEGES', '*', $priv, $grantable);
        }
    }

    $hasSchemaSelect = false;
    $schemaStmt = $productDb->prepare('SELECT TABLE_SCHEMA, PRIVILEGE_TYPE, IS_GRANTABLE FROM INFORMATION_SCHEMA.SCHEMA_PRIVILEGES WHERE GRANTEE = ?');
    $schemaStmt->execute([$grantee]);
    foreach ($schemaStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $schema = (string) ($row['TABLE_SCHEMA'] ?? '');
        $priv = strtoupper((string) ($row['PRIVILEGE_TYPE'] ?? ''));
        $grantable = strtoupper((string) ($row['IS_GRANTABLE'] ?? 'NO'));
        if (!product_schema_pattern_matches($schema, $database) || $priv !== 'SELECT' || $grantable === 'YES') {
            product_reject_excessive_grant($grantee, 'SCHEMA_PRIVILEGES', $schema, $priv, $grantable);
        }
        $hasSchemaSelect = true;
    }

    $tableGranted = [];
    foreach (['TABLE_PRIVILEGES', 'COLUMN_PRIVILEGES'] as $privTable) {
        $stmt = $productDb->prepare("SELECT TABLE_SCHEMA, TABLE_NAME, PRIVILEGE_TYPE, IS_GRANTABLE FROM INFORMATION_SCHEMA.$privTable WHERE GRANTEE = ?");
        $stmt->execute([$grantee]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $schema = (string) ($row['TABLE_SCHEMA'] ?? '');
            $tableName = (string) ($row['TABLE_NAME'] ?? '');
            $priv = strtoupper((string) ($row['PRIVILEGE_TYPE'] ?? ''));
            $grantable = strtoupper((string) ($row['IS_GRANTABLE'] ?? 'NO'));
            if ($schema !== $database || $priv !== 'SELECT' || $grantable === 'YES') {
                product_reject_excessive_grant($grantee, $privTable, $schema . '.' . $tableName, $priv, $grantable);
            }
            if (product_identifier($tableName)) {
                $tableGranted[] = $tableName;
            }
        }
    }
    $tableGranted = array_values(array_unique($tableGranted));
    sort($tableGranted, SORT_STRING);

    if (!$hasSchemaSelect && !$tableGranted) {
        error_log(sprintf('CreativeOps product DB permission rejected [grantee=%s, reason=no_select_grant, database=%s].', $grantee, $database));
        throw new InvalidArgumentException('Insufficient permissions: this MySQL account has no SELECT permission on the specified database.');
    }

    return [
        'mode' => $hasSchemaSelect ? 'database' : 'table',
        'table_granted' => $tableGranted,
    ];
}

function product_catalog_sources(PDO $productDb, string $database, ?array $allowedTables = null): array
{
    $grant = product_account_grant_mode($productDb, $database);
    $optionalCeiling = $allowedTables ?? product_allowed_tables();

    if ($grant['mode'] === 'table') {
        $sources = $grant['table_granted'];
    } else {
        // Database-level SELECT (e.g. cPanel): discover the catalog objects dynamically.
        $dbTables = $productDb->prepare("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = ? AND TABLE_TYPE IN ('BASE TABLE', 'VIEW')
            ORDER BY TABLE_NAME");
        $dbTables->execute([$database]);
        $sources = array_filter($dbTables->fetchAll(PDO::FETCH_COLUMN), 'product_identifier');
    }

    if ($optionalCeiling) {
        $sources = array_intersect($sources, $optionalCeiling);
    }

    return array_values(array_filter($sources, static function (string $table): bool {
        return !product_sensitive_table_name($table);
    }));
}

function product_catalog_columns(PDO $productDb, string $database, string $table): array
{
    $query = $productDb->prepare('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
    $query->execute([$database, $table]);
    return array_values(array_filter($query->fetchAll(PDO::FETCH_COLUMN), 'product_identifier'));
}

function product_catalog_columns_map(PDO $productDb, string $database, array $tables): array
{
    $tables = array_values(array_unique(array_filter($tables, 'product_identifier')));
    if (!$tables) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($tables), '?'));
    $query = $productDb->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ($placeholders)
        ORDER BY TABLE_NAME, ORDINAL_POSITION");
    $query->execute(array_merge([$database], $tables));
    $map = [];
    foreach ($tables as $t) {
        $map[$t] = [];
    }
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        if (product_identifier($row['COLUMN_NAME'])) {
            $map[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
        }
    }
    return $map;
}

function product_catalog_foreign_keys(PDO $productDb, string $database, array $tables): array
{
    $tables = array_values(array_unique(array_filter($tables, 'product_identifier')));
    if (count($tables) < 2) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($tables), '?'));
    $query = $productDb->prepare("SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_SCHEMA = ?
            AND TABLE_NAME IN ($placeholders) AND REFERENCED_TABLE_NAME IN ($placeholders)
        ORDER BY TABLE_NAME, COLUMN_NAME");
    $query->execute(array_merge([$database, $database], $tables, $tables));
    $fks = [];
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        if (product_identifier($row['TABLE_NAME']) && product_identifier($row['COLUMN_NAME'])
            && product_identifier($row['REFERENCED_TABLE_NAME']) && product_identifier($row['REFERENCED_COLUMN_NAME'])) {
            $fks[] = [
                'table' => $row['TABLE_NAME'],
                'column' => $row['COLUMN_NAME'],
                'referenced_table' => $row['REFERENCED_TABLE_NAME'],
                'referenced_column' => $row['REFERENCED_COLUMN_NAME'],
            ];
        }
    }
    return $fks;
}

function product_decode_relation_config(?string $raw): ?array
{
    if (!is_string($raw) || trim($raw) === '') {
        return null;
    }
    $decoded = json_decode($raw, true, 32);
    if (!is_array($decoded) || empty($decoded['primary_table'])) {
        return null;
    }
    return $decoded;
}

function product_parse_mapped_field(string $spec, string $defaultTable): array
{
    if (strpos($spec, '.') !== false) {
        $parts = explode('.', $spec, 2);
        return [$parts[0], $parts[1]];
    }
    return [$defaultTable, $spec];
}

function product_sort_relations(string $primaryTable, array $relations): array
{
    $reachable = [$primaryTable => true];
    $remaining = array_values($relations);
    $ordered = [];
    while ($remaining) {
        $progressed = false;
        $nextRemaining = [];
        foreach ($remaining as $rel) {
            if (isset($reachable[$rel['source_table']])) {
                $ordered[] = $rel;
                $reachable[$rel['target_table']] = true;
                $progressed = true;
            } else {
                $nextRemaining[] = $rel;
            }
        }
        if (!$progressed) {
            throw new InvalidArgumentException('Every related table must connect directly or indirectly to the primary product table.');
        }
        $remaining = $nextRemaining;
    }
    return $ordered;
}

function product_validate_multi_config(PDO $productDb, array $source): array
{
    $relConfig = product_decode_relation_config($source['relation_config'] ?? null);
    if (!$relConfig) {
        throw new InvalidArgumentException('Invalid multi-table product source configuration.');
    }
    $mapping = json_decode($source['field_mapping'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($mapping) || empty($mapping['id']) || empty($mapping['name'])) {
        throw new InvalidArgumentException('Map at least Product ID and Product Name.');
    }

    $primaryTable = (string) ($relConfig['primary_table'] ?? '');
    $primaryKey = (string) ($relConfig['primary_key'] ?? '');
    if (!product_identifier($primaryTable) || !product_identifier($primaryKey)) {
        throw new InvalidArgumentException('Select a valid primary product table and primary key column.');
    }

    $approvedTables = $relConfig['approved_tables'] ?? [$primaryTable];
    if (!is_array($approvedTables) || !in_array($primaryTable, $approvedTables, true)) {
        $approvedTables[] = $primaryTable;
    }
    $approvedTables = array_values(array_unique(array_filter(array_map('strval', $approvedTables), 'product_identifier')));

    $availableSources = product_catalog_sources($productDb, $source['db_name']);
    foreach ($approvedTables as $tbl) {
        if (!in_array($tbl, $availableSources, true)) {
            throw new InvalidArgumentException('Approved table "' . $tbl . '" is not permitted or not found in the catalog database.');
        }
    }

    $columnsMap = product_catalog_columns_map($productDb, $source['db_name'], $approvedTables);
    if (empty($columnsMap[$primaryTable]) || !in_array($primaryKey, $columnsMap[$primaryTable], true)) {
        throw new InvalidArgumentException('The primary key column "' . $primaryKey . '" does not exist on "' . $primaryTable . '".');
    }

    $validTypes = product_relationship_types();
    $validRoles = product_relationship_roles();
    $relations = [];
    foreach (($relConfig['relations'] ?? []) as $rel) {
        if (!is_array($rel)) {
            continue;
        }
        $srcTable = (string) ($rel['source_table'] ?? '');
        $srcCol = (string) ($rel['source_column'] ?? '');
        $tgtTable = (string) ($rel['target_table'] ?? '');
        $tgtCol = (string) ($rel['target_column'] ?? '');
        $type = (string) ($rel['type'] ?? 'one_to_many');
        $role = (string) ($rel['role'] ?? 'general');
        if (!in_array($srcTable, $approvedTables, true) || !in_array($tgtTable, $approvedTables, true)
            || !isset($validTypes[$type]) || !isset($validRoles[$role])
            || !in_array($srcCol, $columnsMap[$srcTable] ?? [], true)
            || !in_array($tgtCol, $columnsMap[$tgtTable] ?? [], true)) {
            throw new InvalidArgumentException('Invalid table relationship configuration for "' . $tgtTable . '".');
        }
        if ($srcTable === $tgtTable) {
            throw new InvalidArgumentException('A table cannot relate to itself in this configuration.');
        }
        $relations[] = [
            'source_table' => $srcTable,
            'source_column' => $srcCol,
            'target_table' => $tgtTable,
            'target_column' => $tgtCol,
            'type' => $type,
            'role' => $role,
        ];
    }
    $relations = product_sort_relations($primaryTable, $relations);

    $allowedFields = product_fields();
    $parsedMapping = [];
    foreach ($mapping as $field => $spec) {
        if (!isset($allowedFields[$field]) || !is_string($spec) || $spec === '') {
            throw new InvalidArgumentException('Invalid field mapping entry.');
        }
        [$tbl, $col] = product_parse_mapped_field($spec, $primaryTable);
        if (!in_array($tbl, $approvedTables, true) || !in_array($col, $columnsMap[$tbl] ?? [], true)) {
            throw new InvalidArgumentException('Mapped column "' . $spec . '" is missing or not in approved catalog tables.');
        }
        $parsedMapping[$field] = [$tbl, $col];
    }

    $validOps = product_filter_operators();
    $filters = [];
    foreach (($relConfig['filters'] ?? []) as $flt) {
        if (!is_array($flt)) {
            continue;
        }
        $tbl = (string) ($flt['table'] ?? '');
        $col = (string) ($flt['column'] ?? '');
        $op = (string) ($flt['operator'] ?? '=');
        $val = (string) ($flt['value'] ?? '');
        if (!in_array($tbl, $approvedTables, true) || !in_array($col, $columnsMap[$tbl] ?? [], true) || !isset($validOps[$op])) {
            throw new InvalidArgumentException('Invalid catalog filter configuration.');
        }
        if (!in_array($op, ['IS NULL', 'IS NOT NULL'], true) && $val === '') {
            throw new InvalidArgumentException('Filter value is required for operator "' . $op . '".');
        }
        $filters[] = ['table' => $tbl, 'column' => $col, 'operator' => $op, 'value' => $val];
    }

    return [
        'primary_table' => $primaryTable,
        'primary_key' => $primaryKey,
        'approved_tables' => $approvedTables,
        'relations' => $relations,
        'mapping' => $parsedMapping,
        'filters' => $filters,
    ];
}

function product_build_where_clauses(array $filters, string $table): array
{
    $sql = [];
    $params = [];
    foreach ($filters as $flt) {
        if ($flt['table'] !== $table) {
            continue;
        }
        $colSql = '`' . $flt['column'] . '`';
        if ($flt['operator'] === 'IS NULL' || $flt['operator'] === 'IS NOT NULL') {
            $sql[] = $colSql . ' ' . $flt['operator'];
        } else {
            $sql[] = $colSql . ' ' . $flt['operator'] . ' ?';
            $params[] = $flt['value'];
        }
    }
    return [$sql, $params];
}

function product_catalog_multi(PDO $productDb, array $source, int $limit = 50, array $onlyIds = [], int $offset = 0): array
{
    $cfg = product_validate_multi_config($productDb, $source);
    $primaryTable = $cfg['primary_table'];
    $primaryKey = $cfg['primary_key'];

    // Collect required columns per table so queries stay lean.
    $neededCols = [$primaryTable => [$primaryKey]];
    foreach ($cfg['relations'] as $rel) {
        $neededCols[$rel['source_table']][] = $rel['source_column'];
        $neededCols[$rel['target_table']][] = $rel['target_column'];
    }
    foreach ($cfg['mapping'] as [$tbl, $col]) {
        $neededCols[$tbl][] = $col;
    }
    foreach ($neededCols as $tbl => $cols) {
        $neededCols[$tbl] = array_values(array_unique($cols));
    }

    // 1. Query primary table (with primary filters + optional IDs).
    $selectSql = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $neededCols[$primaryTable]));
    [$whereSql, $whereParams] = product_build_where_clauses($cfg['filters'], $primaryTable);
    if ($onlyIds) {
        $placeholders = implode(', ', array_fill(0, count($onlyIds), '?'));
        $whereSql[] = '`' . $primaryKey . '` IN (' . $placeholders . ')';
        foreach (array_values($onlyIds) as $id) {
            $whereParams[] = (string) $id;
        }
    }
    $sql = 'SELECT ' . $selectSql . ' FROM `' . $primaryTable . '`';
    if ($whereSql) {
        $sql .= ' WHERE ' . implode(' AND ', $whereSql);
    }
    $sql .= ' ORDER BY `' . $primaryKey . '` LIMIT ? OFFSET ?';

    $stmt = $productDb->prepare($sql);
    $idx = 1;
    foreach ($whereParams as $param) {
        $stmt->bindValue($idx++, $param, PDO::PARAM_STR);
    }
    $stmt->bindValue($idx++, max(1, $limit), PDO::PARAM_INT);
    $stmt->bindValue($idx, max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();
    $primaryRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$primaryRows) {
        return [];
    }

    // Track rows per table so nested relations can batch-fetch from intermediate tables.
    $tableRows = [$primaryTable => $primaryRows];
    $relData = []; // [source_table][source_value][rel_index] => target rows

    foreach ($cfg['relations'] as $relIndex => $rel) {
        $srcTable = $rel['source_table'];
        $srcCol = $rel['source_column'];
        $tgtTable = $rel['target_table'];
        $tgtCol = $rel['target_column'];

        $joinKeys = [];
        foreach ($tableRows[$srcTable] ?? [] as $row) {
            $val = $row[$srcCol] ?? null;
            if ($val !== null && $val !== '') {
                $joinKeys[(string) $val] = (string) $val;
            }
        }
        if (!$joinKeys) {
            $tableRows[$tgtTable] = $tableRows[$tgtTable] ?? [];
            continue;
        }

        $tgtColsSql = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $neededCols[$tgtTable] ?? [$tgtCol]));
        $inPlaceholders = implode(', ', array_fill(0, count($joinKeys), '?'));
        [$tgtWhere, $tgtParams] = product_build_where_clauses($cfg['filters'], $tgtTable);
        $tgtSql = 'SELECT ' . $tgtColsSql . ' FROM `' . $tgtTable . '` WHERE `' . $tgtCol . '` IN (' . $inPlaceholders . ')';
        if ($tgtWhere) {
            $tgtSql .= ' AND ' . implode(' AND ', $tgtWhere);
        }

        $tgtStmt = $productDb->prepare($tgtSql);
        $pIdx = 1;
        foreach (array_values($joinKeys) as $k) {
            $tgtStmt->bindValue($pIdx++, $k, PDO::PARAM_STR);
        }
        foreach ($tgtParams as $param) {
            $tgtStmt->bindValue($pIdx++, $param, PDO::PARAM_STR);
        }
        $tgtStmt->execute();
        $fetched = $tgtStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($fetched as $fRow) {
            $tableRows[$tgtTable][] = $fRow;
            $key = (string) ($fRow[$tgtCol] ?? '');
            $relData[$relIndex][$key][] = $fRow;
        }
    }

    // Helper: collect all linked rows for a primary row across direct and nested relations.
    $resolveTree = static function (array $pRow) use ($cfg, $relData, $primaryTable): array {
        $byTable = [$primaryTable => [$pRow]];
        foreach ($cfg['relations'] as $relIndex => $rel) {
            $srcRows = $byTable[$rel['source_table']] ?? [];
            foreach ($srcRows as $sRow) {
                $val = (string) ($sRow[$rel['source_column']] ?? '');
                if ($val === '' || empty($relData[$relIndex][$val])) {
                    continue;
                }
                foreach ($relData[$relIndex][$val] as $tRow) {
                    $byTable[$rel['target_table']][] = $tRow;
                }
            }
        }
        return $byTable;
    };

    $baseUrl = (string) ($source['image_base_url'] ?? '');
    $products = [];
    foreach ($primaryRows as $pRow) {
        $byTable = $resolveTree($pRow);
        $item = [];

        $scalarFields = ['id', 'name', 'description', 'category', 'sku', 'price', 'image', 'weight', 'quantity', 'availability', 'status'];
        foreach ($scalarFields as $field) {
            if (!isset($cfg['mapping'][$field])) {
                continue;
            }
            [$tbl, $col] = $cfg['mapping'][$field];
            $rows = $byTable[$tbl] ?? [];
            if ($field === 'category' && count($rows) > 1) {
                $cats = array_values(array_unique(array_filter(array_map(static fn(array $r): string => trim((string) ($r[$col] ?? '')), $rows))));
                $item[$field] = implode(', ', $cats);
            } elseif ($rows) {
                $val = $rows[0][$col] ?? null;
                if ($field === 'image' && $val !== null) {
                    $resolved = product_resolve_image_url((string) $val, $baseUrl);
                    $item[$field] = $resolved !== '' ? $resolved : null;
                } else {
                    $item[$field] = $val;
                }
            }
        }

        // Variants (grouped from mapped variant_* fields)
        $variantFields = [
            'variant_name' => 'name',
            'variant_sku' => 'sku',
            'variant_price' => 'price',
            'variant_image' => 'image',
            'variant_weight' => 'weight',
            'variant_quantity' => 'quantity',
            'variant_availability' => 'availability',
            'variant_status' => 'status',
        ];
        $variantTable = null;
        foreach ($variantFields as $vf => $_) {
            if (isset($cfg['mapping'][$vf])) {
                $variantTable = $cfg['mapping'][$vf][0];
                break;
            }
        }
        $productImage = $item['image'] ?? '';
        $variants = [];
        if ($variantTable !== null && !empty($byTable[$variantTable])) {
            foreach ($byTable[$variantTable] as $vRow) {
                $vItem = [];
                foreach ($variantFields as $vf => $shortKey) {
                    if (isset($cfg['mapping'][$vf]) && $cfg['mapping'][$vf][0] === $variantTable) {
                        $val = $vRow[$cfg['mapping'][$vf][1]] ?? null;
                        if ($shortKey === 'image' && $val !== null) {
                            $val = product_resolve_image_url((string) $val, $baseUrl);
                        }
                        $vItem[$shortKey] = $val;
                    }
                }
                if ($vItem) {
                    $variants[] = $vItem;
                }
            }
        }
        if ($variants) {
            $item['variants'] = $variants;
            // Fallback scalar values from first variant if product-level price/sku/image isn't mapped.
            foreach (['price', 'sku', 'image', 'weight', 'quantity', 'availability'] as $fallbackKey) {
                if (empty($item[$fallbackKey]) && !empty($variants[0][$fallbackKey])) {
                    $item[$fallbackKey] = $variants[0][$fallbackKey];
                }
            }
        }

        // Media gallery (dedicated media_* fields, legacy image field, and variant images)
        $gallery = [];
        $seenUrls = [];
        $mediaUrlSpec = $cfg['mapping']['media_url'] ?? ($cfg['mapping']['image'] ?? null);
        if ($mediaUrlSpec !== null) {
            [$imgTbl, $imgCol] = $mediaUrlSpec;
            $idCol = (isset($cfg['mapping']['media_id']) && $cfg['mapping']['media_id'][0] === $imgTbl) ? $cfg['mapping']['media_id'][1] : null;
            $primaryCol = (isset($cfg['mapping']['media_is_primary']) && $cfg['mapping']['media_is_primary'][0] === $imgTbl) ? $cfg['mapping']['media_is_primary'][1] : null;
            $sortCol = (isset($cfg['mapping']['media_sort_order']) && $cfg['mapping']['media_sort_order'][0] === $imgTbl) ? $cfg['mapping']['media_sort_order'][1] : null;
            $altCol = (isset($cfg['mapping']['media_alt']) && $cfg['mapping']['media_alt'][0] === $imgTbl) ? $cfg['mapping']['media_alt'][1] : null;
            $typeCol = (isset($cfg['mapping']['media_type']) && $cfg['mapping']['media_type'][0] === $imgTbl) ? $cfg['mapping']['media_type'][1] : null;

            foreach (array_values($byTable[$imgTbl] ?? []) as $idx => $mRow) {
                $resolved = product_resolve_image_url((string) ($mRow[$imgCol] ?? ''), $baseUrl);
                if ($resolved === '') {
                    continue;
                }
                $gallery[] = [
                    'id' => $idCol !== null ? ($mRow[$idCol] ?? null) : null,
                    'url' => $resolved,
                    'is_primary' => $primaryCol !== null ? product_is_truthy_flag($mRow[$primaryCol] ?? false) : false,
                    'sort_order' => ($sortCol !== null && is_numeric($mRow[$sortCol] ?? null)) ? (int) $mRow[$sortCol] : $idx,
                    'alt' => $altCol !== null ? trim((string) ($mRow[$altCol] ?? '')) : '',
                    'type' => $typeCol !== null ? (trim((string) ($mRow[$typeCol] ?? '')) ?: 'image') : 'image',
                    '_order' => $idx,
                ];
            }

            usort($gallery, static function (array $a, array $b): int {
                if ($a['is_primary'] !== $b['is_primary']) {
                    return $a['is_primary'] ? -1 : 1;
                }
                if ($a['sort_order'] !== $b['sort_order']) {
                    return $a['sort_order'] <=> $b['sort_order'];
                }
                return $a['_order'] <=> $b['_order'];
            });
        }

        $dedupedGallery = [];
        foreach ($gallery as $gItem) {
            if (isset($seenUrls[$gItem['url']])) {
                continue;
            }
            $seenUrls[$gItem['url']] = true;
            unset($gItem['_order']);
            $dedupedGallery[] = $gItem;
        }
        $item['product_gallery'] = $dedupedGallery;
        // Include fallback scalar image if mapped on a different table than media_url.
        if (!empty($item['image']) && !isset($seenUrls[(string) $item['image']])) {
            $u = (string) $item['image'];
            $seenUrls[$u] = true;
            $fallback = [
                'id' => null,
                'url' => $u,
                'is_primary' => empty($dedupedGallery),
                'sort_order' => count($dedupedGallery),
                'alt' => '',
                'type' => 'image',
            ];
            $dedupedGallery[] = $fallback;
            if ($productImage !== '') $item['product_gallery'][] = $fallback;
        }
        // Include variant images in the Product Library gallery.
        foreach ($variants as $v) {
            $u = trim((string) ($v['image'] ?? ''));
            if ($u !== '' && !isset($seenUrls[$u])) {
                $seenUrls[$u] = true;
                $dedupedGallery[] = [
                    'id' => null,
                    'url' => $u,
                    'is_primary' => false,
                    'sort_order' => count($dedupedGallery),
                    'alt' => (string) ($v['name'] ?? ''),
                    'type' => 'image',
                ];
            }
        }
        if ($dedupedGallery) {
            $item['image'] = $dedupedGallery[0]['url'];
            $item['gallery'] = $dedupedGallery;
            $item['media'] = array_column($dedupedGallery, 'url');
        }

        // Attributes
        if (isset($cfg['mapping']['attribute_name']) || isset($cfg['mapping']['attribute_value'])) {
            $attrNameSpec = $cfg['mapping']['attribute_name'] ?? null;
            $attrValSpec = $cfg['mapping']['attribute_value'] ?? null;
            $attrs = [];
            if ($attrValSpec) {
                [$valTbl, $valCol] = $attrValSpec;
                $valRows = $byTable[$valTbl] ?? [];
                $nameRows = $attrNameSpec ? ($byTable[$attrNameSpec[0]] ?? []) : [];
                foreach ($valRows as $idxRow => $vRow) {
                    $valText = trim((string) ($vRow[$valCol] ?? ''));
                    if ($valText === '') {
                        continue;
                    }
                    $nameText = '';
                    if ($attrNameSpec) {
                        if ($attrNameSpec[0] === $valTbl) {
                            $nameText = trim((string) ($vRow[$attrNameSpec[1]] ?? ''));
                        } elseif (isset($nameRows[$idxRow][$attrNameSpec[1]])) {
                            $nameText = trim((string) ($nameRows[$idxRow][$attrNameSpec[1]] ?? ''));
                        } elseif (isset($nameRows[0][$attrNameSpec[1]])) {
                            $nameText = trim((string) ($nameRows[0][$attrNameSpec[1]] ?? ''));
                        }
                    }
                    $attrs[] = ['name' => $nameText, 'value' => $valText];
                }
            }
            if ($attrs) {
                $item['attributes'] = $attrs;
            }
        }

        $products[] = $item;
    }

    return $products;
}

function product_select(PDO $productDb, array $source): string
{
    $mapping = json_decode($source['field_mapping'], true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($mapping) || empty($mapping['id']) || empty($mapping['name']) || !product_identifier($source['source_name'])) {
        throw new InvalidArgumentException('Enter a catalog table or view and map its ID and name columns.');
    }
    if (!in_array($source['source_name'], product_catalog_sources($productDb, $source['db_name']), true)) {
        throw new InvalidArgumentException('Select a catalog table or view with a direct SELECT grant.');
    }
    $columns = product_catalog_columns($productDb, $source['db_name'], $source['source_name']);
    $select = [];
    foreach ($mapping as $field => $column) {
        if (!isset(product_fields()[$field]) || !is_string($column)) {
            throw new InvalidArgumentException('A mapped column is missing from the selected catalog or unavailable to this account.');
        }
        [, $colName] = product_parse_mapped_field($column, $source['source_name']);
        if (!product_identifier($colName) || !in_array($colName, $columns, true)) {
            throw new InvalidArgumentException('A mapped column is missing from the selected catalog or unavailable to this account.');
        }
        $select[] = '`' . $colName . '` AS `' . $field . '`';
    }
    return 'SELECT ' . implode(', ', $select) . ' FROM `' . $source['source_name'] . '`';
}

function product_catalog_count(array $source, ?PDO $productDb = null): int
{
    $productDb = $productDb ?? connect_product_database($source);
    if (product_decode_relation_config($source['relation_config'] ?? null) !== null) {
        $cfg = product_validate_multi_config($productDb, $source);
        $primaryTable = $cfg['primary_table'];
        [$whereSql, $whereParams] = product_build_where_clauses($cfg['filters'], $primaryTable);
        $sql = 'SELECT COUNT(*) FROM `' . $primaryTable . '`';
        if ($whereSql) {
            $sql .= ' WHERE ' . implode(' AND ', $whereSql);
        }
        $stmt = $productDb->prepare($sql);
        foreach ($whereParams as $i => $param) {
            $stmt->bindValue($i + 1, $param, PDO::PARAM_STR);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    $sql = product_select($productDb, $source);
    $stmt = $productDb->prepare('SELECT COUNT(*) FROM (' . $sql . ') AS catalog');
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

function product_catalog(array $source, int $limit = 50, ?PDO $productDb = null, array $onlyIds = [], int $offset = 0): array
{
    $productDb = $productDb ?? connect_product_database($source);
    if (product_decode_relation_config($source['relation_config'] ?? null) !== null) {
        return product_catalog_multi($productDb, $source, $limit, $onlyIds, $offset);
    }

    $sql = product_select($productDb, $source);
    if ($onlyIds) {
        $placeholders = implode(', ', array_fill(0, count($onlyIds), '?'));
        $sql = 'SELECT * FROM (' . $sql . ') AS catalog WHERE `id` IN (' . $placeholders . ')';
    }
    $query = $productDb->prepare($sql . ' ORDER BY `id` LIMIT ? OFFSET ?');
    foreach (array_values($onlyIds) as $index => $id) {
        $query->bindValue($index + 1, $id, PDO::PARAM_STR);
    }
    $query->bindValue(count($onlyIds) + 1, max(1, $limit), PDO::PARAM_INT);
    $query->bindValue(count($onlyIds) + 2, max(0, $offset), PDO::PARAM_INT);
    $query->execute();
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $baseUrl = (string) ($source['image_base_url'] ?? '');
    foreach ($rows as &$row) {
        $rawImg = (string) ($row['media_url'] ?? $row['image'] ?? '');
        $resolved = product_resolve_image_url($rawImg, $baseUrl);
        if ($resolved !== '') {
            $row['image'] = $resolved;
            $row['media'] = [$resolved];
            $row['gallery'] = [[
                'id' => $row['media_id'] ?? null,
                'url' => $resolved,
                'is_primary' => true,
                'sort_order' => 0,
                'alt' => trim((string) ($row['media_alt'] ?? '')),
                'type' => trim((string) ($row['media_type'] ?? '')) ?: 'image',
            ]];
        } else {
            $row['image'] = null;
        }
    }
    unset($row);
    return $rows;
}
