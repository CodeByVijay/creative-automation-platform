<?php
require_once __DIR__ . '/../includes/sarvam_config.php';
$admin = require_admin();
$db = main_database();
$providers = available_providers($db, 'tts');
$query = $db->prepare("SELECT id, tts_protocol FROM api_providers WHERE service_type='tts'");
$query->execute();
$protocols = $query->fetchAll(PDO::FETCH_KEY_PAIR);
$defaultVoice = app_settings($db)['default_tts_voice'] ?? '';
$id = $_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : record_id();
$error = '';
$genders = ['neutral' => 'Neutral', 'female' => 'Female', 'male' => 'Male'];
$formats = ['' => 'Unspecified', 'wav' => 'WAV', 'mp3' => 'MP3', 'ogg' => 'OGG', 'pcm' => 'PCM'];
$config = ['provider_id' => '', 'name' => '', 'model_code' => '', 'voice_code' => '', 'language' => '', 'gender' => 'neutral', 'style' => '', 'speed' => '', 'pitch_min' => '', 'pitch_max' => '', 'temperature_min' => '', 'temperature_max' => '', 'sample_rate' => '', 'output_format' => '', 'inr_per_thousand_chars' => '', 'active' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = record_id();
    try {
        $providerId = (int) setting_choice('provider_id', 'provider', $providers);
        $sarvam = ($protocols[$providerId] ?? '') === 'sarvam_rest';
        $values = [
            'provider_id' => $providerId,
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
            'tts_settings' => null,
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
        if ($sarvam) {
            $values['speed'] = setting_decimal('speed', 'Speed', 0.5, 2, 2, false);
            $values['sample_rate'] = setting_integer('sample_rate', 'Sample rate', 8000, 48000);
            foreach (['pitch' => [-0.5, 0.5], 'temperature' => [0.01, 1]] as $parameter => [$min, $max]) {
                foreach (['_min', '_max'] as $suffix) {
                    $key = $parameter . $suffix;
                    $values[$key] = setting_decimal($key, ucfirst($parameter) . ' limit', $min, $max, 2);
                }
            }
            validate_sarvam_voice($values);
            $dictionary = setting_text('dict_id', 'Pronunciation dictionary ID', 10, false);
            if ($dictionary !== '' && !preg_match('/\Ap_[0-9a-fA-F]{8}\z/', $dictionary)) {
                throw new InvalidArgumentException('The pronunciation dictionary ID must use the format p_ followed by eight hexadecimal characters.');
            }
            $limit = setting_integer('max_chars', 'Character limit', 1, SARVAM_TEXT_LIMIT);
            $sample = setting_text('preview_sample', 'Preview sample', 200);
            if (mb_strlen($sample, 'UTF-8') > $limit) {
                throw new InvalidArgumentException('Keep the preview sample within the configured character limit.');
            }
            $values['tts_settings'] = json_encode([
                'max_chars' => $limit,
                'preview_sample' => $sample,
                'loudness' => setting_decimal('loudness', 'Loudness', 0.1, 2.5, 2),
                'enable_preprocessing' => (bool) checked_setting('enable_preprocessing'),
                'dict_id' => $dictionary,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        $makeDefault = $sarvam && checked_setting('default_voice');
        if ($makeDefault && !$values['active']) {
            throw new InvalidArgumentException('Enable this voice before making it the default.');
        }
        $db->beginTransaction();
        $defaultLock = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key='default_tts_voice' FOR UPDATE");
        $defaultLock->execute();
        $previousDefault = (string) $defaultLock->fetchColumn();
        if ($id) {
            $lock = $db->prepare('SELECT * FROM voice_configurations WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $previous = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$previous) {
                throw new InvalidArgumentException('Voice could not be found.');
            }
            if ($previous['tts_settings'] !== null && $values['tts_settings'] !== null
                && json_decode($previous['tts_settings'], true) == json_decode($values['tts_settings'], true)) {
                $previous['tts_settings'] = $values['tts_settings'];
            }
            $changed = changed_fields($previous, $values);
            if ($changed) {
                $save = $db->prepare('UPDATE voice_configurations SET provider_id = ?, name = ?, model_code = ?, voice_code = ?, language = ?, gender = ?,
                    style = ?, speed = ?, pitch_min = ?, pitch_max = ?, temperature_min = ?, temperature_max = ?,
                    sample_rate = ?, output_format = ?, inr_per_thousand_chars = ?, active = ?, tts_settings = ? WHERE id = ?');
                $save->execute(array_merge(array_values($values), [$id]));
            }
            $savedId = $id;
        } else {
            $save = $db->prepare('INSERT INTO voice_configurations (provider_id, name, model_code, voice_code, language, gender,
                style, speed, pitch_min, pitch_max, temperature_min, temperature_max,
                sample_rate, output_format, inr_per_thousand_chars, active, tts_settings)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $save->execute(array_values($values));
            $savedId = (int) $db->lastInsertId();
            $changed = array_keys($values);
        }
        $nextDefault = $makeDefault ? (string) $savedId : ($previousDefault === (string) $savedId ? '' : $previousDefault);
        if ($nextDefault !== $previousDefault) {
            $db->prepare("UPDATE app_settings SET setting_value=? WHERE setting_key='default_tts_voice'")->execute([$nextDefault]);
            $changed[] = 'default_tts_voice';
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
$tts = isset($config['tts_settings']) ? json_decode($config['tts_settings'], true) : [];
$tts += ['max_chars' => SARVAM_TEXT_LIMIT, 'preview_sample' => sarvam_preview_sample($config['language']),
    'loudness' => '', 'enable_preprocessing' => false, 'dict_id' => ''];
if ($error !== '') {
    foreach ($config as $field => $value) {
        if (isset($_POST[$field]) && $field !== 'tts_settings') $config[$field] = post_value($field);
    }
    foreach (array_keys($tts) as $field) {
        if (isset($_POST[$field])) $tts[$field] = post_value($field);
    }
    $config['active'] = checked_setting('active');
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
<div class="alert alert-light border small mb-3">
    <div class="fw-semibold mb-1"><i class="bi bi-mic me-1 text-primary" aria-hidden="true"></i>Voice Library &amp; Pricing Guide</div>
    <p class="mb-1">Add a voiceover speaker from your Text-to-Speech provider (such as <strong>Sarvam AI</strong>). Pricing is in <strong>INR per 1,000 characters</strong> (1,000 characters &approx; 1 minute of narration).</p>
    <div class="d-flex flex-wrap gap-3">
        <a href="https://docs.sarvam.ai" target="_blank" rel="noopener noreferrer"><i class="bi bi-book me-1" aria-hidden="true"></i>Sarvam AI Docs</a>
        <a href="https://dashboard.sarvam.ai" target="_blank" rel="noopener noreferrer"><i class="bi bi-key me-1" aria-hidden="true"></i>Sarvam AI Dashboard</a>
    </div>
</div>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(app_url('libraries/voices.php?add=1#configurationForm')) ?>" class="btn btn-primary co-btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Voice</a>
</div>
<div class="co-card mb-4">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Configured Voices (<?= count($records) ?>)</h2></div>
    <div class="co-card-body">
        <?php if (!$records): ?><p class="small text-muted mb-0">No voices configured yet.</p><?php endif; ?>
        <?php foreach ($records as $row): ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-bottom">
                <div class="text-break"><div class="fw-semibold"><?= e($row['name']) ?></div><div class="small text-muted"><?= e($row['provider_name'] . ' · ' . $row['model_code']) ?><?= (string) $row['id'] === $defaultVoice ? ' · Default' : '' ?></div></div>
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
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0"><?= $id ? 'Edit Voice' : 'Add Voice' ?></h2>
        <?php if ($providers): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="resetVoiceDefaultsBtn">Reset to Recommended Defaults</button>
        <?php endif; ?>
    </div>
    <div class="co-card-body">
        <?php if (!$providers): ?>
            <a class="btn btn-outline-primary" href="<?= e(app_url('settings/api_configuration.php')) ?>">Configure a compatible API provider</a>
        <?php else: ?>
            <form class="row g-3" method="post">
                <?php csrf_field(); ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <?php
                settings_select('provider_id', 'Provider *', $config['provider_id'], ['' => 'Choose a provider'] + $providers, 'required data-select2="false"');
                settings_input('name', 'Display Name *', $config['name'], 'text', 'maxlength="100" required placeholder="e.g., Simran (Hindi)"', 'Friendly name shown in the Create Video voice picker.');
                settings_input('model_code', 'Provider Model ID *', $config['model_code'], 'text', 'maxlength="160" required');
                settings_select('sarvam_model', 'TTS Model *', $config['model_code'], ['' => 'Choose a model'] + SARVAM_MODELS, 'data-select2="false"');
                settings_select('voice_preset', 'Sarvam Voice Preset (Optional)', '', ['' => 'Enter a speaker ID or choose a preset'] + array_combine(
                    array_map(static fn ($index) => 'voice-' . $index, array_keys(sarvam_voice_presets())), array_column(sarvam_voice_presets(), 'name')
                ), 'data-select2="false"');
                settings_input('voice_code', 'Speaker or Voice ID *', $config['voice_code'], 'text', 'maxlength="160" required', 'Exact speaker ID supported by the provider.');
                settings_input('language', 'Language Tag *', $config['language'], 'text', 'maxlength="35" placeholder="en-IN" required', 'BCP-47 language code (e.g., en-IN, hi-IN).');
                settings_select('gender', 'Gender *', $config['gender'], $genders);
                settings_select('sarvam_language', 'Language *', $config['language'], ['' => 'Choose a language'] + sarvam_languages(), 'data-select2="false"');
                ?>
                <div class="col-12" id="defaultVoiceField">
                    <label class="d-inline-flex gap-2 align-items-center co-settings-summary">
                        <input type="checkbox" name="default_voice" value="1"<?= ($error ? checked_setting('default_voice') : ($id && (string) $id === $defaultVoice)) ? ' checked' : '' ?>>
                        Use this provider, model and voice as the wizard default
                    </label>
                </div>
                <details class="col-12 border rounded-3 p-3"<?= $error ? ' open' : '' ?>>
                <summary class="co-settings-summary fw-semibold small">Advanced Settings</summary>
                <div class="row g-3 mt-1">
                <?php
                settings_input('style', 'Voice Style (Optional)', $config['style'], 'text', 'maxlength="100" placeholder="e.g., Conversational"');
                settings_input('speed', 'Default Speed (Optional)', $config['speed'] ?? '', 'number', 'min="0.1" max="5" step="0.01" placeholder="1.00"', 'Sarvam: 0.50–2.00 (Recommended: 1.00). General: 0.10–5.00.');
                settings_input('pitch_min', 'Minimum Pitch (Optional)', $config['pitch_min'], 'number', 'min="-100" max="100" step="0.01" placeholder="-0.50"', 'Sarvam: -0.50 to 0.50.');
                settings_input('pitch_max', 'Maximum Pitch (Optional)', $config['pitch_max'], 'number', 'min="-100" max="100" step="0.01" placeholder="0.50"', 'Must be >= Minimum Pitch.');
                settings_input('temperature_min', 'Minimum Temperature (Optional)', $config['temperature_min'], 'number', 'min="0" max="10" step="0.01" placeholder="0.01"', 'Sarvam: 0.01–1.00.');
                settings_input('temperature_max', 'Maximum Temperature (Optional)', $config['temperature_max'], 'number', 'min="0" max="10" step="0.01" placeholder="1.00"', 'Must be >= Minimum Temperature.');
                settings_input('sample_rate', 'Sample Rate (Hz, Optional)', $config['sample_rate'], 'number', 'min="8000" max="192000" placeholder="44100"', 'Supported: 8,000–192,000 Hz (Sarvam: 8,000–48,000 Hz).');
                settings_select('sarvam_rate', 'Sample Rate (Hz)', $config['sample_rate'] ?: 44100, array_combine(SARVAM_SAMPLE_RATES, SARVAM_SAMPLE_RATES), 'data-select2="false"');
                settings_select('sarvam_format', 'Audio Format', $config['output_format'] ?: 'wav', SARVAM_AUDIO_FORMATS, 'data-select2="false"');
                settings_select('output_format', 'Output Format (Optional)', $config['output_format'], $formats);
                settings_input('inr_per_thousand_chars', 'Price (INR per 1K Characters, Optional)', $config['inr_per_thousand_chars'], 'number', 'min="0" max="99999999" step="0.000001" placeholder="e.g., 2.00"', 'Cost per 1,000 characters (0–99,999,999). Used for budget estimates.');
                settings_input('max_chars', 'Maximum Characters per Request *', $tts['max_chars'], 'number', 'min="1" max="2500"', 'Supported: 1–2,500 characters (Recommended: 2,500).');
                settings_input('preview_sample', 'Preview Sample *', $tts['preview_sample'], 'text', 'maxlength="200"', 'Short sample text (<= 200 chars) used when testing this voice.');
                settings_input('loudness', 'Loudness (Optional)', $tts['loudness'], 'number', 'min="0.1" max="2.5" step="0.01" placeholder="1.00"', 'Supported: 0.10–2.50 (Recommended: 1.00).');
                settings_input('dict_id', 'Pronunciation Dictionary ID (Optional)', $tts['dict_id'], 'text', 'maxlength="10" placeholder="p_1234abcd"', 'Optional Sarvam dictionary ID (format: p_ followed by 8 hex chars).');
                ?>
                    <div class="col-12" id="preprocessingField">
                        <label class="d-inline-flex gap-2 align-items-center co-settings-summary">
                            <input type="checkbox" name="enable_preprocessing" value="1"<?= $tts['enable_preprocessing'] ? ' checked' : '' ?>> Enable text preprocessing
                        </label>
                    </div>
                </div>
                </details>
                <?php settings_active((bool) $config['active']);
                ?>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary co-btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Voice</button>
                    <a class="btn btn-outline-secondary" href="<?= e(app_url('libraries/voices.php')) ?>">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    const provider = document.getElementById('provider_id');
    if (!provider) return;
    const protocols = <?= json_encode($protocols, JSON_HEX_TAG) ?>;
    const presets = <?= json_encode(sarvam_voice_presets(), JSON_HEX_TAG) ?>;
    const samples = <?= json_encode(array_combine(array_keys(sarvam_languages()), array_map('sarvam_preview_sample', array_keys(sarvam_languages()))), JSON_HEX_TAG) ?>;
    const field = id => document.getElementById(id);
    const pairs = {sarvam_model: 'model_code', sarvam_language: 'language', sarvam_rate: 'sample_rate', sarvam_format: 'output_format'};
    function sync() {
        const sarvam = protocols[provider.value] === 'sarvam_rest';
        Object.entries(pairs).forEach(([select, input]) => {
            field(select).parentElement.hidden = !sarvam;
            field(select).disabled = !sarvam;
            field(select).required = sarvam;
            field(input).parentElement.hidden = sarvam;
            if (sarvam) field(input).value = field(select).value;
        });
        ['voice_preset', 'max_chars', 'preview_sample', 'loudness', 'dict_id'].forEach(id => {
            field(id).disabled = !sarvam;
            field(id).parentElement.hidden = !sarvam;
        });
        field('defaultVoiceField').hidden = !sarvam;
        field('preprocessingField').hidden = !sarvam;
        if (sarvam && !field('speed').value) field('speed').value = '1';
        field('speed').min = sarvam ? '0.5' : '0.1';
        field('speed').max = sarvam ? '2' : '5';
        field('speed').required = sarvam;
        field('preview_sample').required = sarvam;
        field('max_chars').required = sarvam;
    }
    provider.closest('form').addEventListener('invalid', event => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    provider.addEventListener('change', sync);
    Object.keys(pairs).forEach(id => field(id).addEventListener('change', sync));
    field('sarvam_language').addEventListener('change', () => {
        if (!field('preview_sample').value) field('preview_sample').value = samples[field('sarvam_language').value] || '';
    });
    field('voice_preset').addEventListener('change', event => {
        if (!event.target.value) return;
        const preset = presets[Number(event.target.value.split('-')[1])];
        Object.entries(preset).forEach(([key, value]) => { field(key).value = value; });
        field('sarvam_language').value = preset.language;
        field('sarvam_model').value = 'bulbul:v4-flash';
        field('pitch_min').value = '-0.5';
        field('pitch_max').value = '0.5';
        field('temperature_min').value = '0.01';
        field('temperature_max').value = '1';
        field('preview_sample').value = samples[preset.language];
        field('inr_per_thousand_chars').value = '2';
        if (window.jQuery) window.jQuery(field('gender')).trigger('change.select2');
        sync();
    });
    const resetVoiceBtn = document.getElementById('resetVoiceDefaultsBtn');
    if (resetVoiceBtn) {
        resetVoiceBtn.addEventListener('click', () => {
            if (!confirm('Reset playback and technical voice settings to recommended defaults? Your voice name and speaker ID will be kept.')) return;
            const sarvam = protocols[provider.value] === 'sarvam_rest';
            field('speed').value = '1.00';
            if (sarvam) {
                field('sarvam_model').value = 'bulbul:v4-flash';
                field('sarvam_rate').value = '44100';
                field('sarvam_format').value = 'wav';
                field('pitch_min').value = '-0.50';
                field('pitch_max').value = '0.50';
                field('temperature_min').value = '0.01';
                field('temperature_max').value = '1.00';
                field('max_chars').value = '2500';
                field('loudness').value = '1.00';
            }
            sync();
        });
    }
    sync();
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
