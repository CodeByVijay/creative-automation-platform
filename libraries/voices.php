<?php
require_once __DIR__ . '/../includes/settings.php';
$admin = require_admin();
$db = main_database();
$providers = available_providers($db, 'tts');
$id = $_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : record_id();
$error = '';
$genders = ['neutral' => 'Neutral', 'female' => 'Female', 'male' => 'Male'];
$formats = ['' => 'Unspecified', 'wav' => 'WAV', 'mp3' => 'MP3', 'ogg' => 'OGG', 'pcm' => 'PCM'];
$config = ['provider_id' => '', 'name' => '', 'model_code' => '', 'voice_code' => '', 'language' => '', 'gender' => 'neutral', 'style' => '', 'speed' => '', 'pitch_min' => '', 'pitch_max' => '', 'temperature_min' => '', 'temperature_max' => '', 'sample_rate' => '', 'output_format' => '', 'inr_per_thousand_chars' => '', 'active' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = record_id();
    try {
        $values = [
            'provider_id' => (int) setting_choice('provider_id', 'provider', $providers),
            'name' => setting_text('name', 'Display name', 100),
            'model_code' => setting_text('model_code', 'Provider model ID', 160),
            'voice_code' => setting_text('voice_code', 'Voice ID', 160),
            'language' => setting_text('language', 'Language tag', 35),
            'gender' => setting_choice('gender', 'gender', $genders),
            'style' => setting_text('style', 'Voice style', 100, false),
            'speed' => setting_decimal('speed', 'Speed', 0.1, 5, 2),
            'pitch_min' => setting_decimal('pitch_min', 'Minimum pitch', -100, 100, 2),
            'pitch_max' => setting_decimal('pitch_max', 'Maximum pitch', -100, 100, 2),
            'temperature_min' => setting_decimal('temperature_min', 'Minimum temperature', 0, 10, 2),
            'temperature_max' => setting_decimal('temperature_max', 'Maximum temperature', 0, 10, 2),
            'sample_rate' => setting_integer('sample_rate', 'Sample rate', 8000, 192000, true),
            'output_format' => setting_choice('output_format', 'output format', $formats),
            'inr_per_thousand_chars' => setting_decimal('inr_per_thousand_chars', 'Voice price', 0, 99999999, 6),
            'active' => checked_setting('active'),
        ];
        if (!preg_match('/\A[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*\z/', $values['language'])) {
            throw new InvalidArgumentException('Enter a valid language tag, such as en-IN.');
        }
        foreach (['pitch', 'temperature'] as $parameter) {
            $min = $values[$parameter . '_min'];
            $max = $values[$parameter . '_max'];
            if (($min === null) !== ($max === null) || ($min !== null && (float) $min > (float) $max)) {
                throw new InvalidArgumentException('Enter both ' . $parameter . ' limits in ascending order.');
            }
        }
        $db->beginTransaction();
        if ($id) {
            $lock = $db->prepare('SELECT * FROM voice_configurations WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $previous = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$previous) {
                throw new InvalidArgumentException('Voice could not be found.');
            }
            $changed = changed_fields($previous, $values);
            if ($changed) {
                $save = $db->prepare('UPDATE voice_configurations SET provider_id = ?, name = ?, model_code = ?, voice_code = ?, language = ?, gender = ?,
                    style = ?, speed = ?, pitch_min = ?, pitch_max = ?, temperature_min = ?, temperature_max = ?,
                    sample_rate = ?, output_format = ?, inr_per_thousand_chars = ?, active = ? WHERE id = ?');
                $save->execute(array_merge(array_values($values), [$id]));
            }
            $savedId = $id;
        } else {
            $save = $db->prepare('INSERT INTO voice_configurations (provider_id, name, model_code, voice_code, language, gender,
                style, speed, pitch_min, pitch_max, temperature_min, temperature_max,
                sample_rate, output_format, inr_per_thousand_chars, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $save->execute(array_values($values));
            $savedId = (int) $db->lastInsertId();
            $changed = array_keys($values);
        }
        if ($changed) {
            audit_change($db, (int) $admin['id'], $id ? 'updated' : 'created', 'voice_configuration', $savedId, $changed);
        }
        $db->commit();
        flash_success('Voice saved.');
        redirect_to('libraries/voices.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = settings_error($exception);
    }
}
if ($id) {
    $query = $db->prepare('SELECT * FROM voice_configurations WHERE id = ?');
    $query->execute([$id]);
    $config = $query->fetch(PDO::FETCH_ASSOC);
    if (!$config) {
        http_response_code(404);
        exit('Voice not found.');
    }
}
$list = $db->prepare('SELECT c.id, c.name, c.model_code, c.active, p.name AS provider_name
    FROM voice_configurations c INNER JOIN api_providers p ON p.id = c.provider_id ORDER BY c.name, c.id');
$list->execute();
$records = $list->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Voice Library';
$pageSubtitle = 'Manage voice IDs, playback settings and character pricing';
$activePage = 'lib_voices';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
$showForm = $id || $error !== '' || isset($_GET['add']);
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(app_url('libraries/voices.php?add=1#configurationForm')) ?>" class="btn btn-primary co-btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Voice</a>
</div>
<div class="co-card mb-4">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Configured Voices (<?= count($records) ?>)</h2></div>
    <div class="co-card-body">
        <?php if (!$records): ?><p class="small text-muted mb-0">No voices configured yet.</p><?php endif; ?>
        <?php foreach ($records as $row): ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-bottom">
                <div class="text-break"><div class="fw-semibold"><?= e($row['name']) ?></div><div class="small text-muted"><?= e($row['provider_name'] . ' · ' . $row['model_code']) ?></div></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="co-badge <?= $row['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('libraries/voices.php?edit=' . $row['id'] . '#configurationForm')) ?>">Edit</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php if ($showForm): ?>
<div class="co-card" id="configurationForm">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0"><?= $id ? 'Edit Voice' : 'Add Voice' ?></h2></div>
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
                settings_input('voice_code', 'Speaker or Voice ID', $config['voice_code'], 'text', 'maxlength="160" required');
                settings_input('language', 'Language Tag', $config['language'], 'text', 'maxlength="35" placeholder="en-IN" required');
                settings_select('gender', 'Gender', $config['gender'], $genders);
                settings_input('style', 'Voice Style (Optional)', $config['style'], 'text', 'maxlength="100"');
                settings_input('speed', 'Default Speed (Optional)', $config['speed'], 'number', 'min="0.1" max="5" step="0.01"');
                settings_input('pitch_min', 'Minimum Pitch (Optional)', $config['pitch_min'], 'number', 'min="-100" max="100" step="0.01"');
                settings_input('pitch_max', 'Maximum Pitch (Optional)', $config['pitch_max'], 'number', 'min="-100" max="100" step="0.01"');
                settings_input('temperature_min', 'Minimum Temperature (Optional)', $config['temperature_min'], 'number', 'min="0" max="10" step="0.01"');
                settings_input('temperature_max', 'Maximum Temperature (Optional)', $config['temperature_max'], 'number', 'min="0" max="10" step="0.01"');
                settings_input('sample_rate', 'Sample Rate (Hz, Optional)', $config['sample_rate'], 'number', 'min="8000" max="192000"');
                settings_select('output_format', 'Output Format (Optional)', $config['output_format'], $formats);
                settings_input('inr_per_thousand_chars', 'Price (INR per 1K Characters, Optional)', $config['inr_per_thousand_chars'], 'number', 'min="0" max="99999999" step="0.000001"');
                settings_active((bool) $config['active']);
                ?>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary co-btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Voice</button>
                    <a class="btn btn-outline-secondary" href="<?= e(app_url('libraries/voices.php')) ?>">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
