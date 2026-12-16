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

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) {
    require_csrf();
}
$action = $isPost ? post_value('action') : '';
$draftRow = [];
try {
    $query = $db->prepare('SELECT revision, db_password, configuration, catalog_metadata FROM product_source_drafts WHERE id = 1');
    $query->execute();
    $draftRow = $query->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $exception) {
    $error = settings_error($exception);
}
$source = product_source($db) ?? [];
$hasDraft = isset($draftRow['configuration']);
$savedDraft = json_decode($draftRow['configuration'] ?? '{}', true);
$editor = $hasDraft ? $savedDraft + ['db_password' => $draftRow['db_password']] : $source;
$savedRelConfig = json_decode($editor['relation_config'] ?? '{}', true);

$form = [
    'db_host' => $editor['db_host'] ?? '',
    'db_port' => $editor['db_port'] ?? 3306,
    'db_name' => $editor['db_name'] ?? '',
    'db_username' => $editor['db_username'] ?? '',
    'source_name' => $editor['source_name'] ?? '',
    'primary_key' => $savedRelConfig['primary_key'] ?? 'id',
    'image_base_url' => $editor['image_base_url'] ?? '',
    'website_url' => $editor['website_url'] ?? '',
];

$mapping = json_decode($editor['field_mapping'] ?? '{}', true) ?: [];
if (!isset($savedRelConfig['primary_key']) && isset($mapping['id'])) {
    [, $form['primary_key']] = product_parse_mapped_field($mapping['id'], $form['source_name']);
}
$selectedRelated = array_values(array_diff($savedRelConfig['approved_tables'] ?? [], [$form['source_name']]));
$relations = $savedRelConfig['relations'] ?? [];
$filters = $savedRelConfig['filters'] ?? [];
$metadata = json_decode($draftRow['catalog_metadata'] ?? '{}', true) ?: [];
$previewRows = [];
$catalogStatusError = '';
$passwordSaved = !empty($editor['db_password']);

function lock_product_source_draft(PDO $db, string $revision): void
{
    $db->beginTransaction();
    $lock = $db->prepare('SELECT revision FROM product_source_drafts WHERE id = 1 FOR UPDATE');
    $lock->execute();
    if ((string) $lock->fetchColumn() !== $revision) {
        throw new InvalidArgumentException('The product source changed in another tab or session. Reload to see the latest saved settings.');
    }
}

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

function product_editor_options(array $options, string $selected): void
{
    if (!in_array($selected, $options, true)) {
        $label = $selected === '' ? 'Choose an option' : $selected . ' (unavailable)';
        echo '<option value="' . e($selected) . '" selected>' . e($label) . '</option>';
    }
    foreach ($options as $option) {
        echo '<option value="' . e($option) . '"' . selected_option($selected, $option) . '>' . e($option) . '</option>';
    }
}

