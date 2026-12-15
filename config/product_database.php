<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once dirname(__DIR__) . '/includes/settings.php';

function product_fields(): array
{
    return [
        'id' => 'Product ID', 'name' => 'Product Name', 'description' => 'Description',
        'category' => 'Category', 'sku' => 'SKU', 'price' => 'Price', 'image' => 'Image',
        'weight' => 'Weight', 'quantity' => 'Quantity',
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

function product_select(PDO $productDb, array $source): string
{
    $mapping = json_decode($source['field_mapping'], true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($mapping) || empty($mapping['id']) || empty($mapping['name']) || !product_identifier($source['source_name'])) {
        throw new InvalidArgumentException('Enter a catalog table or view and map its ID and name columns.');
    }
    $query = $productDb->prepare('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $query->execute([$source['db_name'], $source['source_name']]);
    $columns = $query->fetchAll(PDO::FETCH_COLUMN);
    $select = [];
    foreach ($mapping as $field => $column) {
        if (!isset(product_fields()[$field]) || !is_string($column) || !product_identifier($column) || !in_array($column, $columns, true)) {
            throw new InvalidArgumentException('A mapped column is missing from the selected catalog or unavailable to this account.');
        }
        $select[] = '`' . $column . '` AS `' . $field . '`';
    }
    return 'SELECT ' . implode(', ', $select) . ' FROM `' . $source['source_name'] . '`';
}

function product_catalog(array $source, int $limit = 50): array
{
    $productDb = connect_product_database($source);
    $query = $productDb->prepare(product_select($productDb, $source) . ' ORDER BY `id` LIMIT ?');
    $query->bindValue(1, $limit, PDO::PARAM_INT);
    $query->execute();
    return $query->fetchAll(PDO::FETCH_ASSOC);
}
