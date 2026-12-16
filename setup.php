<?php
/**
 * CreativeOps Studio — Installation Validation & First-Time Administrator Setup
 *
 * Permanently disabled as soon as at least one administrator account exists.
 */
require_once __DIR__ . '/includes/private_assets.php';

$requiredTables = [
    'activity_logs', 'admin_users', 'ai_models', 'api_providers', 'api_usage_logs',
    'app_settings', 'brand_settings', 'login_attempts', 'product_source_config', 'product_source_drafts',
    'prompt_templates', 'script_drafts', 'script_versions', 'voice_configurations', 'voiceover_generations',
    'media_assets', 'campaign_media_plans', 'campaign_media_scenes', 'stock_search_cache', 'media_usage_logs',
    'render_music', 'campaign_render_preferences', 'render_jobs', 'render_job_media',
];
$requiredExtensions = ['pdo_mysql', 'fileinfo', 'curl', 'sodium', 'mbstring', 'session', 'openssl'];

$checks = [
    'php_version' => [
        'label' => 'PHP Version (8.3+ recommended)',
        'ok' => version_compare(PHP_VERSION, '8.3.0', '>='),
        'detail' => 'Detected PHP ' . PHP_VERSION,
    ],
    'extensions' => [
        'label' => 'Required PHP Extensions',
        'ok' => true,
        'detail' => 'All required extensions loaded',
    ],
    'private_assets' => [
        'label' => 'Private Audio and Media Storage',
        'ok' => false,
        'detail' => 'Set asset_storage_path to a writable directory outside the website document root.',
    ],
    'http_protection' => [
        'label' => 'HTTP Access Protection (.htaccess)',
        'ok' => false,
        'detail' => 'Required .htaccess protection files are missing.',
    ],
    'private_config' => [
        'label' => 'Private Configuration & Encryption Key',
        'ok' => false,
        'detail' => 'Copy config/private.sample.php to config/private.php and configure database credentials.',
    ],
    'database' => [
        'label' => 'Database Connectivity',
        'ok' => false,
        'detail' => 'Waiting for valid private configuration.',
    ],
    'tables' => [
        'label' => 'Required Database Tables',
        'ok' => false,
        'detail' => 'Import database/schema.sql into your application database.',
    ],
    'storage' => [
        'label' => 'Project Storage Permissions',
        'ok' => false,
        'detail' => 'Ensure the storage/ directory inside the project is writable by PHP.',
    ],
];

$missingExts = array_filter($requiredExtensions, static function (string $ext): bool {
    return !extension_loaded($ext);
});
if ($missingExts) {
    $checks['extensions']['ok'] = false;
    $checks['extensions']['detail'] = 'Missing extensions: ' . implode(', ', $missingExts);
}

$htaccessFiles = [
    __DIR__ . '/.htaccess',
    __DIR__ . '/config/.htaccess',
    __DIR__ . '/storage/.htaccess',
    __DIR__ . '/database/.htaccess',
    __DIR__ . '/includes/.htaccess',
    __DIR__ . '/docs/.htaccess',
    __DIR__ . '/integrations/.htaccess',
];
$missingHtaccess = array_filter($htaccessFiles, static function (string $file): bool {
    return !is_file($file);
});
if (!$missingHtaccess) {
    $checks['http_protection']['ok'] = true;
    $checks['http_protection']['detail'] = 'Protection rules present; browser check will verify server enforcement.';
}

if (!is_dir(STORAGE_PATH) && is_writable(__DIR__)) {
    @mkdir(STORAGE_PATH, 0750, true);
}
if (is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH)) {
    if (!is_dir(LOGS_PATH)) {
        @mkdir(LOGS_PATH, 0750, true);
    }
    $checks['storage']['ok'] = true;
    $checks['storage']['detail'] = 'Project storage/ directory is writable.';
}

$rawConfig = null;
$config = null;
$db = null;
$adminCount = null;
$hasInstallToken = false;

if ($checks['http_protection']['ok']) {
    try {
        $rawConfig = load_raw_private_config(true);
    } catch (Throwable $e) {
        // Keep generic actionable message; never expose paths or secrets.
    }
}

if ($rawConfig !== null) {
    try {
        $db = connect_main_database(true);
        $checks['database']['ok'] = true;
        $checks['database']['detail'] = 'Connected to application database.';

        $existingTables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $missingTables = array_diff($requiredTables, $existingTables);
        if (!$missingTables) {
            $checks['tables']['ok'] = true;
            $checks['tables']['detail'] = 'All ' . count($requiredTables) . ' required tables verified.';
            $adminCount = (int) $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
        } else {
            $checks['tables']['detail'] = 'Missing ' . count($missingTables) . ' table(s). Import database/schema.sql.';
        }
    } catch (Throwable $e) {
        $checks['database']['detail'] = 'Could not connect. Verify database host, port, name, username, and password in config/private.php.';
    }
}

