<?php
require_once __DIR__ . '/../integrations/openai_chat.php';
require_once __DIR__ . '/../includes/stock_settings.php';
$admin = require_admin();
$db = main_database();
$services = ['script' => 'Scripts & Storyboards', 'tts' => 'Text-to-Speech', 'stock' => 'Stock Media'];
$authMethods = ['header' => 'API key header', 'bearer' => 'Bearer token', 'query' => 'Query parameter', 'none' => 'No authentication'];
$chatProtocols = ['' => 'Not configured', 'openai_chat' => 'OpenAI-compatible chat'];
$ttsProtocols = ['' => 'Not configured', 'sarvam_rest' => 'Sarvam-compatible REST'];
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
        'docs_url' => 'https://auvryn.online',
        'key_url' => 'https://auvryn.online',
        'hint' => 'Enter your gateway API key, save, then click Test Connection or add models under AI Models.',
    ],
    'sarvam' => [
        'label' => 'Sarvam AI — Voice Generation',
        'name' => 'Sarvam AI',
        'service_type' => 'tts',
        'base_url' => 'https://api.sarvam.ai',
        'endpoint' => '/text-to-speech',
        'tts_protocol' => 'sarvam_rest',
        'video_endpoint' => '',
        'auth_method' => 'header',
        'auth_name' => 'api-subscription-key',
        'timeout_seconds' => 30,
        'price_unit' => 'per 1K chars',
        'docs_url' => 'https://docs.sarvam.ai',
        'key_url' => 'https://dashboard.sarvam.ai',
        'hint' => 'Sarvam AI endpoint and subscription header are prefilled. Paste your API subscription key, enable the provider, then add voices in the Voice Library.',
    ],
    'pixabay' => [
        'label' => 'Pixabay — Stock Images and Videos',
        'name' => 'Pixabay',
        'service_type' => 'stock',
        'base_url' => 'https://pixabay.com',
        'endpoint' => '/api/',
        'stock_protocol' => 'pixabay',
        'stock_defaults' => stock_options(),
        'video_endpoint' => '/api/videos/',
        'auth_method' => 'query',
        'auth_name' => 'key',
        'timeout_seconds' => 20,
        'price_unit' => 'per request',
        'docs_url' => 'https://pixabay.com/api/docs/',
        'key_url' => 'https://pixabay.com/api/docs/',
        'hint' => 'Pixabay image and video paths are prefilled. Sign in to Pixabay, copy your free API key from the docs page, and paste it below.',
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
        'docs_url' => '',
        'key_url' => '',
        'hint' => 'Configure any compatible HTTPS provider. Open Advanced Settings if custom headers or paths are needed.',
    ],
];
$error = '';
$id = $_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : record_id();
$provider = [
    'name' => '', 'service_type' => 'script', 'base_url' => '', 'endpoint' => '', 'video_endpoint' => '',
    'chat_protocol' => '', 'tts_protocol' => '', 'stock_options' => null, 'models_endpoint' => '', 'auth_method' => 'header', 'auth_name' => '', 'timeout_seconds' => 30, 'price_inr' => '',
    'price_unit' => '', 'daily_budget_inr' => '', 'active' => 0, 'has_key' => 0, 'has_headers' => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = record_id();
    try {
        $name = setting_text('name', 'Provider name', 100);
        $service = setting_choice('service_type', 'service type', $services);
        $chatProtocol = $service === 'script' ? setting_choice('chat_protocol', 'script protocol', $chatProtocols) : '';
        $ttsProtocol = $service === 'tts' ? setting_choice('tts_protocol', 'voice protocol', $ttsProtocols) : '';
        $stockOptions = $service === 'stock' ? save_stock_options() : null;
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
        $modelsEndpoint = $service === 'script' ? setting_text('models_endpoint', 'Model list path', 255, false) : '';
        if ($chatProtocol !== '' && $endpoint === '') {
            throw new InvalidArgumentException('Enter the chat completion path in Advanced Settings.');
        }
        if ($modelsEndpoint !== '' && rtrim($modelsEndpoint, '/') === rtrim($endpoint, '/')) {
            throw new InvalidArgumentException('The model list path must be separate from the generation endpoint.');
        }
        if ($ttsProtocol !== '' && ($endpoint === '' || $method === 'query')) {
            throw new InvalidArgumentException('Set a voice endpoint and choose header, Bearer, or no authentication.');
        }
        $usesAdapter = $chatProtocol !== '' || $modelsEndpoint !== '' || $ttsProtocol !== '';
        if ($usesAdapter && $method === 'header' && !chat_header_allowed($authName)) {
            throw new InvalidArgumentException('Use Bearer token or enter a supported API key header name.');
        }
        $videoEndpoint = $service === 'stock' ? setting_text('video_endpoint', 'Video search path', 255, false) : '';
        foreach ([$endpoint, $videoEndpoint, $modelsEndpoint] as $path) {
            if (!valid_provider_path($path)) {
                throw new InvalidArgumentException('Endpoints must be paths on the API host, such as /chat/completions.');
            }
        }
        if ($usesAdapter && $headers !== '') {
            foreach ($headerValues as $headerName => $headerValue) {
                if (!chat_header_allowed($headerName) || ($method === 'header' && strcasecmp($authName, $headerName) === 0)) {
                    throw new InvalidArgumentException('Remove reserved or duplicate headers from Additional Headers.');
                }
            }
        }
        if ($stockOptions !== null && in_array($authName, ['q', 'lang', 'category', 'safesearch', 'editors_choice',
            'order', 'page', 'per_page', 'min_width', 'min_height', 'image_type', 'video_type', 'orientation'], true)) {
            throw new InvalidArgumentException('Choose a dedicated API key parameter. Pixabay uses key.');
        }
        if ($stockOptions !== null && ($method !== 'query' || $endpoint === '' || $videoEndpoint === '' || $headers !== '')) {
            throw new InvalidArgumentException('Configure both stock search paths and query-parameter authentication. Clear additional headers.');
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
        if ($previous && $usesAdapter && $method !== $previous['auth_method']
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
            'endpoint' => $endpoint, 'chat_protocol' => $chatProtocol, 'tts_protocol' => $ttsProtocol, 'stock_options' => $stockOptions, 'models_endpoint' => $modelsEndpoint, 'video_endpoint' => $videoEndpoint, 'auth_method' => $method,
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
        if ($previous && $previous['stock_options'] !== null && $stockOptions !== null
            && json_decode($previous['stock_options'], true) == json_decode($stockOptions, true)) {
            $previous['stock_options'] = $stockOptions;
        }
        $changed = changed_fields($previous, $values);
        if (!$id) {
            $save = $db->prepare('INSERT INTO api_providers (name, service_type, base_url, endpoint, chat_protocol, tts_protocol, stock_options, models_endpoint, video_endpoint, auth_method,
                auth_name, api_key, headers, timeout_seconds, price_inr, price_unit, daily_budget_inr, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $save->execute(array_values($values));
            $savedId = (int) $db->lastInsertId();
        } elseif ($changed) {
            $save = $db->prepare('UPDATE api_providers SET name = ?, service_type = ?, base_url = ?, endpoint = ?, chat_protocol = ?, tts_protocol = ?, stock_options = ?, models_endpoint = ?, video_endpoint = ?,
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
        } else {
            $error = settings_error($exception);
        }
    }
}
if ($id) {
    $query = $db->prepare('SELECT name, service_type, base_url, endpoint, chat_protocol, tts_protocol, stock_options, models_endpoint, video_endpoint, auth_method, auth_name, timeout_seconds,
        price_inr, price_unit, daily_budget_inr, active, api_key IS NOT NULL AS has_key, headers IS NOT NULL AS has_headers
        FROM api_providers WHERE id = ?');
    $query->execute([$id]);
    $provider = $query->fetch(PDO::FETCH_ASSOC);
    if (!$provider) {
        http_response_code(404);
        exit('Provider not found.');
    }
}
if ($error !== '') {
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
    if (isset($ttsProtocols[post_value('tts_protocol')])) {
        $provider['tts_protocol'] = post_value('tts_protocol');
    }
    $provider['active'] = checked_setting('active');
}
$query = $db->prepare('SELECT id, name, service_type, base_url, active, api_key IS NOT NULL AS has_key FROM api_providers ORDER BY id');
$query->execute();
$providers = $query->fetchAll(PDO::FETCH_ASSOC);
foreach ($presets as &$preset) {
    foreach ($providers as $row) {
        if ($preset['name'] === $row['name'] && $preset['service_type'] === $row['service_type']) {
            $preset['edit_url'] = app_url('settings/api_provider.php?edit=' . $row['id']);
            break;
        }
    }
}
unset($preset);
$stock = stock_options($provider['stock_options']);
if ($error !== '' && $provider['service_type'] === 'stock') {
    $stock['protocol'] = post_value('stock_protocol');
    foreach ($stock as $key => $value) {
        if (isset($_POST['stock_' . $key])) $stock[$key] = post_value('stock_' . $key);
    }
    foreach (['safesearch', 'editors_choice'] as $key) $stock[$key] = (bool) checked_setting('stock_' . $key);
}
$pageTitle = $id ? 'Configure Provider' : 'Add Provider';
$activePage = 'set_api';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="btn btn-outline-secondary d-inline-flex align-items-center">
        <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>API Configuration
    </a>
    <?php if ($id && $provider['service_type'] === 'script'): ?>
        <form id="testProvider" method="post" action="<?= e(app_url('settings/model_discovery.php')) ?>">
            <?php csrf_field(); ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <input type="hidden" name="refresh" value="1">
            <button type="submit" class="btn btn-outline-primary">Test Connection</button>
        </form>
    <?php endif; ?>
</div>
<?php if ($id && $provider['service_type'] === 'script'): ?>
    <div id="connectionResult" class="alert small" role="status" hidden>
        <p class="mb-0" id="connectionStatus"></p>
        <a id="viewAvailableModels" class="btn btn-outline-success align-content-center mt-2"
            href="<?= e(app_url('settings/ai_model.php?provider=' . $id)) ?>" hidden>View Available Models</a>
    </div>
<?php endif; ?>
<div class="co-card" id="providerForm">
    <div class="co-card-body">
        <div class="mb-3 p-3 rounded-3 bg-light border">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                <label class="form-label small fw-semibold mb-0" for="providerPreset">1. Provider Preset (Recommended Starting Point)</label>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="resetPresetBtn" hidden>Reset to Recommended Defaults</button>
            </div>
            <select class="form-select" id="providerPreset">
                <option value="">-- Choose a preset to prefill defaults --</option>
                <?php foreach ($presets as $key => $preset): ?>
                    <?php if (!$id || $provider['service_type'] === $preset['service_type'] || $key === 'custom'): ?>
                        <option value="<?= e($key) ?>"><?= e($preset['label']) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <div class="form-text" id="presetHint" role="status">Choose a preset to prefill recommended URLs, authentication, and protocol settings. Existing saved keys are never overwritten.</div>
            <div class="d-flex flex-wrap gap-3 small mt-2" id="presetLinks" hidden>
                <a id="presetDocsLink" href="#" target="_blank" rel="noopener noreferrer"><i class="bi bi-book me-1" aria-hidden="true"></i>Official Documentation</a>
                <a id="presetKeyLink" href="#" target="_blank" rel="noopener noreferrer"><i class="bi bi-key me-1" aria-hidden="true"></i>Get API Key</a>
            </div>
            <?php if (!$id): ?><a id="presetEdit" class="btn btn-outline-secondary align-content-center mt-2" hidden>Configure Existing Provider</a><?php endif; ?>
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
                    settings_input('endpoint', 'Endpoint Path', $provider['endpoint'], 'text', 'maxlength="255" placeholder="/chat/completions"', 'Use a path relative to the API URL.');
                    ?>
                    <div class="col-12" id="scriptSettings">
                        <div class="row g-3">
                            <?php
                            settings_select('chat_protocol', 'Script Protocol', $provider['chat_protocol'], $chatProtocols);
                            settings_input('models_endpoint', 'Model List Path (Optional)', $provider['models_endpoint'], 'text',
                                'maxlength="255" placeholder="/models"', 'Read-only path for an OpenAI-compatible model list.');
                            ?>
                        </div>
                    </div>
                    <div class="col-12" id="ttsSettings">
                        <div class="row g-3">
                            <?php settings_select('tts_protocol', 'Voice Protocol', $provider['tts_protocol'], $ttsProtocols); ?>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6" id="stockSettings">
                        <label class="form-label small fw-semibold" for="video_endpoint">Video Search Path (Optional)</label>
                        <input class="form-control" id="video_endpoint" name="video_endpoint" type="text" maxlength="255" value="<?= e($provider['video_endpoint']) ?>" placeholder="/api/videos/">
                        <div class="form-text">Used for stock video footage searches.</div>
                    </div>
                    <div class="col-12" id="stockOptions">
                        <div class="row g-3">
                            <?php
                            settings_select('stock_protocol', 'Stock Protocol', $stock['protocol'], ['' => 'Not configured', 'pixabay' => 'Pixabay-compatible REST'], 'data-select2="false"');
                            ?>
                            <div class="col-12" id="pixabaySettings">
                                <p class="small text-muted mb-2">Stock activity uses request and storage limits. Search defaults apply to the picker and remain editable there.</p>
                                <div class="row g-3">
                                <?php
                                settings_select('stock_lang', 'Default Search Language', $stock['lang'], stock_languages());
                                settings_select('stock_kind', 'Default Media Type', $stock['kind'], ['video' => 'Video', 'image' => 'Image']);
                                settings_select('stock_orientation', 'Orientation Preference', $stock['orientation'], stock_orientation());
                                settings_select('stock_category', 'Default Category', $stock['category'], stock_categories());
                                settings_select('stock_order', 'Default Sorting', $stock['order'], ['popular' => 'Popular', 'latest' => 'Latest']);
                                settings_select('stock_video_type', 'Footage Type', $stock['video_type'], ['film' => 'Real footage', 'all' => 'All', 'animation' => 'Animation']);
                                foreach (stock_numeric_fields() as $key => [$label, $min, $max]) {
                                    settings_input('stock_' . $key, $label . ' *', $stock[$key], 'number',
                                        'min="' . $min . '" max="' . $max . '" required',
                                        'Range ' . $min . '–' . $max . '. Recommended ' . $presets['pixabay']['stock_defaults'][$key] . '.');
                                }
                                settings_input('stock_hosts', 'Allowed Download & Preview Hosts *', $stock['hosts'], 'text', 'maxlength="350" required',
                                    'Comma-separated HTTPS hostnames. Use pixabay.com and cdn.pixabay.com for Pixabay.');
                                ?>
                                <div class="col-12 d-flex flex-wrap gap-3">
                                <?php foreach (['safesearch' => 'Safe Search', 'editors_choice' => 'Editor’s Choice Only'] as $key => $label): ?>
                                    <label class="co-settings-summary d-flex align-items-center gap-2">
                                        <input type="checkbox" name="stock_<?= e($key) ?>" value="1"<?= $stock[$key] ? ' checked' : '' ?>>
                                        <?= e($label) ?>
                                    </label>
                                <?php endforeach; ?>
                                </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php
                    settings_select('auth_method', 'Authentication Method', $provider['auth_method'], $authMethods);
                    settings_input('auth_name', 'Auth Header or Query Parameter (Optional)', $provider['auth_name'], 'text', 'maxlength="80" placeholder="x-api-key"', 'Defaults to x-api-key (header) or key (query). Presets fill this automatically.');
                    settings_input('timeout_seconds', 'Request Timeout (Seconds) *', $provider['timeout_seconds'], 'number', 'min="1" max="120" required', 'Supported: 1–120s. Recommended: 30s for AI/Voice, 20s for Stock.');
                    settings_input('daily_budget_inr', 'Daily Budget (INR, Optional)', $provider['daily_budget_inr'], 'number', 'min="0" max="100000000" step="0.01" placeholder="50.00"', 'Daily spending cap in INR for this provider (0–100,000,000). Leave blank for no daily cap.');
                    settings_input('price_inr', 'Price per Unit (INR, Optional)', $provider['price_inr'], 'number', 'min="0" max="99999999" step="0.000001" placeholder="0.00"', 'Fallback rate used for cost estimates (0–99,999,999). Set 0 for free APIs like Pixabay.');
                    settings_input('price_unit', 'Pricing Unit (Optional)', $provider['price_unit'], 'text', 'maxlength="50" placeholder="e.g., per 1K chars"', 'Example: per 1M tokens, per 1K chars, or per request.');
                    ?>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="headers">Additional Headers (Optional)</label>
                        <textarea class="form-control font-monospace small" id="headers" name="headers" maxlength="4000" rows="2" placeholder='{"X-Workspace":"example"}'></textarea>
                        <div class="form-text"><?= $provider['has_headers'] ? '•••••••• Saved encrypted. Enter a new JSON object to replace.' : 'Optional custom headers as a JSON object.' ?></div>
                    </div>
                    <?php if ($provider['has_key']): ?><div class="col-12"><label class="d-inline-flex align-items-center gap-2 co-settings-summary small"><input type="checkbox" name="clear_key" value="1"> Remove saved API key</label></div><?php endif; ?>
                    <?php if ($provider['has_headers']): ?><div class="col-12"><label class="d-inline-flex align-items-center gap-2 co-settings-summary small"><input type="checkbox" name="clear_headers" value="1"> Remove saved additional headers</label></div><?php endif; ?>
                </div>
            </details>
            <div class="col-12 d-flex flex-wrap gap-2">
                <button class="btn btn-primary co-btn-primary" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save Provider</button>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/api_configuration.php')) ?>">Cancel</a>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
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
    var voiceProtocol = document.getElementById('tts_protocol');
    var ttsSettings = document.getElementById('ttsSettings');
    var stockOptions = document.getElementById('stockOptions');
    var stockProtocol = document.getElementById('stock_protocol');
    var pixabaySettings = document.getElementById('pixabaySettings');
    var stockSettings = document.getElementById('stockSettings');
    var videoEndpoint = document.getElementById('video_endpoint');

    function updateFields() {
        var noAuth = auth.value === 'none';
        var hasName = auth.value === 'header' || auth.value === 'query';
        scriptSettings.hidden = service.value !== 'script';
        protocol.disabled = scriptSettings.hidden;
        modelsEndpoint.disabled = scriptSettings.hidden;
        ttsSettings.hidden = service.value !== 'tts';
        voiceProtocol.disabled = ttsSettings.hidden;
        stockSettings.hidden = service.value !== 'stock';
        videoEndpoint.disabled = stockSettings.hidden;
        stockOptions.hidden = stockSettings.hidden;
        stockProtocol.disabled = stockOptions.hidden;
        pixabaySettings.hidden = stockOptions.hidden || stockProtocol.value !== 'pixabay';
        pixabaySettings.querySelectorAll('input, select').forEach(function (field) {
            field.disabled = pixabaySettings.hidden;
        });
        key.parentElement.hidden = noAuth;
        key.disabled = noAuth;
        authName.parentElement.hidden = !hasName;
        authName.disabled = !hasName;
    }

    if (presetSelect) {
        var defaultPresetHint = presetHint ? presetHint.textContent : '';
        var resetBtn = document.getElementById('resetPresetBtn');
        var presetLinks = document.getElementById('presetLinks');
        var presetDocsLink = document.getElementById('presetDocsLink');
        var presetKeyLink = document.getElementById('presetKeyLink');
        function applyPreset(isReset) {
            var p = presets[presetSelect.value];
            if (presetEdit) presetEdit.hidden = !p || !p.edit_url;
            if (resetBtn) resetBtn.hidden = !p;
            if (presetLinks) {
                var hasDocs = p && p.docs_url;
                presetLinks.hidden = !hasDocs;
                if (hasDocs) {
                    presetDocsLink.href = p.docs_url;
                    presetKeyLink.href = p.key_url || p.docs_url;
                }
            }
            if (!p) {
                if (presetHint) presetHint.textContent = defaultPresetHint;
                return;
            }
            if (presetEdit && p.edit_url && !isReset) presetEdit.href = p.edit_url;
            if (!editing) {
                document.getElementById('name').value = p.name;
                service.value = p.service_type;
            }
            document.getElementById('base_url').value = p.base_url;
            document.getElementById('endpoint').value = p.endpoint;
            document.getElementById('video_endpoint').value = p.video_endpoint;
            stockProtocol.value = p.stock_protocol || '';
            voiceProtocol.value = p.tts_protocol || '';
            protocol.value = p.chat_protocol || '';
            modelsEndpoint.value = p.models_endpoint || '';
            auth.value = p.auth_method;
            authName.value = p.auth_name;
            document.getElementById('timeout_seconds').value = p.timeout_seconds;
            document.getElementById('price_unit').value = p.price_unit;
            if (p.stock_defaults && (isReset || !editing)) {
                Object.entries(p.stock_defaults).forEach(function ([name, value]) {
                    if (name === 'protocol') return;
                    var field = document.querySelector('[name="stock_' + name + '"]');
                    if (field.type === 'checkbox') field.checked = value;
                    else field.value = value;
                    if (window.jQuery && window.jQuery(field).data('select2')) window.jQuery(field).trigger('change.select2');
                });
            }
            if (!isReset) {
                key.value = '';
                document.getElementById('headers').value = '';
            }
            presetHint.textContent = p.hint;
            if (window.jQuery) {
                [service, protocol, voiceProtocol, auth].forEach(function (el) {
                    if (window.jQuery(el).data('select2')) {
                        window.jQuery(el).trigger('change.select2');
                    }
                });
            }
            updateFields();
        }
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                if (!presetSelect.value) return;
                if (confirm('Reset editable fields to this preset\'s recommended defaults? Your saved API key will not be cleared.')) {
                    applyPreset(true);
                }
            });
        }
        if (window.jQuery) window.jQuery(presetSelect).on('change', function () { applyPreset(false); });
        else presetSelect.addEventListener('change', function () { applyPreset(false); });
    }

    if (window.jQuery) window.jQuery([service, auth]).on('change', updateFields);
    else [service, auth].forEach(el => el.addEventListener('change', updateFields));
    stockProtocol.addEventListener('change', updateFields);
    updateFields();
});
</script>
<script defer src="<?= e(asset_url('js/model-discovery.js')) ?>"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
