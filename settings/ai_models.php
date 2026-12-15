<?php
require_once __DIR__ . '/../includes/settings.php';
$admin = require_admin();
$db = main_database();
$providers = available_providers($db, 'script');
$id = $_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : record_id();
$error = '';

$config = [
    'provider_id' => '', 'name' => '', 'model_code' => '', 'input_inr_per_million' => '',
    'output_inr_per_million' => '', 'temperature' => null, 'max_output_tokens' => 2500,
    'token_limit_param' => 'max_tokens', 'active' => 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = record_id();
    try {
        $values = [
            'provider_id' => (int) setting_choice('provider_id', 'provider', $providers),
            'name' => setting_text('name', 'Display name', 100),
            'model_code' => setting_text('model_code', 'Provider model ID', 160),
            'input_inr_per_million' => setting_decimal('input_inr_per_million', 'Input price', 0, 99999999, 6),
            'output_inr_per_million' => setting_decimal('output_inr_per_million', 'Output price', 0, 99999999, 6),
            'temperature' => setting_decimal('temperature', 'Temperature', 0, 2, 2),
            'max_output_tokens' => setting_integer('max_output_tokens', 'Output token limit', 100, 8000, true) ?? 2500,
            'token_limit_param' => post_value('token_limit_param') === '' ? 'max_tokens'
                : setting_choice('token_limit_param', 'token limit field', chat_token_limit_parameters()),
            'active' => checked_setting('active'),
        ];

        $db->beginTransaction();
        if ($id) {
            $lock = $db->prepare('SELECT * FROM ai_models WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $previous = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$previous) {
                throw new InvalidArgumentException('Model could not be found.');
            }
            $changed = changed_fields($previous, $values);
            if ($changed) {
                $save = $db->prepare('UPDATE ai_models SET provider_id = ?, name = ?, model_code = ?, input_inr_per_million = ?,
                    output_inr_per_million = ?, temperature = ?, max_output_tokens = ?, token_limit_param = ?, active = ? WHERE id = ?');
                $save->execute(array_merge(array_values($values), [$id]));
            }
            $savedId = $id;
        } else {
            $save = $db->prepare('INSERT INTO ai_models (provider_id, name, model_code, input_inr_per_million, output_inr_per_million,
                temperature, max_output_tokens, token_limit_param, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $save->execute(array_values($values));
            $savedId = (int) $db->lastInsertId();
            $changed = array_keys($values);
        }
        if ($changed) {
            audit_change($db, (int) $admin['id'], $id ? 'updated' : 'created', 'ai_model', $savedId, $changed);
        }
        $db->commit();
        flash_success('Model saved.');
        redirect_to('settings/ai_models.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = settings_error($exception);
    }
}
if ($id) {
    $query = $db->prepare('SELECT * FROM ai_models WHERE id = ?');
    $query->execute([$id]);
    $config = $query->fetch(PDO::FETCH_ASSOC);
    if (!$config) {
        http_response_code(404);
        exit('Model not found.');
    }
}
$list = $db->prepare('SELECT c.id, c.name, c.model_code, c.active, p.name AS provider_name
    FROM ai_models c INNER JOIN api_providers p ON p.id = c.provider_id ORDER BY c.name, c.id');
$list->execute();
$records = $list->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'AI Models';
$pageSubtitle = 'Manage script models and token pricing';
$activePage = 'set_models';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
$showForm = $id || $error !== '' || isset($_GET['add']);
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(app_url('settings/ai_models.php?add=1#configurationForm')) ?>" class="btn btn-primary co-btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Model</a>
</div>
<div class="co-card mb-4">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Configured Models (<?= count($records) ?>)</h2></div>
    <div class="co-card-body">
        <?php if (!$records): ?><p class="small text-muted mb-0">No models configured yet.</p><?php endif; ?>
        <?php foreach ($records as $row): ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-bottom">
                <div class="text-break"><div class="fw-semibold"><?= e($row['name']) ?></div><div class="small text-muted"><?= e($row['provider_name'] . ' · ' . $row['model_code']) ?></div></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="co-badge <?= $row['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/ai_models.php?edit=' . $row['id'] . '#configurationForm')) ?>">Edit</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php if ($showForm): ?>
<div class="co-card" id="configurationForm">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0"><?= $id ? 'Edit Model' : 'Add Model' ?></h2></div>
    <div class="co-card-body">
        <?php if (!$providers): ?>
            <a class="btn btn-outline-primary" href="<?= e(app_url('settings/api_configuration.php')) ?>">Configure a compatible API provider</a>
        <?php else: ?>
            <form class="row g-3" method="post">
                <?php csrf_field(); ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <?php
                settings_select('provider_id', 'Provider', $config['provider_id'], ['' => 'Choose a provider'] + $providers, 'required');
                settings_input('name', 'Display Name', $config['name'], 'text', 'maxlength="100" required');
                settings_input('model_code', 'Provider Model ID', $config['model_code'], 'text', 'maxlength="160" required');
                settings_input('input_inr_per_million', 'Input (INR per 1M Tokens, Optional)', $config['input_inr_per_million'], 'number', 'min="0" max="99999999" step="0.000001"');
                settings_input('output_inr_per_million', 'Output (INR per 1M Tokens, Optional)', $config['output_inr_per_million'], 'number', 'min="0" max="99999999" step="0.000001"');
                settings_active((bool) $config['active']);
                ?>
                <details class="col-12"<?= $error !== '' ? ' open' : '' ?>>
                    <summary class="co-settings-summary fw-semibold small">Generation Parameters</summary>
                    <div class="row g-3 mt-0">
                        <?php
                        settings_input('max_output_tokens', 'Output Token Limit', $config['max_output_tokens'], 'number',
                            'min="100" max="8000" required');
                        settings_select('token_limit_param', 'Token Limit Field', $config['token_limit_param'], chat_token_limit_parameters());
                        settings_input('temperature', 'Temperature (Optional)', $config['temperature'], 'number',
                            'min="0" max="2" step="0.01"', 'Leave blank to use the provider default.');
                        ?>
                    </div>
                </details>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary co-btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Model</button>
                    <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/ai_models.php')) ?>">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