// Permanently disable web setup once an administrator exists (before touching encryption_key).
if ($adminCount !== null && $adminCount > 0) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(403);
        exit('Setup is permanently disabled.');
    }
    redirect_to('index.php');
}

// Auto-generate and persist encryption_key during initial setup only if missing/empty.
if ($rawConfig !== null) {
    try {
        $existingKey = $rawConfig['data']['encryption_key'] ?? '';
        $wasMissing = !is_string($existingKey) || trim($existingKey) === '';
        ensure_private_encryption_key();
        $config = private_config(true);
        $checks['private_config']['ok'] = true;
        $checks['private_config']['detail'] = $wasMissing
            ? 'Private configuration verified and encryption key automatically generated.'
            : 'Private configuration and existing encryption key verified.';
        $token = $config['install_token'] ?? '';
        $hasInstallToken = is_string($token) && strlen(trim($token)) >= 16;
    } catch (Throwable $e) {
        $checks['private_config']['detail'] = $e->getMessage();
    }
}

if ($checks['private_config']['ok']) {
    try {
        private_asset_directory('', true);
        $checks['private_assets']['ok'] = true;
        $checks['private_assets']['detail'] = 'Private asset directory is writable and outside the website document root.';
    } catch (InvalidArgumentException $error) {
        $checks['private_assets']['detail'] = $error->getMessage();
    }
}

$allReady = $checks['extensions']['ok']
    && $checks['http_protection']['ok']
    && $checks['private_config']['ok']
    && $checks['private_assets']['ok']
    && $checks['database']['ok']
    && $checks['tables']['ok'];

$setupError = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!$allReady || $db === null || !$hasInstallToken) {
        http_response_code(403);
        $setupError = 'Installation requirements or one-time install token are not ready.';
    } else {
        $tokenInput = trim(post_value('install_token'));
        $name = trim(post_value('name'));
        $email = strtolower(trim(post_value('email')));
        $password = post_value('password');
        $confirm = post_value('confirm_password');

        try {
            if (!reserve_login_attempt($db, 'setup')) {
                http_response_code(429);
                $setupError = 'Too many setup attempts. Please try again in 15 minutes.';
            } elseif (!hash_equals(trim((string) $config['install_token']), $tokenInput)) {
                $setupError = 'The installation token is incorrect.';
            } elseif ($name === '' || mb_strlen($name, 'UTF-8') > 120 || !mb_check_encoding($name, 'UTF-8')) {
                $setupError = 'Enter an administrator name (1 to 120 characters).';
            } elseif (!valid_admin_email($email)) {
                $setupError = 'Enter a valid email address.';
            } elseif ($password !== $confirm || !valid_admin_password($password)) {
                $setupError = 'Passwords must match and contain at least 8 characters and at most 72 bytes.';
            } else {
                $db->beginTransaction();
                $count = (int) $db->query('SELECT COUNT(*) FROM admin_users FOR UPDATE')->fetchColumn();
                if ($count > 0) {
                    $db->rollBack();
                    http_response_code(403);
                    exit('Setup is permanently disabled.');
                }
                $hash = password_hash($password, PASSWORD_BCRYPT, STUDIO_PASSWORD_OPTIONS);
                $stmt = $db->prepare('INSERT INTO admin_users (name, email, password_hash, active) VALUES (?, ?, ?, 1)');
                $stmt->execute([$name, $email, $hash]);
                $newId = (int) $db->lastInsertId();
                audit_change($db, $newId, 'created', 'admin_user', $newId, ['name', 'email', 'password']);
                $db->commit();
                redirect_to('index.php?setup=1');
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $setupError = 'Could not complete administrator setup. Please try again.';
        }
    }
}

