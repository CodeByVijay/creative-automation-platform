<?php
require_once __DIR__ . '/../integrations/openai_chat.php';
$admin = require_admin();
$db = main_database();
$services = ['script' => 'Scripts & Storyboards', 'tts' => 'Text-to-Speech', 'stock' => 'Stock Media'];
$authMethods = ['header' => 'API key header', 'bearer' => 'Bearer token', 'query' => 'Query parameter', 'none' => 'No authentication'];
$chatProtocols = ['' => 'Not configured', 'openai_chat' => 'OpenAI-compatible chat'];
$presets = [
    'auvryn' => [
        'label' => 'Auvryn Claude — AI Script Generation',
        'name' => 'Auvryn Claude',
        'service_type' => 'script',
        'base_url' => 'https://auvryn.online/api/v1',
        'endpoint' => '/chat/completions',
        'chat_protocol' => 'openai_chat',
        'models_endpoint' => '/models',
        'video_endpoint' => '',
        'auth_method' => 'bearer',
        'auth_name' => '',
        'timeout_seconds' => 30,
        'price_unit' => 'per 1M tokens',
        'hint' => 'Enter the gateway API key, then add a model under AI Models. Verify the URL against your account.',
    ],
    'sarvam' => [
        'label' => 'Sarvam AI — Voice Generation',
        'name' => 'Sarvam AI',
        'service_type' => 'tts',
        'base_url' => 'https://api.sarvam.ai',
        'endpoint' => '/text-to-speech',
        'video_endpoint' => '',
        'auth_method' => 'header',
        'auth_name' => 'api-subscription-key',
        'timeout_seconds' => 30,
        'price_unit' => 'per 1K chars',
        'hint' => 'Sarvam AI endpoint and subscription header are prefilled. Enter your API key to enable.',
    ],
    'pixabay' => [
        'label' => 'Pixabay — Stock Images and Videos',
        'name' => 'Pixabay',
        'service_type' => 'stock',
        'base_url' => 'https://pixabay.com',
        'endpoint' => '/api/',
        'video_endpoint' => '/api/videos/',
        'auth_method' => 'query',
        'auth_name' => 'key',
        'timeout_seconds' => 20,
        'price_unit' => 'per request',
        'hint' => 'Pixabay image and video paths are prefilled. Enter your Pixabay API key to enable.',
    ],
    'custom' => [
        'label' => 'Custom compatible provider',
        'name' => '',
        'service_type' => 'script',
        'base_url' => '',
        'endpoint' => '',
        'video_endpoint' => '',
        'chat_protocol' => 'openai_chat',
        'models_endpoint' => '',
        'auth_method' => 'bearer',
        'auth_name' => '',
        'timeout_seconds' => 30,
        'price_unit' => '',
        'hint' => 'Configure any compatible HTTPS provider. Open Advanced Settings if custom headers or paths are needed.',
    ],
];
$error = '';
$id = $_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : record_id();
$provider = [
    'name' => '', 'service_type' => 'script', 'base_url' => '', 'endpoint' => '', 'video_endpoint' => '',
    'chat_protocol' => '', 'models_endpoint' => '', 'auth_method' => 'header', 'auth_name' => '', 'timeout_seconds' => 30, 'price_inr' => '',
    'price_unit' => '', 'daily_budget_inr' => '', 'active' => 0, 'has_key' => 0, 'has_headers' => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = record_id();
    try {
        if (post_value('action') === 'test') {
            $savedProvider = chat_provider($db, $id, false);
            $availableModels = chat_provider_models($savedProvider);
            $models = $db->prepare('SELECT model_code FROM ai_models WHERE provider_id = ? AND active = 1');
            $models->execute([$id]);
            $configuredModels = $models->fetchAll(PDO::FETCH_COLUMN);
            $matched = count(array_intersect($configuredModels, $availableModels));
            $modelStatus = $configuredModels
                ? ' ' . $matched . ' of ' . count($configuredModels) . ' active Studio models were found.'
                : ' Add an AI model to use this provider in the wizard.';
            flash_success('Model list connection verified.' . $modelStatus);
            redirect_to('settings/api_configuration.php?edit=' . $id . '#providerForm');
        }
        $name = setting_text('name', 'Provider name', 100);
        $service = setting_choice('service_type', 'service type', $services);
        $chatProtocol = $service === 'script' ? setting_choice('chat_protocol', 'script protocol', $chatProtocols) : '';
        $method = setting_choice('auth_method', 'authentication method', $authMethods);
        $active = checked_setting('active');
        $apiKey = post_value('api_key');
        $headers = trim(post_value('headers'));
        if (strlen($apiKey) > 2048 || preg_match('/[\x00-\x20\x7f]/', $apiKey)) {
            throw new InvalidArgumentException('Enter an API key without spaces or control characters.');
        }
        if ($headers !== '') {
            $headerValues = json_decode($headers, false, 8);
            if (strlen($headers) > 4000 || !is_object($headerValues)) {
                throw new InvalidArgumentException('Additional headers must be a JSON object with text values.');
            }
            foreach ($headerValues as $headerName => $headerValue) {
                if (!preg_match('/\A[A-Za-z0-9-]{1,80}\z/', $headerName) || !is_string($headerValue)
                    || preg_match('/[\x00-\x1f\x7f]/', $headerValue)
                    || in_array(strtolower($headerName), ['host', 'content-length', 'transfer-encoding', 'connection', 'authorization', 'cookie', 'proxy-authorization', 'forwarded'], true)) {
                    throw new InvalidArgumentException('Enter valid additional headers. Use Authentication for the API key.');
                }
            }
        }
        $authName = in_array($method, ['query', 'header'], true) ? setting_text('auth_name', 'Authentication name', 80, false) : '';
        if ($method === 'header' && $authName === '') {
            $authName = 'x-api-key';
        }
        if ($method === 'query' && $authName === '') {
            $authName = 'key';
        }
        if (($authName !== '' && !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/', $authName))
            || ($method === 'header' && in_array(strtolower($authName), ['host', 'content-length', 'transfer-encoding', 'connection', 'cookie', 'proxy-authorization', 'forwarded'], true))) {
            throw new InvalidArgumentException('Enter a valid authentication header or parameter name.');
        }
        $endpoint = setting_text('endpoint', 'Endpoint path', 255, false);
        $modelsEndpoint = $chatProtocol !== '' ? setting_text('models_endpoint', 'Model list path', 255, false) : '';
        if ($chatProtocol !== '' && $endpoint === '') {
            throw new InvalidArgumentException('Enter the chat completion path in Advanced Settings.');
        }
        if ($modelsEndpoint !== '' && rtrim($modelsEndpoint, '/') === rtrim($endpoint, '/')) {
            throw new InvalidArgumentException('The model list path must be separate from the generation endpoint.');
        }
        if ($chatProtocol !== '' && $method === 'header' && !chat_header_allowed($authName)) {
            throw new InvalidArgumentException('Use Bearer token or enter a supported API key header name.');
        }
        $videoEndpoint = $service === 'stock' ? setting_text('video_endpoint', 'Video search path', 255, false) : '';
        foreach ([$endpoint, $videoEndpoint, $modelsEndpoint] as $path) {
            if (!valid_provider_path($path)) {
                throw new InvalidArgumentException('Endpoints must be paths on the API host, such as /chat/completions.');
            }
        }
        if ($chatProtocol !== '' && $headers !== '') {
            foreach ($headerValues as $headerName => $headerValue) {
                if (!chat_header_allowed($headerName) || ($method === 'header' && strcasecmp($authName, $headerName) === 0)) {
                    throw new InvalidArgumentException('Remove reserved or duplicate headers from Additional Headers.');
                }
            }
        }
        $baseUrl = public_https_url(setting_text('base_url', 'API URL', 512, (bool) $active), 'API URL');
        $db->beginTransaction();
        $query = $db->prepare('SELECT * FROM api_providers WHERE id = ? FOR UPDATE');
        $query->execute([$id]);
        $previous = $query->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($id && (!$previous || $previous['service_type'] !== $service)) {
            throw new InvalidArgumentException('Select an existing provider. Its service type stays fixed after creation.');
        }
        if ($previous && parse_url($previous['base_url'], PHP_URL_HOST) !== parse_url($baseUrl, PHP_URL_HOST)) {
            if (!empty($previous['api_key']) && $apiKey === '' && $method !== 'none' && !checked_setting('clear_key')) {
                throw new InvalidArgumentException('Enter a new API key or remove the saved key when changing the API host.');
            }
            if (!empty($previous['headers']) && $headers === '' && !checked_setting('clear_headers')) {
                throw new InvalidArgumentException('Replace or remove the saved additional headers when changing the API host.');
            }
        }
        if ($previous && $chatProtocol !== '' && $method !== $previous['auth_method']
            && !empty($previous['api_key']) && $method !== 'none' && $apiKey === '' && !checked_setting('clear_key')) {
            throw new InvalidArgumentException('Re-enter the API key when changing the authentication method.');
        }
        $savedKey = $previous['api_key'] ?? null;
        $savedHeaders = $previous['headers'] ?? null;
        if ($method === 'none' || checked_setting('clear_key')) {
            $savedKey = null;
        } elseif ($apiKey !== '') {
            $savedKey = encrypted_setting($apiKey, 'provider-key');
        }
        if (checked_setting('clear_headers')) {
            $savedHeaders = null;
        } elseif ($headers !== '') {
            $savedHeaders = encrypted_setting($headers, 'provider-headers');
        }
        if ($active && $method !== 'none' && $savedKey === null) {
            throw new InvalidArgumentException('Save an API key before enabling this provider.');
        }
        $values = [
            'name' => $name, 'service_type' => $service, 'base_url' => $baseUrl,
            'endpoint' => $endpoint, 'chat_protocol' => $chatProtocol, 'models_endpoint' => $modelsEndpoint, 'video_endpoint' => $videoEndpoint, 'auth_method' => $method,
            'auth_name' => $authName, 'api_key' => $savedKey, 'headers' => $savedHeaders,
            'timeout_seconds' => setting_integer('timeout_seconds', 'Request timeout', 1, 120),
            'price_inr' => setting_decimal('price_inr', 'Price', 0, 99999999, 6),
            'price_unit' => setting_text('price_unit', 'Pricing unit', 50, false),
            'daily_budget_inr' => setting_decimal('daily_budget_inr', 'Daily budget', 0, 100000000, 2),
            'active' => $active,
        ];
        if ($values['price_inr'] !== null && $values['price_unit'] === '') {
            throw new InvalidArgumentException('Enter a pricing unit for the provider rate.');
        }
        $changed = changed_fields($previous, $values);
        if (!$id) {
            $save = $db->prepare('INSERT INTO api_providers (name, service_type, base_url, endpoint, chat_protocol, models_endpoint, video_endpoint, auth_method,
                auth_name, api_key, headers, timeout_seconds, price_inr, price_unit, daily_budget_inr, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $save->execute(array_values($values));
            $savedId = (int) $db->lastInsertId();
        } elseif ($changed) {
            $save = $db->prepare('UPDATE api_providers SET name = ?, service_type = ?, base_url = ?, endpoint = ?, chat_protocol = ?, models_endpoint = ?, video_endpoint = ?,
                auth_method = ?, auth_name = ?, api_key = ?, headers = ?, timeout_seconds = ?, price_inr = ?, price_unit = ?,
                daily_budget_inr = ?, active = ? WHERE id = ?');
            $save->execute(array_merge(array_values($values), [$id]));
            $savedId = $id;
        }
        if ($changed) {
            audit_change($db, (int) $admin['id'], $id ? 'updated' : 'created', 'api_provider', $savedId, $changed);
        }
        $db->commit();
        flash_success('Provider saved.');
        redirect_to('settings/api_configuration.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            http_response_code(422);
            $error = 'A provider with this name already exists for the selected service. Configure it from the list or use a different name.';
        } elseif ($exception instanceof ChatProviderError) {
            http_response_code(502);
            $error = $exception->getMessage();
        } else {
            $error = settings_error($exception);
        }
    }
}
if ($id) {
    $query = $db->prepare('SELECT name, service_type, base_url, endpoint, chat_protocol, models_endpoint, video_endpoint, auth_method, auth_name, timeout_seconds,
        price_inr, price_unit, daily_budget_inr, active, api_key IS NOT NULL AS has_key, headers IS NOT NULL AS has_headers
        FROM api_providers WHERE id = ?');
    $query->execute([$id]);
    $provider = $query->fetch(PDO::FETCH_ASSOC);
    if (!$provider) {
        http_response_code(404);
        exit('Provider not found.');
    }
}
if ($error !== '' && post_value('action') !== 'test') {
    foreach (['name', 'auth_name', 'timeout_seconds', 'price_inr', 'price_unit', 'daily_budget_inr'] as $field) {
        $provider[$field] = post_value($field);
    }
    foreach (['endpoint', 'video_endpoint', 'models_endpoint'] as $field) {
        $path = post_value($field);
        if (preg_match('~\A(?:/[A-Za-z0-9._/\~-]*)?\z~', $path)) {
            $provider[$field] = $path;
        }
    }
    $submittedUrl = parse_url(post_value('base_url'));
    if (is_array($submittedUrl) && !array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($submittedUrl))) {
        $provider['base_url'] = post_value('base_url');
    }
    if (!$id && isset($services[post_value('service_type')])) {
        $provider['service_type'] = post_value('service_type');
    }
    if (isset($authMethods[post_value('auth_method')])) {
        $provider['auth_method'] = post_value('auth_method');
    }
    if (isset($chatProtocols[post_value('chat_protocol')])) {
        $provider['chat_protocol'] = post_value('chat_protocol');
    }
    $provider['active'] = checked_setting('active');
}
$query = $db->prepare('SELECT id, name, service_type, base_url, active, api_key IS NOT NULL AS has_key FROM api_providers ORDER BY id');
$query->execute();
$providers = $query->fetchAll(PDO::FETCH_ASSOC);
foreach ($presets as &$preset) {
    foreach ($providers as $row) {
        if ($preset['name'] === $row['name'] && $preset['service_type'] === $row['service_type']) {
            $preset['edit_url'] = app_url('settings/api_configuration.php?edit=' . $row['id'] . '#providerForm');
            break;
        }
    }
}
unset($preset);
$pageTitle = 'API Configuration';
$pageSubtitle = 'Configure external providers for AI scripts, voiceovers, and stock media';
$activePage = 'set_api';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
$showForm = $id || $error !== '' || isset($_GET['add']);
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(app_url('settings/ai_models.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-stars me-1"></i>AI Models</a>
        <a href="<?= e(app_url('libraries/voices.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-mic me-1"></i>Voice Library</a>
    </div>
    <a href="<?= e(app_url('settings/api_configuration.php?add=1#providerForm')) ?>" class="btn btn-primary co-btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Provider</a>
</div>

<div class="co-card mb-4">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">Configured Providers (<?= count($providers) ?>)</h2>
        <span class="small text-muted">Connection tests use the saved model list endpoint</span>
    </div>
    <div class="co-card-body">
        <?php if (!$providers): ?>
            <?php render_empty_state('bi-plug', 'No providers configured yet', 'Add Auvryn Claude, Sarvam AI, Pixabay, or any compatible HTTPS provider.', 'Add Provider', app_url('settings/api_configuration.php?add=1#providerForm')); ?>
        <?php else: ?>
            <?php foreach ($providers as $row): ?>
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between border-bottom py-2">
                    <div class="text-break">
                        <div class="fw-semibold"><?= e($row['name']) ?></div>
                        <div class="small text-muted">
                            <?= e($services[$row['service_type']]) ?>
                            <?php if ($row['base_url'] !== ''): ?> &middot; <?= e(parse_url($row['base_url'], PHP_URL_HOST) ?: $row['base_url']) ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="co-badge <?= $row['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                        <?php if ($row['has_key']): ?><span class="co-badge co-badge-indigo" title="API key saved encrypted"><i class="bi bi-key"></i>Saved</span><?php endif; ?>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/api_configuration.php?edit=' . $row['id'] . '#providerForm')) ?>">Configure</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($showForm): ?>
<div class="co-card" id="providerForm">
    <div class="co-card-header">
        <div>
            <h2 class="h6 fw-bold mb-0"><?= $id ? 'Configure Provider' : 'Add Provider' ?></h2>
            <small class="text-muted">Choose a preset or customize any field below. Technical options live in Advanced Settings.</small>
        </div>
        <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="btn btn-sm btn-outline-secondary">Cancel</a>
    </div>
    <div class="co-card-body">
        <div class="mb-3 p-3 rounded-3 bg-light border">
            <label class="form-label small fw-semibold mb-1" for="providerPreset">Provider Preset</label>
            <select class="form-select" id="providerPreset">
                <option value="">-- Choose a preset to prefill defaults --</option>
                <?php foreach ($presets as $key => $preset): ?>
                    <?php if (!$id || $provider['service_type'] === $preset['service_type'] || $key === 'custom'): ?>
                        <option value="<?= e($key) ?>"><?= e($preset['label']) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <div class="form-text" id="presetHint" role="status">Choose a preset before entering credentials. For a second account, give the new provider a unique name.</div>
            <?php if (!$id): ?><a id="presetEdit" class="btn btn-sm btn-outline-secondary mt-2" hidden>Configure Existing Provider</a><?php endif; ?>
        </div>

        <form class="row g-3" method="post">
            <?php csrf_field(); ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <?php
            settings_input('name', 'Provider Name *', $provider['name'], 'text', 'maxlength="100" required placeholder="e.g., Sarvam AI"');
            settings_select('service_type', 'Service Type *', $provider['service_type'], $id ? [$provider['service_type'] => $services[$provider['service_type']]] : $services);
            settings_input('base_url', 'API URL (Required to Enable)', $provider['base_url'], 'url', 'maxlength="512" placeholder="https://api.example.com"', 'Public HTTPS base URL from your provider.');
            settings_input('api_key', 'API Key', '', 'password', 'maxlength="2048" autocomplete="new-password" placeholder="Paste your API key"', $provider['has_key'] ? '•••••••• Saved encrypted. Leave blank to keep existing key.' : 'Required when enabling an authenticated provider.');
            settings_active((bool) $provider['active'], 'Enable Provider');
            ?>
            <details class="col-12 border rounded-3 p-3 bg-light"<?= $error !== '' ? ' open' : '' ?>>
                <summary class="co-settings-summary fw-semibold small">Advanced Settings</summary>
                <div class="row g-3 mt-1">
                    <?php
                    settings_input('endpoint', 'Endpoint Path', $provider['endpoint'], 'text', 'maxlength="255" placeholder="/chat/completions"', 'Required for chat generation. Use a path relative to the API URL.');
                    ?>
                    <div class="col-12" id="scriptSettings">
                        <div class="row g-3">
                            <?php
                            settings_select('chat_protocol', 'Script Protocol', $provider['chat_protocol'], $chatProtocols);
                            settings_input('models_endpoint', 'Model List Path (Optional)', $provider['models_endpoint'], 'text',
                                'maxlength="255" placeholder="/models"', 'Used to test the connection and check model IDs.');
                            ?>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6" id="stockSettings">
                        <label class="form-label small fw-semibold" for="video_endpoint">Video Search Path (Optional)</label>
                        <input class="form-control" id="video_endpoint" name="video_endpoint" type="text" maxlength="255" value="<?= e($provider['video_endpoint']) ?>" placeholder="/api/videos/">
                        <div class="form-text">Used for stock video footage searches.</div>
                    </div>
                    <?php
                    settings_select('auth_method', 'Authentication Method', $provider['auth_method'], $authMethods);
                    settings_input('auth_name', 'Auth Header or Query Parameter', $provider['auth_name'], 'text', 'maxlength="80" placeholder="x-api-key"', 'Defaults to x-api-key (header) or key (query).');
                    settings_input('timeout_seconds', 'Request Timeout (Seconds) *', $provider['timeout_seconds'], 'number', 'min="1" max="120" required');
                    settings_input('daily_budget_inr', 'Daily Budget (INR, Optional)', $provider['daily_budget_inr'], 'number', 'min="0" max="100000000" step="0.01" placeholder="50.00"');
                    settings_input('price_inr', 'Price per Unit (INR, Optional)', $provider['price_inr'], 'number', 'min="0" max="99999999" step="0.000001" placeholder="0.00"');
                    settings_input('price_unit', 'Pricing Unit (Optional)', $provider['price_unit'], 'text', 'maxlength="50" placeholder="e.g., per 1K chars"');
                    ?>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="headers">Additional Headers (Optional)</label>
                        <textarea class="form-control font-monospace small" id="headers" name="headers" maxlength="4000" rows="2" placeholder='{"X-Workspace":"example"}'></textarea>
                        <div class="form-text"><?= $provider['has_headers'] ? '•••••••• Saved encrypted. Enter a new JSON object to replace.' : 'Optional custom headers as a JSON object.' ?></div>
                    </div>
                    <?php if ($provider['has_key']): ?><div class="col-12"><label class="py-1 small"><input type="checkbox" name="clear_key" value="1"> Remove saved API key</label></div><?php endif; ?>
                    <?php if ($provider['has_headers']): ?><div class="col-12"><label class="py-1 small"><input type="checkbox" name="clear_headers" value="1"> Remove saved additional headers</label></div><?php endif; ?>
                </div>
            </details>
            <div class="col-12 d-flex flex-wrap gap-2">
                <button class="btn btn-primary co-btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Provider</button>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/api_configuration.php')) ?>">Cancel</a>
            </div>
        </form>
        <?php if ($id && $provider['chat_protocol'] === 'openai_chat'): ?>
            <form method="post" class="d-flex flex-wrap align-items-center gap-2 border-top pt-3 mt-3">
                <?php csrf_field(); ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" name="action" value="test" class="btn btn-outline-primary">Test Connection</button>
                <span class="small text-muted">Checks the saved model list. No content is generated.</span>
            </form>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var presets = <?= json_encode($presets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var editing = <?= $id ? 'true' : 'false' ?>;
    var presetSelect = document.getElementById('providerPreset');
    var presetHint = document.getElementById('presetHint');
    var presetEdit = document.getElementById('presetEdit');
    var service = document.getElementById('service_type');
    var auth = document.getElementById('auth_method');
    var key = document.getElementById('api_key');
    var authName = document.getElementById('auth_name');
    var protocol = document.getElementById('chat_protocol');
    var modelsEndpoint = document.getElementById('models_endpoint');
    var scriptSettings = document.getElementById('scriptSettings');
    var stockSettings = document.getElementById('stockSettings');
    var videoEndpoint = document.getElementById('video_endpoint');

    function updateFields() {
        var noAuth = auth.value === 'none';
        var hasName = auth.value === 'header' || auth.value === 'query';
        scriptSettings.hidden = service.value !== 'script';
        protocol.disabled = scriptSettings.hidden;
        modelsEndpoint.parentElement.hidden = protocol.value !== 'openai_chat';
        modelsEndpoint.disabled = scriptSettings.hidden || modelsEndpoint.parentElement.hidden;
        stockSettings.hidden = service.value !== 'stock';
        videoEndpoint.disabled = stockSettings.hidden;
        key.parentElement.hidden = noAuth;
        key.disabled = noAuth;
        authName.parentElement.hidden = !hasName;
        authName.disabled = !hasName;
    }

    if (presetSelect) {
        presetSelect.addEventListener('change', function () {
            var p = presets[presetSelect.value];
            if (presetEdit) presetEdit.hidden = !p || !p.edit_url;
            if (!p) {
                return;
            }
            if (presetEdit && p.edit_url) presetEdit.href = p.edit_url;
            if (!editing) {
                document.getElementById('name').value = p.name;
                service.value = p.service_type;
            }
            document.getElementById('base_url').value = p.base_url;
            document.getElementById('endpoint').value = p.endpoint;
            document.getElementById('video_endpoint').value = p.video_endpoint;
            protocol.value = p.chat_protocol || '';
            modelsEndpoint.value = p.models_endpoint || '';
            auth.value = p.auth_method;
            authName.value = p.auth_name;
            document.getElementById('timeout_seconds').value = p.timeout_seconds;
            document.getElementById('price_unit').value = p.price_unit;
            key.value = '';
            document.getElementById('headers').value = '';
            presetHint.textContent = p.hint;
            updateFields();
        });
    }

    service.addEventListener('change', updateFields);
    auth.addEventListener('change', updateFields);
    protocol.addEventListener('change', updateFields);
    updateFields();
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
