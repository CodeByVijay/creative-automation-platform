<?php
require_once __DIR__ . '/../config/product_database.php';
$admin = require_admin();
$db = main_database();
$error = '';
$inspectMessage = '';
$fields = product_fields();
$relTypes = product_relationship_types();
$relRoles = product_relationship_roles();
$filterOps = product_filter_operators();

$source = product_source($db) ?? [];
$savedRelConfig = product_decode_relation_config($source['relation_config'] ?? null);

$form = [
    'db_host' => $source['db_host'] ?? '',
    'db_port' => $source['db_port'] ?? 3306,
    'db_name' => $source['db_name'] ?? '',
    'db_username' => $source['db_username'] ?? '',
    'source_name' => $savedRelConfig['primary_table'] ?? ($source['source_name'] ?? ''),
    'primary_key' => $savedRelConfig['primary_key'] ?? 'id',
    'image_base_url' => $source['image_base_url'] ?? '',
    'website_url' => $source['website_url'] ?? '',
];

$mapping = json_decode($source['field_mapping'] ?? '{}', true);
if (!is_array($mapping)) {
    $mapping = [];
}

$selectedRelated = [];
if ($savedRelConfig && !empty($savedRelConfig['approved_tables'])) {
    foreach ($savedRelConfig['approved_tables'] as $tbl) {
        if ($tbl !== $form['source_name']) {
            $selectedRelated[] = (string) $tbl;
        }
    }
}
$relations = is_array($savedRelConfig['relations'] ?? null) ? $savedRelConfig['relations'] : [];
$filters = is_array($savedRelConfig['filters'] ?? null) ? $savedRelConfig['filters'] : [];

$availableTables = [];
$columnsMap = [];
$suggestedFks = [];
$previewRows = [];
$catalogStatusError = '';
$grantMode = '';

function parse_posted_relations(): array
{
    $srcTables = $_POST['rel_source_table'] ?? [];
    $srcCols = $_POST['rel_source_column'] ?? [];
    $types = $_POST['rel_type'] ?? [];
    $tgtTables = $_POST['rel_target_table'] ?? [];
    $tgtCols = $_POST['rel_target_column'] ?? [];
    $roles = $_POST['rel_role'] ?? [];
    if (!is_array($srcTables)) {
        return [];
    }
    $out = [];
    foreach ($srcTables as $i => $srcTbl) {
        $srcTbl = trim((string) $srcTbl);
        $tgtTbl = trim((string) ($tgtTables[$i] ?? ''));
        $srcCol = trim((string) ($srcCols[$i] ?? ''));
        $tgtCol = trim((string) ($tgtCols[$i] ?? ''));
        if ($srcTbl === '' && $tgtTbl === '' && $srcCol === '' && $tgtCol === '') {
            continue;
        }
        $out[] = [
            'source_table' => $srcTbl,
            'source_column' => $srcCol,
            'type' => trim((string) ($types[$i] ?? 'one_to_many')),
            'target_table' => $tgtTbl,
            'target_column' => $tgtCol,
            'role' => trim((string) ($roles[$i] ?? 'general')),
        ];
    }
    return $out;
}

