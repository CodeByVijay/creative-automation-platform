<?php
require_once __DIR__ . '/../config/product_database.php';
$admin = require_admin();
$db = main_database();
$error = '';
$inspectMessage = '';
$fields = product_fields();
$source = product_source($db) ?? [];
$form = [
    'db_host' => $source['db_host'] ?? '',
    'db_port' => $source['db_port'] ?? 3306,
    'db_name' => $source['db_name'] ?? '',
    'db_username' => $source['db_username'] ?? '',
    'source_name' => $source['source_name'] ?? '',
    'image_base_url' => $source['image_base_url'] ?? '',
    'website_url' => $source['website_url'] ?? '',
];
$mapping = json_decode($source['field_mapping'] ?? '{}', true);
if (!is_array($mapping)) {
    $mapping = [];
}

$availableTables = [];
$availableColumns = [];
$previewRows = [];
$catalogStatusError = '';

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
        $form['source_name'] = setting_text('source_name', 'Approved catalog table or view', 64, $action !== 'inspect');
        $form['image_base_url'] = setting_text('image_base_url', 'Product image base URL', 512, false);
        $form['website_url'] = setting_text('website_url', 'Business website URL', 512, false);

        $mapping = [];
        foreach ($fields as $key => $label) {
            $column = setting_text('field_' . $key, $label . ' column', 64, false);
            if ($column !== '') {
                if (!product_identifier($column)) {
                    throw new InvalidArgumentException('Enter a valid column name for ' . $label . '.');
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
            $availableTables = product_catalog_sources($productDb, $form['db_name']);
        } catch (PDOException $exception) {
            throw new InvalidArgumentException('Could not connect to the catalog. Check the host, port, database, username and password.');
        }
        if (!$availableTables) {
            throw new InvalidArgumentException('The account needs a direct SELECT grant on an approved table or view.');
        }
        if (!$usesSavedPassword) {
            $_SESSION['product_source_draft'] = [
                'connection' => $connection, 'password' => $effectivePassword, 'expires' => time() + 600,
            ];
        }
        if ($action === 'inspect' && $form['source_name'] === '' && count($availableTables) === 1) {
            $form['source_name'] = $availableTables[0];
        }
        if ($form['source_name'] !== '') {
            if (!in_array($form['source_name'], $availableTables, true)) {
                throw new InvalidArgumentException('Select an approved table or view from the catalog list.');
            }
            $availableColumns = product_catalog_columns($productDb, $form['db_name'], $form['source_name']);
        }

        if ($action === 'inspect') {
            $inspectMessage = $availableColumns ? 'Catalog columns loaded. Map Product ID and Product Name below.'
                : 'Catalog connection verified. Select a table or view, then load its columns.';
        } else {
            $form['image_base_url'] = public_https_url($form['image_base_url'], 'Product image base URL');
            $form['website_url'] = public_https_url($form['website_url'], 'Business website URL');
            $values = $form + [
                'db_password' => $effectivePassword,
                'field_mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
                'active' => 1,
            ];
            try {
                $verify = $productDb->prepare(product_select($productDb, $values) . ' LIMIT 0');
                $verify->execute();
            } catch (PDOException $exception) {
                throw new InvalidArgumentException('Unable to read the mapped columns. Check the catalog column grants.');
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
                        image_base_url = :image_base_url, website_url = :website_url, active = :active WHERE id = 1');
                } else {
                    $save = $db->prepare('INSERT INTO product_source_config (id, db_host, db_port, db_name, db_username,
                        db_password, source_name, field_mapping, image_base_url, website_url, active) VALUES
                        (1, :db_host, :db_port, :db_name, :db_username, :db_password, :source_name, :field_mapping, :image_base_url, :website_url, :active)');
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
            $availableTables = product_catalog_sources($productDb, $source['db_name']);
            if (in_array($source['source_name'], $availableTables, true)) {
                $availableColumns = product_catalog_columns($productDb, $source['db_name'], $source['source_name']);
            }
            $previewRows = product_catalog($source, 5, $productDb);
        } catch (InvalidArgumentException $exception) {
            $catalogStatusError = $exception->getMessage();
        } catch (Throwable $exception) {
            $catalogStatusError = 'The product database is currently unavailable. Check the saved connection details.';
        }
    }
}

$pageTitle = 'Product Source';
$pageSubtitle = 'Connect a read-only product table or approved view in four steps';
$activePage = 'set_product';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
if ($inspectMessage !== ''): ?>
    <div class="alert alert-success small" role="status"><?= e($inspectMessage) ?></div>
<?php endif;
if ($catalogStatusError !== ''): ?>
    <div class="alert alert-warning small" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= e($catalogStatusError) ?></div>
<?php endif; ?>

<form method="post" class="d-flex flex-column gap-4">
    <?php csrf_field(); ?>

    <!-- Step 1: Database Connection -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">1. Database Connection (Read-Only)</h2>
                <small class="text-muted">Use a dedicated MySQL account with SELECT permission only on your approved product catalog.</small>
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
            settings_input('image_base_url', 'Product Image Base URL (Optional)', $form['image_base_url'], 'url', 'maxlength="512" placeholder="https://cdn.example.com/products/"', 'Prepended to relative product image paths.');
            settings_input('website_url', 'Business Website URL (Optional)', $form['website_url'], 'url', 'maxlength="512" placeholder="https://example.com"');
            ?>
            <div class="col-12">
                <button type="submit" name="action" value="inspect" class="btn btn-outline-secondary btn-sm" formnovalidate>
                    <i class="bi bi-database-check me-1"></i>Load Tables &amp; Columns
                </button>
            </div>
        </div>
    </div>

    <!-- Step 2: Table or Approved View Selection -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">2. Product Table or Approved View</h2>
                <small class="text-muted">Use a table or view granted to this account for catalog access.</small>
            </div>
        </div>
        <div class="co-card-body row g-3">
            <?php if ($availableTables): ?>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="source_name">Catalog Table or View *</label>
                    <select class="form-select" id="source_name" name="source_name" required>
                        <option value="">-- Select permitted table/view --</option>
                        <?php foreach ($availableTables as $tbl): ?>
                            <option value="<?= e($tbl) ?>"<?= selected_option($form['source_name'], $tbl) ?>><?= e($tbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">After choosing a different source, load its columns before mapping.</div>
                </div>
            <?php else: ?>
                <?php settings_input('source_name', 'Approved Catalog Table or View *', $form['source_name'], 'text', 'maxlength="64" required placeholder="v_public_products"', 'Click "Load Tables &amp; Columns" above to select from database metadata, or enter the exact name.'); ?>
            <?php endif; ?>
            <?php if ($availableTables): ?>
                <div class="col-12">
                    <button class="btn btn-outline-secondary btn-sm" type="submit" name="action" value="inspect" formnovalidate>Load Columns</button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Step 3: Product Field Mapping -->
    <div class="co-card">
        <div class="co-card-header">
            <div>
                <h2 class="h6 fw-bold mb-0">3. Product Field Mapping</h2>
                <small class="text-muted">Map your catalog columns to CreativeOps Studio fields. Product ID and Product Name are required.</small>
            </div>
        </div>
        <div class="co-card-body row g-3">
            <?php foreach ($fields as $key => $label):
                $required = in_array($key, ['id', 'name'], true);
                $currentVal = $mapping[$key] ?? '';
                if ($availableColumns): ?>
                    <div class="col-12 col-sm-6">
                        <label class="form-label small fw-semibold" for="field_<?= e($key) ?>"><?= e($label) ?><?= $required ? ' *' : ' (Optional)' ?></label>
                        <select class="form-select" id="field_<?= e($key) ?>" name="field_<?= e($key) ?>"<?= $required ? ' required' : '' ?>>
                            <option value=""><?= $required ? '-- Select column --' : '-- Not mapped --' ?></option>
                            <?php foreach ($availableColumns as $col): ?>
                                <option value="<?= e($col) ?>"<?= selected_option($currentVal, $col) ?>><?= e($col) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else:
                    settings_input('field_' . $key, $label . ($required ? ' Column *' : ' Column (Optional)'), $currentVal, 'text', 'maxlength="64"' . ($required ? ' required' : ''));
                endif;
            endforeach; ?>
            <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                <button type="submit" name="action" value="save" class="btn btn-primary co-btn-primary"><i class="bi bi-check2 me-1"></i>Verify and Save</button>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/product_source.php')) ?>">Cancel</a>
                <?php if (!empty($source['active'])): ?>
                    <button class="btn btn-outline-secondary" name="action" value="disconnect" type="submit" formnovalidate>Disconnect</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<!-- Step 4: Product Preview -->
<div class="co-card mt-4">
    <div class="co-card-header">
        <div>
            <h2 class="h6 fw-bold mb-0">4. Product Preview</h2>
            <small class="text-muted">Sample read-only rows from your active catalog mapping (up to 5 shown here).</small>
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
                            <th>Weight / Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previewRows as $row): ?>
                            <tr>
                                <td><code><?= e((string) ($row['id'] ?? '')) ?></code></td>
                                <td class="fw-semibold"><?= e((string) ($row['name'] ?? '')) ?></td>
                                <td><?= e((string) ($row['category'] ?? '—')) ?></td>
                                <td><?= e((string) ($row['price'] ?? '—')) ?></td>
                                <td><?= e(trim(($row['weight'] ?? '') . ' ' . ($row['quantity'] ?? '')) ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <?php render_empty_state('bi-box-seam', 'No catalog preview available', 'Verify and save an active product source above to preview mapped products.'); ?>
        <?php endif; ?>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