$pageTitle = 'Workspace Setup';
$isAuthPage = true;
include __DIR__ . '/includes/header.php';
?>
<div class="co-auth-container">
    <div class="co-auth-card" style="max-width: 620px;">
        <div class="d-flex align-items-center gap-3 mb-4">
            <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="CreativeOps Studio" width="42" height="42">
            <div>
                <h1 class="h5 fw-bold mb-0">CreativeOps Studio Setup</h1>
                <p class="text-muted small mb-0">Installation validation &amp; first-time administrator provisioning</p>
            </div>
        </div>

        <h2 class="small fw-bold text-uppercase text-muted mb-2">Installation Checklist</h2>
        <div class="list-group mb-4">
            <?php foreach ($checks as $key => $check): ?>
                <div class="list-group-item d-flex align-items-start justify-content-between gap-3 py-2" id="check-<?= e($key) ?>">
                    <div>
                        <div class="fw-semibold small"><?= e($check['label']) ?></div>
                        <div class="text-muted check-detail" style="font-size: 0.78rem;"><?= e($check['detail']) ?></div>
                    </div>
                    <?php if ($check['ok']): ?>
                        <span class="co-badge co-badge-success flex-shrink-0 check-badge"><i class="bi bi-check-circle"></i>Ready</span>
                    <?php elseif ($key === 'php_version' || $key === 'storage'): ?>
                        <span class="co-badge co-badge-warning flex-shrink-0 check-badge"><i class="bi bi-exclamation-triangle"></i>Check</span>
                    <?php else: ?>
                        <span class="co-badge co-badge-danger flex-shrink-0 check-badge"><i class="bi bi-x-circle"></i>Action Needed</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div id="http-fail-closed-alert" class="alert alert-danger small d-none" role="alert">
            <strong>Security Check Failed:</strong> Direct HTTP access to sensitive files is not blocked on this server. Enable Apache <code>AllowOverride All</code> (<code>.htaccess</code>) or configure server deny rules before continuing.
        </div>

        <?php if (!$allReady): ?>
            <div class="alert alert-light border small mb-0">
                <strong>Next steps:</strong> Complete the items marked <em>Action Needed</em> above, then reload this page to create your administrator account.
            </div>
        <?php elseif (!$hasInstallToken): ?>
            <div class="alert alert-warning small mb-0">
                <strong>One-time setup token required:</strong> Add <code>'install_token'</code> (at least 16 characters) to <code>config/private.php</code> to enable web setup, or provision the first administrator via CLI using <code>php database/create_admin.php</code>.
            </div>
        <?php else: ?>
            <h2 class="h6 fw-bold mb-3">Create First Administrator</h2>
            <?php if ($setupError !== ''): ?>
                <div class="alert alert-danger small" role="alert"><?= e($setupError) ?></div>
            <?php endif; ?>
            <form method="post" class="row g-3" id="setup-admin-form">
                <?php csrf_field(); ?>
                <div class="col-12">
                    <label class="form-label small fw-semibold" for="install_token">One-Time Installation Token *</label>
                    <input type="password" class="form-control" id="install_token" name="install_token" required autocomplete="off" placeholder="From config/private.php">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="name">Administrator Name *</label>
                    <input type="text" class="form-control" id="name" name="name" value="<?= e($name) ?>" maxlength="120" required placeholder="Studio Administrator">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="email">Administrator Email *</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" maxlength="254" required placeholder="admin@example.com">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="password">Password *</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">
                        <button class="btn btn-outline-secondary co-pw-toggle" type="button" data-target="password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                    <div class="form-text">Use at least 8 characters.</div>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label small fw-semibold" for="confirm_password">Confirm Password *</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" maxlength="72" required autocomplete="new-password">
                        <button class="btn btn-outline-secondary co-pw-toggle" type="button" data-target="confirm_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" id="setup-submit-btn" class="btn btn-primary co-btn-primary w-100">Create Administrator &amp; Finish Setup</button>
                </div>
            </form>
            <script>
            document.querySelectorAll('.co-pw-toggle').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var input = document.getElementById(btn.getAttribute('data-target'));
                    var icon = btn.querySelector('i');
                    var show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                });
            });
            </script>
        <?php endif; ?>
        <script>
        (function () {
            var probes = [
                <?= json_encode(app_url('config/private.sample.php')) ?>,
                <?= json_encode(app_url('database/schema.sql')) ?>,
                <?= json_encode(app_url('storage/.htaccess')) ?>
            ];
            Promise.all(probes.map(function (url) {
                return fetch(url, { method: 'GET', cache: 'no-store', credentials: 'same-origin' })
                    .then(function (res) { return res.status; })
                    .catch(function () { return 0; });
            })).then(function (statuses) {
                var exposed = statuses.some(function (s) { return s === 200; });
                var item = document.getElementById('check-http_protection');
                if (!item) return;
                var detail = item.querySelector('.check-detail');
                var badge = item.querySelector('.check-badge');
                if (exposed) {
                    if (detail) detail.textContent = 'Direct HTTP access to sensitive files returned HTTP 200. Enable .htaccess or server deny rules.';
                    if (badge) {
                        badge.className = 'co-badge co-badge-danger flex-shrink-0 check-badge';
                        badge.innerHTML = '<i class="bi bi-x-circle"></i>Action Needed';
                    }
                    var alertBox = document.getElementById('http-fail-closed-alert');
                    if (alertBox) alertBox.classList.remove('d-none');
                    var submitBtn = document.getElementById('setup-submit-btn');
                    if (submitBtn) submitBtn.disabled = true;
                } else if (statuses.every(function (s) { return s === 403 || s === 404; })) {
                    if (detail) detail.textContent = 'Verified: direct HTTP access to sensitive files is blocked (403/404).';
                }
            });
        })();
        </script>
    </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