function parse_posted_filters(): array
{
    $tables = $_POST['flt_table'] ?? [];
    $cols = $_POST['flt_column'] ?? [];
    $ops = $_POST['flt_operator'] ?? [];
    $vals = $_POST['flt_value'] ?? [];
    if (!is_array($tables)) {
        return [];
    }
    $out = [];
    foreach ($tables as $i => $tbl) {
        $tbl = trim((string) $tbl);
        $col = trim((string) ($cols[$i] ?? ''));
        $op = trim((string) ($ops[$i] ?? '='));
        $val = trim((string) ($vals[$i] ?? ''));
        if ($tbl === '' && $col === '' && $val === '') {
            continue;
        }
        $out[] = [
            'table' => $tbl,
            'column' => $col,
            'operator' => $op,
            'value' => $val,
        ];
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_value('action');
    try {
        if ($action === 'disconnect') {
            $db->beginTransaction();
            $lock = $db->prepare('SELECT active FROM product_source_config WHERE id = 1 FOR UPDATE');
            $lock->execute();
            if ($lock->fetchColumn()) {
                $db->prepare('UPDATE product_source_config SET active = 0 WHERE id = 1')->execute();
                audit_change($db, (int) $admin['id'], 'disconnected', 'product_source', 1, ['active']);
            }
            $db->commit();
            unset($_SESSION['product_source_draft']);
            flash_success('Product source disconnected.');
            redirect_to('settings/product_source.php');
        }

        $form['db_host'] = setting_text('db_host', 'Database host', 253);
        $form['db_port'] = setting_integer('db_port', 'Database port', 1, 65535);
        $form['db_name'] = setting_text('db_name', 'Database name', 64);
        $form['db_username'] = setting_text('db_username', 'Database username', 128);
        $form['source_name'] = setting_text('source_name', 'Primary product table or view', 64, $action !== 'inspect');
        $form['primary_key'] = setting_text('primary_key', 'Primary key column', 64, false) ?: 'id';
        $form['image_base_url'] = setting_text('image_base_url', 'Product image base URL', 512, false);
        $form['website_url'] = setting_text('website_url', 'Business website URL', 512, false);

        $rawRelated = $_POST['related_tables'] ?? [];
        $selectedRelated = is_array($rawRelated)
            ? array_values(array_unique(array_filter(array_map('strval', $rawRelated), static fn(string $t): bool => $t !== '' && $t !== $form['source_name'] && product_identifier($t))))
            : [];
        $relations = parse_posted_relations();
        $filters = parse_posted_filters();

        $mapping = [];
        foreach ($fields as $key => $label) {
            $column = setting_text('field_' . $key, $label . ' column', 129, false);
            if ($column !== '') {
                [$mTbl, $mCol] = product_parse_mapped_field($column, $form['source_name']);
                if (!product_identifier($mTbl) || !product_identifier($mCol)) {
                    throw new InvalidArgumentException('Enter a valid column mapping for ' . $label . '.');
                }
                $mapping[$key] = $column;
            }
        }

        $password = post_value('db_password');
        if (strlen($password) > 1024 || strpos($password, "\0") !== false) {
            throw new InvalidArgumentException('Enter a valid database password.');
        }
        $connection = array_intersect_key($form, array_flip(['db_host', 'db_port', 'db_name', 'db_username']));
        $draft = $_SESSION['product_source_draft'] ?? [];
        $matchesDraft = ($draft['expires'] ?? 0) > time() && $draft['connection'] === $connection;
        $usesSavedPassword = false;
        if ($password !== '') {
            $effectivePassword = encrypted_setting($password, 'product-password');
        } elseif ($matchesDraft) {
            $effectivePassword = $draft['password'];
        } elseif (!empty($source['db_password']) && !changed_fields($source, $connection)) {
            $effectivePassword = $source['db_password'];
            $usesSavedPassword = true;
        } else {
            throw new InvalidArgumentException('Enter the password for this product database account.');
        }

        try {
            $productDb = connect_product_database($form + ['db_password' => $effectivePassword]);
        } catch (PDOException $exception) {
            throw product_database_connection_error($exception);
        }
        try {
            $grantInfo = product_account_grant_mode($productDb, $form['db_name']);
            $grantMode = $grantInfo['mode'];
            $availableTables = product_catalog_sources($productDb, $form['db_name']);
        } catch (PDOException $exception) {
            throw new InvalidArgumentException('Insufficient permissions to inspect catalog metadata on this database.');
        }
        if (!$availableTables) {
            throw new InvalidArgumentException('No eligible catalog tables or views were found for this account.');
        }
        if (!$usesSavedPassword) {
            $_SESSION['product_source_draft'] = [
                'connection' => $connection, 'password' => $effectivePassword, 'expires' => time() + 600,
            ];
        }

        if ($action === 'inspect' && $form['source_name'] === '' && count($availableTables) === 1) {
            $form['source_name'] = $availableTables[0];
        }
        $approvedTables = [];
        if ($form['source_name'] !== '') {
            if (!in_array($form['source_name'], $availableTables, true)) {
                throw new InvalidArgumentException('Select an approved primary table or view from the catalog list.');
            }
            $approvedTables = [$form['source_name']];
            foreach ($selectedRelated as $relTbl) {
                if (!in_array($relTbl, $availableTables, true)) {
                    throw new InvalidArgumentException('Related table "' . $relTbl . '" is not in the approved catalog list.');
                }
                $approvedTables[] = $relTbl;
            }
            $approvedTables = array_values(array_unique($approvedTables));
            $columnsMap = product_catalog_columns_map($productDb, $form['db_name'], $approvedTables);
            $suggestedFks = product_catalog_foreign_keys($productDb, $form['db_name'], $approvedTables);

            // Auto-suggest relationships on inspect if user selected related tables and hasn't added relations yet.
            if ($action === 'inspect' && !$relations && $suggestedFks) {
                foreach ($suggestedFks as $fk) {
                    if ($fk['referenced_table'] === $form['source_name']) {
                        $relations[] = [
                            'source_table' => $fk['referenced_table'],
                            'source_column' => $fk['referenced_column'],
                            'target_table' => $fk['table'],
                            'target_column' => $fk['column'],
                            'type' => 'one_to_many',
                            'role' => 'general',
                        ];
                    } elseif ($fk['table'] === $form['source_name']) {
                        $relations[] = [
                            'source_table' => $fk['table'],
                            'source_column' => $fk['column'],
                            'target_table' => $fk['referenced_table'],
                            'target_column' => $fk['referenced_column'],
                            'type' => 'many_to_one',
                            'role' => 'general',
                        ];
                    }
                }
            }
        }

        $isMulti = count($approvedTables) > 1 || count($relations) > 0 || count($filters) > 0;
        $relationConfigJson = $isMulti ? json_encode([
            'primary_table' => $form['source_name'],
            'primary_key' => $form['primary_key'],
            'approved_tables' => $approvedTables,
            'relations' => $relations,
            'filters' => $filters,
        ], JSON_THROW_ON_ERROR) : null;

        if ($action === 'inspect') {
            $inspectMessage = $columnsMap
                ? 'Metadata loaded for ' . count($approvedTables) . ' table(s). Configure relationships, field mappings and filters below.'
                : 'Database connection verified. Select your primary and related tables in Step 2, then load metadata.';
        } elseif ($action === 'preview') {
            $previewValues = $form + [
                'db_password' => $effectivePassword,
                'field_mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
                'relation_config' => $relationConfigJson,
            ];
            $previewRows = product_catalog($previewValues, 5, $productDb);
            $inspectMessage = 'Preview loaded (' . count($previewRows) . ' sample product(s)). Review and click Verify and Save when ready.';
        } else {
            $form['image_base_url'] = public_https_url($form['image_base_url'], 'Product image base URL');
            $form['website_url'] = public_https_url($form['website_url'], 'Business website URL');
            $values = [
                'db_host' => $form['db_host'],
                'db_port' => $form['db_port'],
                'db_name' => $form['db_name'],
                'db_username' => $form['db_username'],
                'db_password' => $effectivePassword,
                'source_name' => $form['source_name'],
                'field_mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
                'relation_config' => $relationConfigJson,
                'image_base_url' => $form['image_base_url'],
                'website_url' => $form['website_url'],
                'active' => 1,
            ];
            try {
                product_catalog($values, 5, $productDb);
            } catch (PDOException $exception) {
                throw new InvalidArgumentException('Unable to read the mapped tables or columns. Check grants, join keys and filters.');
            }

            $db->beginTransaction();
            $lock = $db->prepare('SELECT * FROM product_source_config WHERE id = 1 FOR UPDATE');
            $lock->execute();
            $previous = $lock->fetch(PDO::FETCH_ASSOC) ?: [];
            if ($usesSavedPassword && ($previous['db_password'] ?? '') !== $effectivePassword) {
                throw new InvalidArgumentException('The saved source changed. Reload and review it before saving.');
            }
            $changed = changed_fields($previous, $values);
            if ($changed) {
                if ($previous) {
                    $save = $db->prepare('UPDATE product_source_config SET db_host = :db_host, db_port = :db_port, db_name = :db_name,
                        db_username = :db_username, db_password = :db_password, source_name = :source_name, field_mapping = :field_mapping,
                        relation_config = :relation_config, image_base_url = :image_base_url, website_url = :website_url, active = :active WHERE id = 1');
                } else {
                    $save = $db->prepare('INSERT INTO product_source_config (id, db_host, db_port, db_name, db_username,
                        db_password, source_name, field_mapping, relation_config, image_base_url, website_url, active) VALUES
                        (1, :db_host, :db_port, :db_name, :db_username, :db_password, :source_name, :field_mapping, :relation_config, :image_base_url, :website_url, :active)');
                }
                $save->execute($values);
                audit_change($db, (int) $admin['id'], $previous ? 'updated' : 'created', 'product_source', 1, $changed);
            }
            $db->commit();
            unset($_SESSION['product_source_draft']);
            flash_success('Product source verified and saved.');
            redirect_to('settings/product_source.php');
        }
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = settings_error($exception);
    }
} else {
    unset($_SESSION['product_source_draft']);
    if (!empty($source['active'])) {
        try {
            $productDb = connect_product_database($source);
            $grantMode = product_account_grant_mode($productDb, $source['db_name'])['mode'];
            $availableTables = product_catalog_sources($productDb, $source['db_name']);
            $approvedTables = $savedRelConfig['approved_tables'] ?? [$form['source_name']];
            $approvedTables = array_values(array_intersect($approvedTables, $availableTables));
            if ($approvedTables) {
                $columnsMap = product_catalog_columns_map($productDb, $source['db_name'], $approvedTables);
                $suggestedFks = product_catalog_foreign_keys($productDb, $source['db_name'], $approvedTables);
            }
            $previewRows = product_catalog($source, 5, $productDb);
        } catch (InvalidArgumentException $exception) {
            $catalogStatusError = $exception->getMessage();
        } catch (PDOException $exception) {
            $catalogStatusError = product_database_connection_error($exception)->getMessage();
        } catch (Throwable $exception) {
            $catalogStatusError = 'The product database is currently unavailable. Check the saved connection details.';
        }
    }
}

$activeTablesForMapping = array_values(array_unique(array_filter(array_merge([$form['source_name']], $selectedRelated))));
$coreFields = ['id', 'name', 'description', 'category', 'sku', 'price', 'image', 'weight', 'quantity', 'availability', 'status'];
$variantFields = ['variant_name', 'variant_sku', 'variant_price', 'variant_image', 'variant_weight', 'variant_quantity', 'variant_availability', 'variant_status'];
$attributeFields = ['attribute_name', 'attribute_value'];

$pageTitle = 'Product Source';
$pageSubtitle = 'Connect a single-table or multi-table read-only product catalog in 6 steps';
$activePage = 'set_product';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
if ($inspectMessage !== ''): ?>
    <div class="alert alert-success small" role="status"><?= e($inspectMessage) ?></div>
<?php endif;
if ($catalogStatusError !== ''): ?>
    <div class="alert alert-warning small" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= e($catalogStatusError) ?></div>
<?php endif;
if ($grantMode === 'database'): ?>
    <div class="alert alert-info small" role="status">
        <i class="bi bi-shield-exclamation me-1"></i>
        <strong>Database-level SELECT detected (cPanel mode):</strong> Studio restricts metadata and queries to your approved tables below, and excludes sensitive table names by default. For true database-level isolation, use table-level <code>SELECT</code> grants or a dedicated catalog database.
    </div>
<?php endif; ?>

<form method="post" class="d-flex flex-column gap-4" id="productSourceForm">
    <?php csrf_field(); ?>

    <!-- Step 1: Connect Database -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">1. Connect Database (Read-Only)</h2>
                <small class="text-muted">Use a dedicated MySQL account with only SELECT permission.</small>
            </div>
            <span class="co-badge <?= !empty($source['active']) ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $catalogStatusError !== '' ? 'Unavailable' : (!empty($source['active']) ? 'Enabled' : 'Disconnected') ?></span>
        </div>
        <div class="co-card-body row g-3">
            <?php
            settings_input('db_host', 'Database Host *', $form['db_host'], 'text', 'maxlength="253" required placeholder="127.0.0.1"');
            settings_input('db_port', 'Database Port *', $form['db_port'], 'number', 'min="1" max="65535" required');
            settings_input('db_name', 'Database Name *', $form['db_name'], 'text', 'maxlength="64" required placeholder="ecommerce_catalog"');
            settings_input('db_username', 'Read-Only Username *', $form['db_username'], 'text', 'maxlength="128" required placeholder="catalog_ro"');
            settings_input('db_password', 'Database Password', '', 'password', 'maxlength="1024" autocomplete="new-password" placeholder="Enter read-only password"',
                isset($_SESSION['product_source_draft']) ? 'Password available for this setup session. Leave blank to continue.' :
                    ($source ? '•••••••• Saved. Re-enter if changing connection details.' : 'Enter the password for the read-only account.'));
            settings_input('image_base_url', 'Product Image Base URL (Optional)', $form['image_base_url'], 'url', 'maxlength="512" placeholder="https://cdn.example.com/products/"', 'Prepended to relative product or variant image paths.');
            settings_input('website_url', 'Business Website URL (Optional)', $form['website_url'], 'url', 'maxlength="512" placeholder="https://example.com"');
            ?>
            <div class="col-12">
                <button type="submit" name="action" value="inspect" class="btn btn-outline-secondary btn-sm" formnovalidate>
                    <i class="bi bi-database-check me-1"></i>Load Tables &amp; Metadata
                </button>
            </div>
        </div>
    </div>

    <!-- Step 2: Select Tables -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">2. Select Tables</h2>
                <small class="text-muted">Choose your primary product table (or single catalog view) and any related tables.</small>
            </div>
        </div>
        <div class="co-card-body row g-3">
            <?php if ($availableTables): ?>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="source_name">Primary Product Table or View *</label>
                    <select class="form-select" id="source_name" name="source_name" required>
                        <option value="">-- Select primary table/view --</option>
                        <?php foreach ($availableTables as $tbl): ?>
                            <option value="<?= e($tbl) ?>"<?= selected_option($form['source_name'], $tbl) ?>><?= e($tbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="primary_key">Primary Key Column *</label>
                    <?php $primaryCols = $columnsMap[$form['source_name']] ?? []; ?>
                    <?php if ($primaryCols): ?>
                        <select class="form-select" id="primary_key" name="primary_key" required>
                            <?php foreach ($primaryCols as $col): ?>
                                <option value="<?= e($col) ?>"<?= selected_option($form['primary_key'], $col) ?>><?= e($col) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input class="form-control" id="primary_key" name="primary_key" type="text" maxlength="64" value="<?= e($form['primary_key']) ?>" required>
                    <?php endif; ?>
                </div>
                <div class="col-12">
                    <div class="form-label small fw-semibold mb-1">Related Tables (Optional — for multi-table catalogs)</div>
                    <div class="row g-2">
                        <?php foreach ($availableTables as $tbl): ?>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-check border rounded-2 px-3 py-2 d-flex align-items-center gap-2 small mb-0">
                                    <input class="form-check-input mt-0" type="checkbox" name="related_tables[]" value="<?= e($tbl) ?>"<?= in_array($tbl, $selectedRelated, true) ? ' checked' : '' ?>>
                                    <span class="text-break"><?= e($tbl) ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-outline-secondary btn-sm" type="submit" name="action" value="inspect" formnovalidate>
                        <i class="bi bi-arrow-repeat me-1"></i>Load Columns &amp; Suggest Relationships
                    </button>
                </div>
            <?php else: ?>
                <?php settings_input('source_name', 'Primary Product Table or View *', $form['source_name'], 'text', 'maxlength="64" required placeholder="v_public_products"', 'Click "Load Tables & Metadata" above to discover tables, or enter the exact table/view name.'); ?>
                <?php settings_input('primary_key', 'Primary Key Column *', $form['primary_key'], 'text', 'maxlength="64" required placeholder="id"'); ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Step 3: Configure Relationships -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">3. Configure Relationships (Multi-Table)</h2>
                <small class="text-muted">Connect related tables directly to the primary table or nested through another related table. Leave empty for single-table catalogs.</small>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="addRelationBtn"><i class="bi bi-plus-lg me-1"></i>Add Relationship</button>
        </div>
        <div class="co-card-body d-flex flex-column gap-3">
            <?php if ($suggestedFks): ?>
                <div class="alert alert-light border small mb-0">
                    <strong>Detected Foreign Keys:</strong>
                    <?php foreach ($suggestedFks as $fk): ?>
                        <span class="badge text-bg-light border me-1"><?= e($fk['table'] . '.' . $fk['column'] . ' -> ' . $fk['referenced_table'] . '.' . $fk['referenced_column']) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div id="relationsContainer" class="d-flex flex-column gap-3">
                <?php foreach ($relations as $rel): ?>
                    <div class="border rounded-3 p-3 relation-row">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Source Table</label>
                                <select class="form-select form-select-sm rel-source-table" name="rel_source_table[]">
                                    <?php foreach ($activeTablesForMapping as $tbl): ?>
                                        <option value="<?= e($tbl) ?>"<?= selected_option($rel['source_table'] ?? '', $tbl) ?>><?= e($tbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Source Key</label>
                                <select class="form-select form-select-sm rel-source-col" name="rel_source_column[]" data-selected="<?= e($rel['source_column'] ?? '') ?>">
                                    <?php foreach ($columnsMap[$rel['source_table'] ?? ''] ?? [] as $col): ?>
                                        <option value="<?= e($col) ?>"<?= selected_option($rel['source_column'] ?? '', $col) ?>><?= e($col) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Relationship</label>
                                <select class="form-select form-select-sm" name="rel_type[]">
                                    <?php foreach ($relTypes as $k => $lbl): ?>
                                        <option value="<?= e($k) ?>"<?= selected_option($rel['type'] ?? 'one_to_many', $k) ?>><?= e($lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Target Table</label>
                                <select class="form-select form-select-sm rel-target-table" name="rel_target_table[]">
                                    <?php foreach ($activeTablesForMapping as $tbl): ?>
                                        <option value="<?= e($tbl) ?>"<?= selected_option($rel['target_table'] ?? '', $tbl) ?>><?= e($tbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Target Key</label>
                                <select class="form-select form-select-sm rel-target-col" name="rel_target_column[]" data-selected="<?= e($rel['target_column'] ?? '') ?>">
                                    <?php foreach ($columnsMap[$rel['target_table'] ?? ''] ?? [] as $col): ?>
                                        <option value="<?= e($col) ?>"<?= selected_option($rel['target_column'] ?? '', $col) ?>><?= e($col) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2 d-flex gap-2 align-items-end">
                                <div class="flex-grow-1">
                                    <label class="form-label small fw-semibold">Purpose</label>
                                    <select class="form-select form-select-sm" name="rel_role[]">
                                        <?php foreach ($relRoles as $k => $lbl): ?>
                                            <option value="<?= e($k) ?>"<?= selected_option($rel['role'] ?? 'general', $k) ?>><?= e($lbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="button" class="btn btn-outline-danger btn-sm remove-row-btn" title="Remove relationship"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Step 4: Map Fields & Filters -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">4. Map Fields &amp; Filters</h2>
                <small class="text-muted">Map product, category, variant, media, attribute, pricing, availability and status columns. Product ID and Product Name are required.</small>
            </div>
        </div>
        <div class="co-card-body d-flex flex-column gap-4">
            <?php
            $renderFieldGroup = static function (string $heading, array $groupKeys) use ($fields, $mapping, $columnsMap, $form): void {
                echo '<div><h3 class="h6 fw-semibold mb-2">' . e($heading) . '</h3><div class="row g-3">';
                foreach ($groupKeys as $key) {
                    $label = $fields[$key];
                    $required = in_array($key, ['id', 'name'], true);
                    $currentVal = $mapping[$key] ?? '';
                    if ($currentVal !== '' && strpos($currentVal, '.') === false && $form['source_name'] !== '' && count($columnsMap) > 1) {
                        $currentVal = $form['source_name'] . '.' . $currentVal;
                    }
                    if ($columnsMap) {
                        echo '<div class="col-12 col-sm-6 col-lg-4">';
                        echo '<label class="form-label small fw-semibold" for="field_' . e($key) . '">' . e($label) . ($required ? ' *' : '') . '</label>';
                        echo '<select class="form-select" id="field_' . e($key) . '" name="field_' . e($key) . '"' . ($required ? ' required' : '') . '>';
                        echo '<option value="">' . ($required ? '-- Select column --' : '-- Not mapped --') . '</option>';
                        foreach ($columnsMap as $tbl => $cols) {
                            echo '<optgroup label="' . e($tbl) . '">';
                            foreach ($cols as $col) {
                                $optVal = count($columnsMap) > 1 ? ($tbl . '.' . $col) : $col;
                                $isSelected = ($currentVal === $optVal || $currentVal === $tbl . '.' . $col || (count($columnsMap) === 1 && $currentVal === $col));
                                echo '<option value="' . e($optVal) . '"' . ($isSelected ? ' selected' : '') . '>' . e($optVal) . '</option>';
                            }
                            echo '</optgroup>';
                        }
                        echo '</select></div>';
                    } else {
                        settings_input('field_' . $key, $label . ($required ? ' *' : ''), $currentVal, 'text', 'maxlength="129"' . ($required ? ' required' : ''));
                    }
                }
                echo '</div></div>';
            };
            $renderFieldGroup('Core Product Fields', $coreFields);
            $renderFieldGroup('Variant Fields (Optional)', $variantFields);
            $renderFieldGroup('Attribute Fields (Optional)', $attributeFields);
            ?>

            <div class="border-top pt-3">
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                    <div>
                        <h3 class="h6 fw-semibold mb-0">Configurable Catalog Filters (Optional)</h3>
                        <small class="text-muted">Filter active products, published items or available variants using safe column comparisons.</small>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="addFilterBtn"><i class="bi bi-plus-lg me-1"></i>Add Filter</button>
                </div>
                <div id="filtersContainer" class="d-flex flex-column gap-2">
                    <?php foreach ($filters as $flt): ?>
                        <div class="border rounded-3 p-2 filter-row">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-3">
                                    <label class="form-label small fw-semibold">Table</label>
                                    <select class="form-select form-select-sm flt-table" name="flt_table[]">
                                        <?php foreach ($activeTablesForMapping as $tbl): ?>
                                            <option value="<?= e($tbl) ?>"<?= selected_option($flt['table'] ?? '', $tbl) ?>><?= e($tbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-3">
                                    <label class="form-label small fw-semibold">Column</label>
                                    <select class="form-select form-select-sm flt-col" name="flt_column[]" data-selected="<?= e($flt['column'] ?? '') ?>">
                                        <?php foreach ($columnsMap[$flt['table'] ?? ''] ?? [] as $col): ?>
                                            <option value="<?= e($col) ?>"<?= selected_option($flt['column'] ?? '', $col) ?>><?= e($col) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-3">
                                    <label class="form-label small fw-semibold">Operator</label>
                                    <select class="form-select form-select-sm flt-op" name="flt_operator[]">
                                        <?php foreach ($filterOps as $opKey => $opLbl): ?>
                                            <option value="<?= e($opKey) ?>"<?= selected_option($flt['operator'] ?? '=', $opKey) ?>><?= e($opLbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-3 d-flex gap-2 align-items-end">
                                    <div class="flex-grow-1">
                                        <label class="form-label small fw-semibold">Value</label>
                                        <input type="text" class="form-control form-control-sm flt-val" name="flt_value[]" maxlength="120" value="<?= e($flt['value'] ?? '') ?>" placeholder="1">
                                    </div>
                                    <button type="button" class="btn btn-outline-danger btn-sm remove-row-btn" title="Remove filter"><i class="bi bi-trash"></i></button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Step 6: Verify and Save -->
            <div class="border-top pt-3 d-flex flex-wrap gap-2">
                <button type="submit" name="action" value="preview" class="btn btn-outline-primary"><i class="bi bi-eye me-1"></i>Preview Products</button>
                <button type="submit" name="action" value="save" class="btn btn-primary co-btn-primary"><i class="bi bi-check2 me-1"></i>Verify and Save</button>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/product_source.php')) ?>">Cancel</a>
                <?php if (!empty($source['active'])): ?>
                    <button class="btn btn-outline-secondary" name="action" value="disconnect" type="submit" formnovalidate>Disconnect</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<!-- Step 5: Preview Products -->
<div class="co-card mt-4">
    <div class="co-card-header">
        <div>
            <h2 class="h6 fw-bold mb-0">5. Preview Products</h2>
            <small class="text-muted">Sample read-only rows from your catalog mapping (up to 5 shown here).</small>
        </div>
        <a href="<?= e(app_url('libraries/products.php')) ?>" class="btn btn-outline-secondary btn-sm">Open Product Library</a>
    </div>
    <div class="co-card-body">
        <?php if ($previewRows): ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Status / Availability</th>
                            <th>Variants / Attributes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previewRows as $row): ?>
                            <tr>
                                <td><code><?= e((string) ($row['id'] ?? '')) ?></code></td>
                                <td class="fw-semibold"><?= e((string) ($row['name'] ?? '')) ?></td>
                                <td><?= e((string) ($row['category'] ?? '—')) ?></td>
                                <td><?= e((string) ($row['price'] ?? '—')) ?></td>
                                <td><?= e(trim(($row['status'] ?? '') . ' ' . ($row['availability'] ?? '')) ?: '—') ?></td>
                                <td>
                                    <?php if (!empty($row['variants'])): ?>
                                        <span class="badge text-bg-light border"><?= count($row['variants']) ?> variant(s)</span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['attributes'])): ?>
                                        <span class="badge text-bg-light border"><?= count($row['attributes']) ?> attr(s)</span>
                                    <?php endif; ?>
                                    <?php if (empty($row['variants']) && empty($row['attributes'])): ?>—<?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <?php render_empty_state('bi-box-seam', 'No catalog preview available', 'Click Preview Products or Verify and Save above to preview mapped products.'); ?>
        <?php endif; ?>
    </div>
</div>

<?php
$columnsJson = json_encode($columnsMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$tablesJson = json_encode($activeTablesForMapping, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$relTypesJson = json_encode($relTypes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$relRolesJson = json_encode($relRoles, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$filterOpsJson = json_encode($filterOps, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const columnsMap = <?= $columnsJson ?: '{}' ?>;
    const activeTables = <?= $tablesJson ?: '[]' ?>;
    const relTypes = <?= $relTypesJson ?: '{}' ?>;
    const relRoles = <?= $relRolesJson ?: '{}' ?>;
    const filterOps = <?= $filterOpsJson ?: '{}' ?>;

    function buildOptions(items, selectedVal, isMap) {
        let html = '';
        if (isMap) {
            Object.keys(items).forEach(function (k) {
                const sel = String(k) === String(selectedVal) ? ' selected' : '';
                html += '<option value="' + escapeHtml(k) + '"' + sel + '>' + escapeHtml(items[k]) + '</option>';
            });
        } else {
            (items || []).forEach(function (v) {
                const sel = String(v) === String(selectedVal) ? ' selected' : '';
                html += '<option value="' + escapeHtml(v) + '"' + sel + '>' + escapeHtml(v) + '</option>';
            });
        }
        return html;
    }

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }

    function syncColumns(tableSelect, colSelect) {
        const tbl = $(tableSelect).val();
        const prev = $(colSelect).attr('data-selected') || $(colSelect).val() || '';
        $(colSelect).html(buildOptions(columnsMap[tbl] || [], prev, false));
        $(colSelect).removeAttr('data-selected');
    }

    $(document).on('change', '.rel-source-table', function () {
        syncColumns(this, $(this).closest('.relation-row').find('.rel-source-col'));
    });
    $(document).on('change', '.rel-target-table', function () {
        syncColumns(this, $(this).closest('.relation-row').find('.rel-target-col'));
    });
    $(document).on('change', '.flt-table', function () {
        syncColumns(this, $(this).closest('.filter-row').find('.flt-col'));
    });
    $(document).on('click', '.remove-row-btn', function () {
        $(this).closest('.relation-row, .filter-row').remove();
    });

    $('#addRelationBtn').on('click', function () {
        if (!activeTables.length) {
            alert('Load tables and metadata in Steps 1 and 2 first.');
            return;
        }
        const defaultSrc = activeTables[0];
        const defaultTgt = activeTables[1] || activeTables[0];
        const row = $(
            '<div class="border rounded-3 p-3 relation-row"><div class="row g-2 align-items-end">' +
            '<div class="col-12 col-sm-6 col-lg-2"><label class="form-label small fw-semibold">Source Table</label><select class="form-select form-select-sm rel-source-table" name="rel_source_table[]">' + buildOptions(activeTables, defaultSrc, false) + '</select></div>' +
            '<div class="col-12 col-sm-6 col-lg-2"><label class="form-label small fw-semibold">Source Key</label><select class="form-select form-select-sm rel-source-col" name="rel_source_column[]">' + buildOptions(columnsMap[defaultSrc] || [], '', false) + '</select></div>' +
            '<div class="col-12 col-sm-6 col-lg-2"><label class="form-label small fw-semibold">Relationship</label><select class="form-select form-select-sm" name="rel_type[]">' + buildOptions(relTypes, 'one_to_many', true) + '</select></div>' +
            '<div class="col-12 col-sm-6 col-lg-2"><label class="form-label small fw-semibold">Target Table</label><select class="form-select form-select-sm rel-target-table" name="rel_target_table[]">' + buildOptions(activeTables, defaultTgt, false) + '</select></div>' +
            '<div class="col-12 col-sm-6 col-lg-2"><label class="form-label small fw-semibold">Target Key</label><select class="form-select form-select-sm rel-target-col" name="rel_target_column[]">' + buildOptions(columnsMap[defaultTgt] || [], '', false) + '</select></div>' +
            '<div class="col-12 col-sm-6 col-lg-2 d-flex gap-2 align-items-end"><div class="flex-grow-1"><label class="form-label small fw-semibold">Purpose</label><select class="form-select form-select-sm" name="rel_role[]">' + buildOptions(relRoles, 'general', true) + '</select></div><button type="button" class="btn btn-outline-danger btn-sm remove-row-btn" title="Remove relationship"><i class="bi bi-trash"></i></button></div>' +
            '</div></div>'
        );
        $('#relationsContainer').append(row);
    });

    $('#addFilterBtn').on('click', function () {
        if (!activeTables.length) {
            alert('Load tables and metadata in Steps 1 and 2 first.');
            return;
        }
        const defaultTbl = activeTables[0];
        const row = $(
            '<div class="border rounded-3 p-2 filter-row"><div class="row g-2 align-items-end">' +
            '<div class="col-12 col-sm-3"><label class="form-label small fw-semibold">Table</label><select class="form-select form-select-sm flt-table" name="flt_table[]">' + buildOptions(activeTables, defaultTbl, false) + '</select></div>' +
            '<div class="col-12 col-sm-3"><label class="form-label small fw-semibold">Column</label><select class="form-select form-select-sm flt-col" name="flt_column[]">' + buildOptions(columnsMap[defaultTbl] || [], '', false) + '</select></div>' +
            '<div class="col-12 col-sm-3"><label class="form-label small fw-semibold">Operator</label><select class="form-select form-select-sm flt-op" name="flt_operator[]">' + buildOptions(filterOps, '=', true) + '</select></div>' +
            '<div class="col-12 col-sm-3 d-flex gap-2 align-items-end"><div class="flex-grow-1"><label class="form-label small fw-semibold">Value</label><input type="text" class="form-control form-control-sm flt-val" name="flt_value[]" maxlength="120" placeholder="1"></div><button type="button" class="btn btn-outline-danger btn-sm remove-row-btn" title="Remove filter"><i class="bi bi-trash"></i></button></div>' +
            '</div></div>'
        );
        $('#filtersContainer').append(row);
    });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
