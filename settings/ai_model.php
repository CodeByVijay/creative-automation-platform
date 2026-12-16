<?php
require_once __DIR__ . '/../integrations/openai_chat.php';
$admin = require_admin();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) {
    require_csrf();
}
$db = main_database();
$providers = available_providers($db, 'script');
$id = record_id();
$error = '';
$selected = [];
$requestedProvider = filter_var($_GET['provider'] ?? '', FILTER_VALIDATE_INT);
$config = [
    'provider_id' => isset($providers[$requestedProvider]) ? $requestedProvider : '',
    'name' => '', 'model_code' => '', 'input_inr_per_million' => '', 'output_inr_per_million' => '',
    'temperature' => null, 'max_output_tokens' => 2500, 'token_limit_param' => 'max_tokens', 'active' => 1,
];

if ($id) {
    $query = $db->prepare('SELECT * FROM ai_models WHERE id = ?');
    $query->execute([$id]);
    $config = $query->fetch(PDO::FETCH_ASSOC);
    if (!$config) {
        http_response_code(404);
        exit('Model not found.');
    }
}
if ($isPost) {
    $import = !$id && post_value('action') === 'import';
    $saved = $skipped = $failed = 0;
    $models = [];
    if ($import) {
        $submitted = json_decode(post_value('models'), true, 4);
        if (is_array($submitted) && array_values($submitted) === $submitted) {
            $selected = array_values(array_unique(array_filter($submitted, 'is_string'), SORT_STRING));
            sort($selected, SORT_STRING);
        }
    }
    try {
        $providerId = (int) setting_choice('provider_id', 'provider', $providers);
        $settings = [
            'input_inr_per_million' => setting_decimal('input_inr_per_million', 'Input price', 0, 99999999, 6),
            'output_inr_per_million' => setting_decimal('output_inr_per_million', 'Output price', 0, 99999999, 6),
            'temperature' => setting_decimal('temperature', 'Temperature', 0, 2, 2),
            'max_output_tokens' => setting_integer('max_output_tokens', 'Output token limit', 100, 8000, true) ?? 2500,
            'token_limit_param' => post_value('token_limit_param') === '' ? 'max_tokens'
                : setting_choice('token_limit_param', 'token limit field', chat_token_limit_parameters()),
            'active' => checked_setting('active'),
        ];

        $db->beginTransaction();
        if (!$import) {
            $models[] = [
                'name' => setting_text('name', 'Display name', 100),
                'model_code' => setting_text('model_code', 'Provider model ID', 160),
            ];
        } else {
            $provider = chat_provider($db, $providerId, false, true);
            $catalog = $_SESSION['model_catalogs'][$providerId] ?? [];
            if (($catalog['expires'] ?? 0) <= time() || ($catalog['key'] ?? '') !== chat_model_cache_key($provider)) {
                throw new InvalidArgumentException('The model list has expired or the provider settings changed. Fetch the models and try again.');
            }
            if (!$selected) {
                throw new InvalidArgumentException('Select models to import.');
            }
            foreach ($selected as $code) {
                if (!isset($catalog['models'][$code])) {
                    throw new InvalidArgumentException('Select models from the current provider list.');
                }
                $model = $catalog['models'][$code];
                $models[] = ['name' => $model['name'], 'model_code' => $model['id']];
            }
        }

        if ($id) {
            $lock = $db->prepare('SELECT * FROM ai_models WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $previous = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$previous) {
                throw new InvalidArgumentException('Model could not be found.');
            }
            $values = ['provider_id' => $providerId] + $models[0] + $settings;
            $changed = changed_fields($previous, $values);
            if ($changed) {
                $save = $db->prepare('UPDATE ai_models SET provider_id = ?, name = ?, model_code = ?, input_inr_per_million = ?,
                    output_inr_per_million = ?, temperature = ?, max_output_tokens = ?, token_limit_param = ?, active = ? WHERE id = ?');
                $save->execute(array_merge(array_values($values), [$id]));
                audit_change($db, (int) $admin['id'], 'updated', 'ai_model', $id, $changed);
            }
        } else {
            $save = $db->prepare('INSERT INTO ai_models (provider_id, name, model_code, input_inr_per_million, output_inr_per_million,
                temperature, max_output_tokens, token_limit_param, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            if ($import) {
                $findDuplicate = $db->prepare('SELECT 1 FROM ai_models WHERE provider_id = ? AND model_code = ? LOCK IN SHARE MODE');
            }
            foreach ($models as $model) {
                $values = ['provider_id' => $providerId] + $model + $settings;
                $modelId = null;
                if ($import) {
                    $db->prepare('SAVEPOINT import_model')->execute();
                }
                try {
                    $save->execute(array_values($values));
                    $modelId = (int) $db->lastInsertId();
                    audit_change($db, (int) $admin['id'], 'created', 'ai_model', $modelId, array_keys($values));
                    $saved++;
                } catch (PDOException $exception) {
                    if (!$import || !$db->inTransaction() || ($exception->errorInfo[0] ?? '') === '40001') {
                        throw $exception;
                    }
                    $db->prepare('ROLLBACK TO SAVEPOINT import_model')->execute();
                    if ($modelId === null && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                        $findDuplicate->execute([$providerId, $model['model_code']]);
                        $duplicate = (bool) $findDuplicate->fetchColumn();
                        $findDuplicate->closeCursor();
                        if ($duplicate) {
                            $skipped++;
                            $db->prepare('RELEASE SAVEPOINT import_model')->execute();
                            continue;
                        }
                    }
                    $failed++;
                    error_log(sprintf('CreativeOps model import %s failed (PDOException SQLSTATE=%s code=%d).',
                        $modelId === null ? 'insert' : 'audit', $exception->errorInfo[0] ?? $exception->getCode(),
                        (int) ($exception->errorInfo[1] ?? 0)));
                }
                if ($import) {
                    $db->prepare('RELEASE SAVEPOINT import_model')->execute();
                }
            }
        }
        $db->commit();
        if ($import) {
            $_SESSION['model_import_result'] = compact('saved', 'skipped', 'failed');
        } else {
            flash_success('Model saved.');
        }
        redirect_to('settings/ai_models.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
            http_response_code(422);
            $error = 'This Provider Model ID is already configured for the selected provider.';
        } else {
            $error = settings_error($exception);
        }
        if ($import && $models && count($models) === count($selected)) {
            $error .= sprintf(' 0 imported, %d skipped (already configured), %d failed.', $skipped, count($models) - $skipped);
        }
        foreach (array_keys($config) as $field) {
            $config[$field] = post_value($field);
        }
    }
}
$pageTitle = $id ? 'Edit Model' : 'Add Model';
$activePage = 'set_models';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
?>
<div class="mb-3">
    <a href="<?= e(app_url('settings/ai_models.php')) ?>" class="btn btn-outline-secondary d-inline-flex align-items-center">
        <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>AI Models
    </a>
</div>
<div class="co-card">
    <div class="co-card-body">
        <?php if (!$providers): ?>
            <a class="btn btn-outline-primary align-content-center" href="<?= e(app_url('settings/api_provider.php')) ?>">Add a script provider</a>
        <?php else: ?>
            <form class="row g-3" method="post" id="modelForm">
                <?php csrf_field(); ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="save" id="modelAction">
                <?php settings_select('provider_id', 'Provider *', $config['provider_id'], ['' => 'Choose a provider'] + $providers, 'required'); ?>
                <div class="col-12 p-3 rounded-3 bg-light border">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                        <label class="form-label small fw-semibold mb-0" for="modelParamPreset">Generation Parameter Preset (Optional)</label>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="resetModelDefaultsBtn">Reset to Recommended Defaults</button>
                    </div>
                    <select class="form-select" id="modelParamPreset" data-select2="false">
                        <option value="">-- Keep current values --</option>
                        <option value="balanced">Balanced Marketing Scripts (Recommended: Temp 0.70, 2,500 tokens)</option>
                        <option value="creative">Creative &amp; Storytelling (Temp 0.90, 3,000 tokens)</option>
                        <option value="structured">Strict / Structured Output (Temp 0.30, 2,500 tokens)</option>
                    </select>
                    <div class="form-text">Presets only adjust Generation Parameters below and never overwrite your model ID, name, or saved pricing.</div>
                </div>
                <?php if (!$id): ?>
                    <input type="hidden" name="models" id="selectedModels">
                    <div class="col-12" id="modelDiscovery" hidden data-url="<?= e(app_url('settings/model_discovery.php')) ?>"
                        data-selected="<?= e(json_encode($selected, JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <button class="btn btn-outline-primary" type="button" id="fetchModels">Fetch Models</button>
                            <span class="form-text text-break mt-0" id="discoveryStatus" role="status"></span>
                        </div>
                        <details id="availableModels" class="border rounded-3 px-3" hidden>
                            <summary class="co-settings-summary fw-semibold small">Available Models <span id="modelSelectionCount"></span></summary>
                            <div class="pb-2">
                                <label class="form-label small fw-semibold" for="modelSearch">Search by model name or ID</label>
                                <input class="form-control" type="search" id="modelSearch" autocomplete="off" aria-controls="modelOptions">
                            </div>
                            <div id="modelOptions" class="overflow-auto" style="max-height: 18rem"></div>
                            <p id="emptyModelSearch" class="small text-muted" hidden>No matching models.</p>
                        </details>
                        <p class="form-text mb-0">You can also enter a model ID manually.</p>
                    </div>
                <?php endif; ?>
                <fieldset class="col-12" id="modelIdentity">
                    <div class="row g-3">
                        <?php
                        settings_input('model_code', 'Provider Model ID *', $config['model_code'], 'text', 'maxlength="160" required placeholder="e.g., claude-3-5-sonnet"', 'Exact model identifier from your provider or Fetch Models.');
                        settings_input('name', 'Display Name *', $config['name'], 'text', 'maxlength="100" required placeholder="e.g., Claude 3.5 Sonnet"', 'Friendly name shown in the Create Video wizard.');
                        ?>
                    </div>
                </fieldset>
                <p class="col-12 form-text mb-0" id="sharedModelSettings" hidden>Prices and generation settings apply to every selected model.</p>
                <?php
                settings_input('input_inr_per_million', 'Input (INR per 1M Tokens, Optional)', $config['input_inr_per_million'], 'number',
                    'min="0" max="99999999" step="0.000001" placeholder="e.g., 250.00"', 'Cost per 1,000,000 prompt tokens (0–99,999,999). Leave blank if unknown; generation requires a rate (enter 0 if free).');
                settings_input('output_inr_per_million', 'Output (INR per 1M Tokens, Optional)', $config['output_inr_per_million'], 'number',
                    'min="0" max="99999999" step="0.000001" placeholder="e.g., 1250.00"', 'Cost per 1,000,000 generated tokens (0–99,999,999). Leave blank if unknown.');
                settings_active((bool) $config['active']);
                ?>
                <details class="col-12 border rounded-3 p-3 bg-light"<?= $error !== '' ? ' open' : '' ?>>
                    <summary class="co-settings-summary fw-semibold small">Generation Parameters (Advanced)</summary>
                    <div class="row g-3 mt-1">
                        <?php
                        settings_input('max_output_tokens', 'Output Token Limit *', $config['max_output_tokens'], 'number',
                            'min="100" max="8000" required', 'Supported: 100–8,000 tokens. Recommended: 2,500 for 30–60s scripts.');
                        settings_select('token_limit_param', 'Token Limit Field', $config['token_limit_param'], chat_token_limit_parameters());
                        settings_input('temperature', 'Temperature (Optional)', $config['temperature'], 'number',
                            'min="0" max="2" step="0.01" placeholder="0.70"', 'Supported: 0.00–2.00 (lower = consistent, higher = creative). Leave blank for provider default.');
                        ?>
                    </div>
                </details>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary co-btn-primary" type="submit" id="saveModel"><i class="bi bi-check2 me-1" aria-hidden="true"></i><span>Save Model</span></button>
                    <a class="btn btn-outline-secondary align-content-center" href="<?= e(app_url('settings/ai_models.php')) ?>">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<script defer src="<?= e(asset_url('js/model-discovery.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var preset = document.getElementById('modelParamPreset');
    var resetBtn = document.getElementById('resetModelDefaultsBtn');
    var paramPresets = {
        balanced: { max_output_tokens: '2500', token_limit_param: 'max_tokens', temperature: '0.70' },
        creative: { max_output_tokens: '3000', token_limit_param: 'max_tokens', temperature: '0.90' },
        structured: { max_output_tokens: '2500', token_limit_param: 'max_tokens', temperature: '0.30' }
    };
    function applyModelParams(values) {
        document.getElementById('max_output_tokens').value = values.max_output_tokens;
        document.getElementById('token_limit_param').value = values.token_limit_param;
        document.getElementById('temperature').value = values.temperature;
    }
    if (preset) {
        preset.addEventListener('change', function () {
            if (paramPresets[preset.value]) applyModelParams(paramPresets[preset.value]);
        });
    }
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            if (confirm('Reset Generation Parameters to recommended defaults (2,500 tokens, max_tokens, temperature 0.70)?')) {
                if (preset) preset.value = 'balanced';
                applyModelParams(paramPresets.balanced);
            }
        });
    }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