try {
    $revision = (string) ($draftRow['revision'] ?? '');
    $connectionFields = array_intersect_key($form, array_flip(['db_host', 'db_port', 'db_name', 'db_username']));
    $effectivePassword = $editor['db_password'] ?? '';
    $matchesConnection = true;
    $password = '';

    if ($isPost && $draftRow) {
        if (post_value('revision') !== $revision) {
            throw new InvalidArgumentException('The product source changed in another tab or session. Reload to see the latest saved settings.');
        }
        if ($action === 'disconnect' || $action === 'discard') {
            lock_product_source_draft($db, $revision);
            if ($action === 'disconnect' && !empty($source['active'])) {
                $db->prepare('UPDATE product_source_config SET active = 0 WHERE id = 1')->execute();
                audit_change($db, (int) $admin['id'], 'disconnected', 'product_source', 1, ['active']);
                $db->prepare('UPDATE product_source_drafts SET revision = revision + 1 WHERE id = 1')->execute();
            } elseif ($action === 'discard' && $hasDraft) {
                $db->prepare('UPDATE product_source_drafts SET revision = revision + 1, db_password = NULL,
                    configuration = NULL, catalog_metadata = NULL WHERE id = 1')->execute();
                audit_change($db, (int) $admin['id'], 'discarded', 'product_source_draft', 1,
                    array_merge(array_keys($savedDraft), ['db_password', 'catalog_metadata']));
            }
            $db->commit();
            flash_success($action === 'discard' ? 'Product source draft discarded.' : 'Product source disconnected.');
            redirect_to('settings/product_source.php');
        }

        if (!in_array($action, ['connect', 'tables', 'draft', 'preview', 'save'], true)) {
            throw new InvalidArgumentException('Choose a product source action.');
        }

        $form['db_host'] = setting_text('db_host', 'Database host', 253);
        $form['db_port'] = setting_integer('db_port', 'Database port', 1, 65535);
        $form['db_name'] = setting_text('db_name', 'Database name', 64);
        $form['db_username'] = setting_text('db_username', 'Database username', 128);
        $connectionFields = array_intersect_key($form, $connectionFields);
        $matchesConnection = !changed_fields($editor, $connectionFields);
        $passwordSaved = $passwordSaved && $matchesConnection;
        $password = post_value('db_password');
        if (strlen($password) > 1024 || strpos($password, "\0") !== false) {
            throw new InvalidArgumentException('Enter a valid database password.');
        }
        if ($action !== 'connect' && (!$matchesConnection || $password !== '')) {
            throw new InvalidArgumentException('Test the new connection details in Step 1 before continuing.');
        }
        if ($password !== '') {
            $effectivePassword = encrypted_setting($password, 'product-password');
        } elseif (!$passwordSaved) {
            throw new InvalidArgumentException('Enter the password for this product database account.');
        }

        if ($action === 'connect' && !$matchesConnection) {
            $form['source_name'] = '';
            $form['primary_key'] = 'id';
            $selectedRelated = $relations = $filters = $mapping = $metadata = [];
        } elseif ($action !== 'connect') {
            $form['source_name'] = setting_text('source_name', 'Primary product table or view', 64, false);
            $form['primary_key'] = setting_text('primary_key', 'Primary key column', 64, false) ?: 'id';
            $form['image_base_url'] = setting_text('image_base_url', 'Product image base URL', 512, false);
            $form['website_url'] = setting_text('website_url', 'Business website URL', 512, false);

            $rawRelated = $_POST['related_tables'] ?? [];
            $selectedRelated = is_array($rawRelated) ? array_values(array_unique(array_filter($rawRelated,
                static fn($table): bool => is_string($table) && $table !== $form['source_name'] && product_identifier($table)))) : [];
            $relations = parse_posted_relations();
            $filters = parse_posted_filters();
            $mapping = [];
            foreach ($fields as $key => $label) {
                $column = setting_text('field_' . $key, $label . ' column', 129, false);
                if ($column !== '') {
                    $mapping[$key] = $column;
                }
            }
        }
    }

    $requestedTables = array_values(array_filter(array_merge([$form['source_name']], $selectedRelated)));
    $productDb = null;
    if ($effectivePassword !== '') {
        try {
            $productDb = connect_product_database($form + ['db_password' => $effectivePassword]);
            $grantMode = product_account_grant_mode($productDb, $form['db_name'])['mode'];
            $tables = product_catalog_sources($productDb, $form['db_name']);
            if (!$tables) {
                throw new InvalidArgumentException('No eligible catalog tables or views were found for this account.');
            }
            $approved = array_values(array_intersect($requestedTables, $tables));
            $metadata = [
                'tables' => $tables,
                'columns' => product_catalog_columns_map($productDb, $form['db_name'], $approved),
                'foreign_keys' => product_catalog_foreign_keys($productDb, $form['db_name'], $approved),
                'grant_mode' => $grantMode,
            ];
        } catch (PDOException $exception) {
            $catalogStatusError = product_database_connection_error($exception)->getMessage();
        } catch (InvalidArgumentException $exception) {
            $catalogStatusError = $exception->getMessage();
        } catch (RuntimeException $exception) {
            $catalogStatusError = 'The product database credentials are unavailable. Check the saved connection details.';
        }
    }

    if ($isPost && $draftRow) {
        if ($catalogStatusError !== '') {
            // A previously verified draft can still store edits during a catalog outage.
            if ($action !== 'draft' || !$hasDraft) {
                throw new InvalidArgumentException($catalogStatusError);
            }
        }
        if ($action === 'tables' && $form['source_name'] === '') {
            throw new InvalidArgumentException('Choose a primary product table or view.');
        }
        if ($action !== 'connect' && array_diff($requestedTables, $metadata['tables'] ?? [])) {
            throw new InvalidArgumentException('Choose primary and related tables from the approved catalog list.');
        }
        if ($action === 'connect' && !$hasDraft && !empty($source['active']) && $matchesConnection && $password === '') {
            flash_success('Saved connection verified.');
            redirect_to('settings/product_source.php');
        }
        if ($action === 'tables') {
            $primaryColumns = $metadata['columns'][$form['source_name']] ?? [];
            if ($primaryColumns && !in_array($form['primary_key'], $primaryColumns, true)) {
                $form['primary_key'] = $primaryColumns[0];
            }
            if (!$relations) {
                foreach ($metadata['foreign_keys'] as $fk) {
                    if ($fk['referenced_table'] === $form['source_name']) {
                        $relations[] = [
                            'source_table' => $fk['referenced_table'], 'source_column' => $fk['referenced_column'],
                            'target_table' => $fk['table'], 'target_column' => $fk['column'],
                            'type' => 'one_to_many', 'role' => 'general',
                        ];
                    } elseif ($fk['table'] === $form['source_name']) {
                        $relations[] = [
                            'source_table' => $fk['table'], 'source_column' => $fk['column'],
                            'target_table' => $fk['referenced_table'], 'target_column' => $fk['referenced_column'],
                            'type' => 'many_to_one', 'role' => 'general',
                        ];
                    }
                }
            }
        }

        $values = $connectionFields + [
            'source_name' => $form['source_name'],
            'field_mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
            'relation_config' => json_encode([
                'primary_table' => $form['source_name'], 'primary_key' => $form['primary_key'],
                'approved_tables' => $requestedTables, 'relations' => $relations, 'filters' => $filters,
            ], JSON_THROW_ON_ERROR),
            'image_base_url' => $form['image_base_url'],
            'website_url' => $form['website_url'],
            'db_password' => $effectivePassword,
        ];
        $savedValues = $savedDraft + ['db_password' => $draftRow['db_password']];
        $catalogJson = json_encode($metadata, JSON_THROW_ON_ERROR);
        $changed = changed_fields($savedValues + ['catalog_metadata' => $draftRow['catalog_metadata']],
            $values + ['catalog_metadata' => $catalogJson]);
        lock_product_source_draft($db, $revision);
        if ($changed) {
            $configuration = $values;
            unset($configuration['db_password']);
            $db->prepare('UPDATE product_source_drafts SET revision = revision + 1, db_password = ?,
                configuration = ?, catalog_metadata = ? WHERE id = 1')
                ->execute([$effectivePassword, json_encode($configuration, JSON_THROW_ON_ERROR), $catalogJson]);
            audit_change($db, (int) $admin['id'], 'saved', 'product_source_draft', 1, $changed);
            $revision = (string) ((int) $revision + 1);
        }
        $db->commit();
        $hasDraft = $passwordSaved = true;
        $savedDraft = $values;

        if ($action === 'preview') {
            redirect_to('settings/product_source.php?preview=1#catalog-preview');
        }
        if ($action !== 'save') {
            $messages = [
                'connect' => 'Connection verified and saved.',
                'tables' => 'Table selection saved. Review the relationships and map your fields.',
                'draft' => 'Product source draft saved.',
            ];
            flash_success($messages[$action]);
            redirect_to('settings/product_source.php');
        }

        $values['image_base_url'] = public_https_url($values['image_base_url'], 'Product image base URL');
        $values['website_url'] = public_https_url($values['website_url'], 'Business website URL');
        try {
            product_catalog($values, 5, $productDb);
        } catch (PDOException $exception) {
            throw new InvalidArgumentException('Unable to read the mapped tables or columns. Check grants, join keys and filters.');
        }

        $values['active'] = 1;
        lock_product_source_draft($db, $revision);
        $previous = product_source($db) ?? [];
        $changed = changed_fields($previous, $values);
        if ($changed) {
            if ($previous) {
                $save = $db->prepare('UPDATE product_source_config SET db_host = :db_host, db_port = :db_port, db_name = :db_name,
                    db_username = :db_username, db_password = :db_password, source_name = :source_name, field_mapping = :field_mapping,
                    relation_config = :relation_config, image_base_url = :image_base_url, website_url = :website_url, active = :active WHERE id = 1');
            } else {
                $save = $db->prepare('INSERT INTO product_source_config (id, db_host, db_port, db_name, db_username,
                    db_password, source_name, field_mapping, relation_config, image_base_url, website_url, active) VALUES
                    (1, :db_host, :db_port, :db_name, :db_username, :db_password, :source_name, :field_mapping,
                    :relation_config, :image_base_url, :website_url, :active)');
            }
            $save->execute($values);
            audit_change($db, (int) $admin['id'], $previous ? 'updated' : 'created', 'product_source', 1, $changed);
        }
        $db->prepare('UPDATE product_source_drafts SET revision = revision + 1, db_password = NULL,
            configuration = NULL, catalog_metadata = NULL WHERE id = 1')->execute();
        $db->commit();
        flash_success('Product source verified and saved.');
        redirect_to('settings/product_source.php');
    }

    if (!$isPost && $productDb && $catalogStatusError === '' && (isset($_GET['preview']) || (!$hasDraft && !empty($source['active'])))) {
        try {
            $previewRows = product_catalog($editor, 5, $productDb);
            if (isset($_GET['preview'])) {
                $inspectMessage = 'Preview loaded (' . count($previewRows) . ' sample products).';
            }
        } catch (PDOException $exception) {
            $error = 'Unable to read the mapped tables or columns. Check grants, join keys and filters.';
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
    }
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($exception instanceof InvalidArgumentException && $exception->getMessage() === $catalogStatusError) {
        http_response_code(422);
    } else {
        $error = settings_error($exception);
    }
}

$availableTables = $metadata['tables'] ?? [];
$columnsMap = $metadata['columns'] ?? [];
$suggestedFks = $metadata['foreign_keys'] ?? [];
$grantMode = $metadata['grant_mode'] ?? '';
$tableOptions = array_values(array_unique(array_merge($availableTables, array_filter([$form['source_name']]), $selectedRelated)));
$sourceStatus = 'Not Configured';
$statusStyle = 'neutral';
if ($catalogStatusError !== '') {
    $sourceStatus = 'Connection Failed';
    $statusStyle = 'danger';
} elseif ($hasDraft && !empty($savedDraft['source_name'])) {
    $sourceStatus = 'Draft';
    $statusStyle = 'warning';
} elseif ($hasDraft) {
    $sourceStatus = 'Connected';
    $statusStyle = 'success';
} elseif (!empty($source['active'])) {
    $sourceStatus = 'Configured';
    $statusStyle = 'success';
}

$activeTablesForMapping = array_values(array_unique(array_filter(array_merge([$form['source_name']], $selectedRelated))));
$coreFields = ['id', 'name', 'description', 'category', 'sku', 'price', 'weight', 'quantity', 'availability', 'status'];
$mediaFields = ['image', 'media_id', 'media_url', 'media_is_primary', 'media_sort_order', 'media_alt', 'media_type'];
$variantFields = ['variant_name', 'variant_sku', 'variant_price', 'variant_image', 'variant_weight', 'variant_quantity', 'variant_availability', 'variant_status'];
$attributeFields = ['attribute_name', 'attribute_value'];

$pageTitle = 'Product Source';
$pageSubtitle = 'Connect a single-table or multi-table read-only product catalog in 6 steps';
$activePage = 'set_product';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
if ($inspectMessage !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show small d-flex align-items-start gap-2" role="status">
        <i class="bi bi-check-circle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
        <div class="flex-grow-1"><div class="fw-semibold">Metadata Updated</div><div><?= e($inspectMessage) ?></div></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif;
if ($catalogStatusError !== ''): ?>
    <div class="alert alert-warning small d-flex align-items-start gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
        <div><div class="fw-semibold">Catalog Connection Warning</div><div><?= e($catalogStatusError) ?></div></div>
    </div>
<?php endif;
if ($grantMode === 'database'): ?>
    <div class="alert alert-info small" role="status">
        <i class="bi bi-shield-exclamation me-1"></i>
        <strong>Database-level SELECT detected (cPanel mode):</strong> Studio restricts metadata and queries to your approved tables below, and excludes sensitive table names by default. For true database-level isolation, use table-level <code>SELECT</code> grants or a dedicated catalog database.
    </div>
<?php endif; ?>

<form method="post" class="d-flex flex-column gap-4" id="productSourceForm">
    <?php csrf_field(); ?>
    <input type="hidden" name="revision" value="<?= e($revision) ?>">

    <!-- Step 1: Connect Database -->
    <div class="co-card">
        <div class="co-card-header flex-wrap gap-2">
            <button type="button" class="btn btn-link text-start text-decoration-none p-0 flex-grow-1 text-dark" data-bs-toggle="collapse" data-bs-target="#step1Body" aria-expanded="true" aria-controls="step1Body">
                <h2 class="h6 fw-bold mb-0">1. Connect Database (Read-Only)</h2>
                <small class="text-muted">Use a dedicated MySQL account with only SELECT permission.</small>
            </button>
            <span id="productSourceStatus" class="co-badge co-badge-<?= e($statusStyle) ?>"><?= e($sourceStatus) ?></span>
        </div>
        <div id="step1Body" class="collapse show">
            <div class="co-card-body row g-3">
            <?php
            settings_input('db_host', 'Database Host *', $form['db_host'], 'text', 'maxlength="253" required placeholder="127.0.0.1"', 'Use 127.0.0.1 for same-server cPanel/local MySQL.');
            settings_input('db_port', 'Database Port *', $form['db_port'], 'number', 'min="1" max="65535" required', 'Default MySQL port is 3306 (range: 1–65535).');
            settings_input('db_name', 'Database Name *', $form['db_name'], 'text', 'maxlength="64" required placeholder="ecommerce_catalog"', 'Exact database name (on cPanel, include your account prefix).');
            settings_input('db_username', 'Read-Only Username *', $form['db_username'], 'text', 'maxlength="128" required placeholder="catalog_ro"', 'Dedicated MySQL user with only SELECT permission.');
            settings_input('db_password', 'Database Password', '', 'password', 'maxlength="1024" autocomplete="new-password" placeholder="Enter read-only password"',
                $passwordSaved ? 'Password saved. Leave blank to reuse it for this connection.' : 'Enter the password for the read-only account.');
            ?>
            <div class="col-12">
                <button type="submit" name="action" value="connect" class="btn btn-outline-secondary" formnovalidate>
                    <i class="bi bi-database-check me-1"></i><?= $passwordSaved ? 'Test Connection' : 'Connect and Load Tables' ?>
                </button>
                <?php if ($hasDraft && !empty($source['active'])): ?>
                    <p class="form-text mb-0">The Product Library is using the last verified source.</p>
                <?php endif; ?>
            </div>
            </div>
        </div>
    </div>

    <!-- Step 2: Select Tables -->
    <div class="co-card">
        <div class="co-card-header flex-wrap gap-2">
            <button type="button" class="btn btn-link text-start text-decoration-none p-0 flex-grow-1 text-dark" data-bs-toggle="collapse" data-bs-target="#step2Body" aria-expanded="true" aria-controls="step2Body">
                <h2 class="h6 fw-bold mb-0">2. Select Tables</h2>
                <small class="text-muted">Choose your primary product table (or single catalog view) and any related tables.</small>
            </button>
            <span class="co-badge <?= $form['source_name'] !== '' ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $form['source_name'] !== '' ? 'Selected' : 'Pending' ?></span>
        </div>
        <div id="step2Body" class="collapse show">
            <div class="co-card-body row g-3">
            <?php if ($tableOptions): ?>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="source_name">Primary Product Table or View *</label>
                    <select class="form-select" id="source_name" name="source_name" required>
                        <option value="">-- Select primary table/view --</option>
                        <?php foreach ($tableOptions as $tbl): ?>
                            <option value="<?= e($tbl) ?>"<?= selected_option($form['source_name'], $tbl) ?>><?= e($tbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="primary_key">Primary Key Column *</label>
                    <?php $primaryCols = $columnsMap[$form['source_name']] ?? []; ?>
                    <?php if ($primaryCols): ?>
                        <select class="form-select" id="primary_key" name="primary_key" required>
                            <?php product_editor_options($primaryCols, $form['primary_key']); ?>
                        </select>
                    <?php else: ?>
                        <input class="form-control" id="primary_key" name="primary_key" type="text" maxlength="64" value="<?= e($form['primary_key']) ?>" required>
                    <?php endif; ?>
                </div>
                <div class="col-12">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="form-label small fw-semibold mb-0 d-flex align-items-center gap-2 flex-wrap">
                            <span>Related Tables <span class="text-muted fw-normal">(Optional — for multi-table catalogs)</span></span>
                            <span class="badge text-bg-light border" id="relatedSelectedCount"><?= count($selectedRelated) ?> selected</span>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="form-check form-switch mb-0 small d-flex align-items-center gap-2">
                                <input class="form-check-input mt-0" type="checkbox" id="relatedSelectedOnly">
                                <label class="form-check-label" for="relatedSelectedOnly">Selected only</label>
                            </div>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="clearRelatedTablesBtn"<?= count($selectedRelated) === 0 ? ' disabled' : '' ?>>Clear</button>
                        </div>
                    </div>
                    <div class="input-group input-group-sm mb-2">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="relatedTableSearch" placeholder="Search tables..." aria-label="Search related tables">
                    </div>
                    <div class="co-table-picker-list" id="relatedTablesList">
                        <div class="row g-2">
                            <?php foreach ($tableOptions as $tbl): ?>
                                <?php $isRelChecked = in_array($tbl, $selectedRelated, true); ?>
                                <div class="col-12 col-md-6 col-lg-4 co-related-table-item" data-table="<?= e(strtolower($tbl)) ?>">
                                    <label class="co-table-picker-item d-flex align-items-center gap-2 small mb-0 w-100<?= $isRelChecked ? ' is-selected' : '' ?>">
                                        <input class="form-check-input co-related-table-cb" type="checkbox" name="related_tables[]" value="<?= e($tbl) ?>"<?= $isRelChecked ? ' checked' : '' ?>>
                                        <span class="text-break"><?= e($tbl) ?></span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="text-center py-3 text-muted small d-none" id="relatedTablesEmpty">
                            <i class="bi bi-search d-block fs-5 mb-1" aria-hidden="true"></i>
                            No tables match your current search or filter.
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-outline-secondary" type="submit" name="action" value="tables" formnovalidate>
                        <i class="bi bi-arrow-repeat me-1"></i>Save Tables and Load Columns
                    </button>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">Connect to the product database to select tables.</p>
            <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Step 3: Configure Relationships -->
    <div class="co-card">
        <div class="co-card-header flex-wrap gap-2">
            <button type="button" class="btn btn-link text-start text-decoration-none p-0 flex-grow-1 text-dark" data-bs-toggle="collapse" data-bs-target="#step3Body" aria-expanded="true" aria-controls="step3Body">
                <h2 class="h6 fw-bold mb-0">3. Configure Relationships (Multi-Table)</h2>
                <small class="text-muted">Connect related tables directly to the primary table or nested through another related table. Leave empty for single-table catalogs.</small>
            </button>
            <div class="d-flex align-items-center gap-2">
                <span class="co-badge <?= $relations ? 'co-badge-indigo' : 'co-badge-neutral' ?>"><?= count($relations) ?> linked</span>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="addRelationBtn"><i class="bi bi-plus-lg me-1"></i>Add Relationship</button>
            </div>
        </div>
        <div id="step3Body" class="collapse show">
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
                                    <?php product_editor_options($activeTablesForMapping, $rel['source_table'] ?? ''); ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Source Key</label>
                                <select class="form-select form-select-sm rel-source-col" name="rel_source_column[]">
                                    <?php product_editor_options($columnsMap[$rel['source_table'] ?? ''] ?? [], $rel['source_column'] ?? ''); ?>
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
                                    <?php product_editor_options($activeTablesForMapping, $rel['target_table'] ?? ''); ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-2">
                                <label class="form-label small fw-semibold">Target Key</label>
                                <select class="form-select form-select-sm rel-target-col" name="rel_target_column[]">
                                    <?php product_editor_options($columnsMap[$rel['target_table'] ?? ''] ?? [], $rel['target_column'] ?? ''); ?>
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
                                <button type="button" class="btn btn-outline-danger remove-row-btn" title="Remove relationship"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($tableOptions): ?>
            <div class="co-card-body border-top">
                <button type="submit" name="action" value="draft" class="btn btn-outline-secondary" formnovalidate>Save Relationships</button>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <!-- Step 4: Map Fields & Filters -->
    <div class="co-card">
        <div class="co-card-header flex-wrap gap-2">
            <button type="button" class="btn btn-link text-start text-decoration-none p-0 flex-grow-1 text-dark" data-bs-toggle="collapse" data-bs-target="#step4Body" aria-expanded="true" aria-controls="step4Body">
                <h2 class="h6 fw-bold mb-0">4. Map Fields &amp; Filters</h2>
                <small class="text-muted">Map product, category, variant, media, attribute, pricing, availability and status columns. Product ID and Product Name are required.</small>
            </button>
            <span class="co-badge <?= (!empty($mapping['id']) && !empty($mapping['name'])) ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= count(array_filter($mapping)) ?> mapped</span>
        </div>
        <div id="step4Body" class="collapse show">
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
                        if ($currentVal !== '') {
                            [$mappedTable, $mappedColumn] = product_parse_mapped_field($currentVal, $form['source_name']);
                            if (!in_array($mappedColumn, $columnsMap[$mappedTable] ?? [], true)) {
                                echo '<option value="' . e($currentVal) . '" selected>' . e($currentVal) . ' (unavailable)</option>';
                            }
                        }
                        foreach ($columnsMap as $tbl => $cols) {
                            echo '<optgroup label="' . e($tbl) . '">';
                            foreach ($cols as $col) {
                                $optVal = count($columnsMap) > 1 ? ($tbl . '.' . $col) : $col;
                                $isSelected = $currentVal === $tbl . '.' . $col || ($tbl === $form['source_name'] && $currentVal === $col);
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
            $renderFieldGroup('Media / Image Fields (Optional)', $mediaFields);
            $renderFieldGroup('Variant Fields (Optional)', $variantFields);
            $renderFieldGroup('Attribute Fields (Optional)', $attributeFields);
            ?>

            <div class="border-top pt-3">
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                    <div>
                        <h3 class="h6 fw-semibold mb-0">Configurable Catalog Filters (Optional)</h3>
                        <small class="text-muted">Filter active products, published items or available variants using safe column comparisons.</small>
                    </div>
                    <button type="button" class="btn btn-outline-secondary" id="addFilterBtn"><i class="bi bi-plus-lg me-1"></i>Add Filter</button>
                </div>
                <div id="filtersContainer" class="d-flex flex-column gap-2">
                    <?php foreach ($filters as $flt): ?>
                        <div class="border rounded-3 p-2 filter-row">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-3">
                                    <label class="form-label small fw-semibold">Table</label>
                                    <select class="form-select form-select-sm flt-table" name="flt_table[]">
                                        <?php product_editor_options($activeTablesForMapping, $flt['table'] ?? ''); ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-3">
                                    <label class="form-label small fw-semibold">Column</label>
                                    <select class="form-select form-select-sm flt-col" name="flt_column[]">
                                        <?php product_editor_options($columnsMap[$flt['table'] ?? ''] ?? [], $flt['column'] ?? ''); ?>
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
                                    <div class="flex-grow-1 flt-val-wrap">
                                        <label class="form-label small fw-semibold">Value</label>
                                        <input type="text" class="form-control form-control-sm flt-val" name="flt_value[]" maxlength="120" value="<?= e($flt['value'] ?? '') ?>" placeholder="1">
                                    </div>
                                    <button type="button" class="btn btn-outline-danger remove-row-btn" title="Remove filter"><i class="bi bi-trash"></i></button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="row g-3">
                <?php
                settings_input('image_base_url', 'Product Image Base URL (Optional)', $form['image_base_url'], 'url', 'maxlength="512"');
                settings_input('website_url', 'Business Website URL (Optional)', $form['website_url'], 'url', 'maxlength="512"');
                ?>
            </div>
            <?php if ($tableOptions): ?>
                <div><button type="submit" name="action" value="draft" class="btn btn-outline-secondary" formnovalidate>Save Draft</button></div>
            <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<!-- Step 5: Preview Products -->
<div class="co-card mt-4" id="catalog-preview">
    <div class="co-card-header flex-wrap gap-2">
        <div>
            <h2 class="h6 fw-bold mb-0">5. Preview Products</h2>
            <small class="text-muted">Sample read-only rows from your catalog mapping (up to 5 shown here).</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($tableOptions): ?>
                <button type="submit" form="productSourceForm" name="action" value="preview" class="btn btn-outline-primary"><i class="bi bi-eye me-1"></i>Preview Products</button>
            <?php endif; ?>
            <a href="<?= e(app_url('libraries/products.php')) ?>" class="btn btn-outline-secondary align-content-center">Open Product Library</a>
        </div>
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
                                    <?php if (!empty($row['gallery'])): ?>
                                        <span class="badge text-bg-light border"><?= count($row['gallery']) ?> image(s)</span>
                                    <?php elseif (!empty($row['image'])): ?>
                                        <span class="badge text-bg-light border">1 image</span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['variants'])): ?>
                                        <span class="badge text-bg-light border"><?= count($row['variants']) ?> variant(s)</span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['attributes'])): ?>
                                        <span class="badge text-bg-light border"><?= count($row['attributes']) ?> attr(s)</span>
                                    <?php endif; ?>
                                    <?php if (empty($row['gallery']) && empty($row['image']) && empty($row['variants']) && empty($row['attributes'])): ?>—<?php endif; ?>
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

<div class="co-card mt-4">
    <div class="co-card-header">
        <div>
            <h2 class="h6 fw-bold mb-0">6. Verify and Activate</h2>
            <small class="text-muted">Studio checks the mappings and reads sample products before activating the source.</small>
        </div>
    </div>
    <div class="co-card-body d-flex flex-wrap gap-2">
        <?php if ($tableOptions): ?>
            <button type="submit" form="productSourceForm" name="action" value="save" class="btn btn-primary co-btn-primary"><i class="bi bi-check2 me-1"></i>Verify and Save</button>
        <?php endif; ?>
        <?php if ($hasDraft): ?>
            <button type="submit" form="productSourceForm" name="action" value="discard" class="btn btn-outline-secondary" formnovalidate>Discard Draft</button>
        <?php endif; ?>
        <?php if (!empty($source['active'])): ?>
            <button type="submit" form="productSourceForm" name="action" value="disconnect" class="btn btn-outline-secondary" formnovalidate>Disconnect</button>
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
        const prev = $(colSelect).val() || '';
        $(colSelect).html(buildOptions(columnsMap[tbl] || [], prev, false));
        if ($(colSelect).data('select2')) {
            $(colSelect).trigger('change.select2');
        }
    }

    function filterRelatedTables() {
        var q = ($('#relatedTableSearch').val() || '').trim().toLowerCase();
        var selectedOnly = $('#relatedSelectedOnly').is(':checked');
        var visible = 0;
        var selectedCount = 0;
        $('.co-related-table-item').each(function () {
            var $item = $(this);
            var tbl = String($item.attr('data-table') || '');
            var checked = $item.find('.co-related-table-cb').is(':checked');
            $item.find('.co-table-picker-item').toggleClass('is-selected', checked);
            if (checked) selectedCount++;
            var show = (!q || tbl.indexOf(q) !== -1) && (!selectedOnly || checked);
            $item.toggleClass('d-none', !show);
            if (show) visible++;
        });
        $('#relatedSelectedCount').text(selectedCount + ' selected');
        $('#clearRelatedTablesBtn').prop('disabled', selectedCount === 0);
        $('#relatedTablesEmpty').toggleClass('d-none', visible > 0);
    }

    $('#relatedTableSearch').on('input', filterRelatedTables);
    $('#relatedSelectedOnly').on('change', filterRelatedTables);
    $(document).on('change', '.co-related-table-cb', filterRelatedTables);
    $('#clearRelatedTablesBtn').on('click', function () {
        if (!$('.co-related-table-cb:checked').length) {
            return;
        }
        if (!window.confirm('Clear all selected related tables?')) {
            return;
        }
        $('.co-related-table-cb').prop('checked', false);
        filterRelatedTables();
    });

    function syncFilterValue(row) {
        var op = $(row).find('.flt-op').val();
        var needsValue = op !== 'IS NULL' && op !== 'IS NOT NULL';
        $(row).find('.flt-val-wrap').prop('hidden', !needsValue);
    }

    $('#source_name').on('change', function () {
        var pkSelect = $('#primary_key');
        if (pkSelect.is('select')) {
            syncColumns(this, pkSelect);
        }
    });

    $(document).on('change', '.rel-source-table', function () {
        syncColumns(this, $(this).closest('.relation-row').find('.rel-source-col'));
    });
    $(document).on('change', '.rel-target-table', function () {
        syncColumns(this, $(this).closest('.relation-row').find('.rel-target-col'));
    });
    $(document).on('change', '.flt-table', function () {
        syncColumns(this, $(this).closest('.filter-row').find('.flt-col'));
    });
    $(document).on('change', '.flt-op', function () {
        syncFilterValue($(this).closest('.filter-row'));
    });
    $(document).on('click', '.remove-row-btn', function () {
        $(this).closest('.relation-row, .filter-row').remove();
    });
    $('.filter-row').each(function () {
        syncFilterValue(this);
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
            '<div class="col-12 col-sm-6 col-lg-2 d-flex gap-2 align-items-end"><div class="flex-grow-1"><label class="form-label small fw-semibold">Purpose</label><select class="form-select form-select-sm" name="rel_role[]">' + buildOptions(relRoles, 'general', true) + '</select></div><button type="button" class="btn btn-outline-danger remove-row-btn" title="Remove relationship"><i class="bi bi-trash"></i></button></div>' +
            '</div></div>'
        );
        $('#relationsContainer').append(row);
        if (window.CreativeOps && window.CreativeOps.initSelect2) {
            window.CreativeOps.initSelect2(row);
        }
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
            '<div class="col-12 col-sm-3 d-flex gap-2 align-items-end"><div class="flex-grow-1 flt-val-wrap"><label class="form-label small fw-semibold">Value</label><input type="text" class="form-control form-control-sm flt-val" name="flt_value[]" maxlength="120" placeholder="1"></div><button type="button" class="btn btn-outline-danger remove-row-btn" title="Remove filter"><i class="bi bi-trash"></i></button></div>' +
            '</div></div>'
        );
        $('#filtersContainer').append(row);
        if (window.CreativeOps && window.CreativeOps.initSelect2) {
            window.CreativeOps.initSelect2(row);
        }
    });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
