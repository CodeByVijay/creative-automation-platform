<?php
require_once __DIR__ . '/../includes/render_engine.php';
$admin = require_admin();
$db = main_database();
$values = render_configuration($db);
$fields = render_fields();
$error = $invalid = '';
$diagnostics = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        if (post_value('action') === 'test') {
            $diagnostics = render_test_environment($values);
        } else {
            $input = [];
            foreach ($fields as $key => [$label, $type]) {
                $invalid = $key;
                $label = trim(str_replace([' *',' (Optional)'], '', $label));
                if (is_array($type)) {
                    $input[$key] = array_is_list($type)
                        ? (string) setting_integer($key, $label, $type[0], $type[1])
                        : setting_choice($key, $label, $type);
                } else {
                    $input[$key] = setting_text($key, $label, 255, $type !== 'path');
                    if ($type === 'folder') render_folder($input[$key], true);
                    if ($type === 'path' && ($key !== 'render_qrencode' || $input[$key] !== '')) {
                        render_binary(substr($key, 7), $input[$key]);
                    }
                    if ($type === 'color' && !preg_match('/\A#[a-fA-F0-9]{6}\z/', $input[$key])) {
                        throw new InvalidArgumentException('Choose a six-digit hex color.');
                    }
                }
            }
            $invalid = 'render_work_folder';
            if ($input['render_output_folder'] === $input['render_work_folder']) throw new InvalidArgumentException('Choose a folder separate from the final video folder.');
            $invalid = '';
            $db->beginTransaction();
            $update = $db->prepare('UPDATE app_settings SET setting_value=? WHERE setting_key=?');
            $changes = [];
            foreach ($input as $key => $value) {
                if ((string) $values[$key] !== (string) $value) {
                    $update->execute([$value, $key]);
                    $changes[] = $key;
                }
            }
            if ($changes) audit_change($db, (int) $admin['id'], 'updated', 'render_settings', null, $changes);
            $db->commit();
            flash_success('Rendering settings saved.');
            redirect_to('settings/render.php');
        }
    } catch (Throwable $failure) {
        if ($db->inTransaction()) $db->rollBack();
        $error = settings_error($failure);
        if (post_value('action') !== 'test') foreach ($fields as $key => $ignored) $values[$key] = post_value($key);
    }
}
$pageTitle = 'Render Settings';
$pageSubtitle = 'Configure the server that creates your MP4 videos';
$activePage = 'set_general';
include __DIR__ . '/../includes/header.php';

function render_setting_field(string $key, array $field, array $values, string $error, string $invalid): void
{
    [$label, $type, $help] = $field;
    $bad = $key === $invalid;
    ?>
    <div class="col-12 col-md-6">
        <label class="form-label fw-semibold small" for="<?= e($key) ?>"><?= e($label) ?></label>
        <?php if (is_array($type) && !array_is_list($type)): ?>
            <select id="<?= e($key) ?>" name="<?= e($key) ?>" required class="form-select<?= $bad ? ' is-invalid' : '' ?>">
                <?php foreach ($type as $value => $caption): ?>
                    <option value="<?= e((string) $value) ?>"<?= selected_option($values[$key], $value) ?>><?= e($caption) ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <?php $htmlType = is_array($type) ? 'number' : ($type === 'color' ? 'color' : 'text'); ?>
            <input id="<?= e($key) ?>" name="<?= e($key) ?>" class="form-control<?= $bad ? ' is-invalid' : '' ?>" type="<?= e($htmlType) ?>"
                value="<?= e((string) $values[$key]) ?>" <?= $type === 'path' ? '' : 'required' ?>
                <?= is_array($type) ? 'min="' . $type[0] . '" max="' . $type[1] . '"' : 'maxlength="255"' ?><?= $bad ? ' autofocus' : '' ?>>
        <?php endif; ?>
        <?php if ($bad): ?><div class="invalid-feedback"><?= e($error) ?></div><?php endif; ?>
        <div class="form-text"><?= e($help) ?></div>
    </div>
    <?php
}
$mainFields = array_slice($fields, 0, 6, true);
?>
<div class="co-card mb-3">
    <div class="co-card-body">
        <?php settings_alert($invalid === '' ? $error : ''); ?>
        <?php if ($diagnostics): ?>
            <section aria-labelledby="renderDiagnosticHeading" class="mb-4">
                <h2 id="renderDiagnosticHeading" class="h6">Saved Environment Test</h2>
                <p class="form-text">These checks ran under web PHP. Run the worker from cPanel Terminal to confirm CLI access too.</p>
                <ul class="list-group list-group-flush">
                    <?php foreach ($diagnostics as $item):
                        [$tone, $icon] = match ($item['status']) {
                            'Available' => ['success', 'bi-check-circle-fill'],
                            'Optional' => ['info', 'bi-info-circle-fill'],
                            'Configuration required' => ['warning', 'bi-exclamation-triangle-fill'],
                            default => ['danger', 'bi-x-circle-fill'],
                        };
                        ?>
                        <li class="list-group-item px-0">
                            <div class="d-flex gap-2 flex-wrap align-items-center">
                                <strong><?= e($item['label']) ?></strong>
                                <span class="badge text-bg-<?= e($tone) ?>"><i class="bi <?= e($icon) ?> me-1" aria-hidden="true"></i><?= e($item['status']) ?></span>
                            </div>
                            <p class="form-text mb-0"><?= e($item['detail']) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <ol class="small">
            <li>Confirm your host provides FFmpeg and FFprobe. Enter paths if automatic detection needs help.</li>
            <li>Save private storage and encoding settings, then run the environment test.</li>
            <li>Set up the PHP worker in cPanel Cron Jobs. Use General Settings to set video dimensions, workspace time and job concurrency.</li>
        </ol>
        <p class="small"><a href="<?= e(app_url('settings/general.php')) ?>">Open General Settings</a> ·
            <a href="https://ffmpeg.org/ffmpeg.html" rel="noopener noreferrer" target="_blank">FFmpeg documentation</a> ·
            <a href="https://docs.cpanel.net/cpanel/advanced/cron-jobs/" rel="noopener noreferrer" target="_blank">cPanel Cron Jobs</a></p>
        <form class="d-flex flex-wrap gap-2" method="post" id="renderEnvironmentTest">
            <?php csrf_field(); ?>
            <button name="action" value="test" class="btn btn-outline-primary"><i class="bi bi-tools me-1"></i>Test Rendering Environment</button>
        </form>
    </div>
</div>
<form method="post" class="co-card" id="renderSettingsForm">
    <?php csrf_field(); ?>
    <div class="co-card-body">
        <div class="d-flex flex-wrap gap-2 mb-3 align-items-end">
            <div>
                <label for="renderPreset" class="form-label fw-semibold small">Recommended presets</label>
                <select id="renderPreset" class="form-select" data-select2="false">
                    <option value="shared">Shared Hosting — Recommended</option>
                    <option value="balanced">Balanced Quality</option>
                    <option value="high">High Quality</option>
                </select>
            </div>
            <button id="renderApplyPreset" type="button" class="btn btn-outline-primary">Apply Preset</button>
            <button id="renderReset" type="button" class="btn btn-outline-secondary">Reset to Recommended Defaults</button>
        </div>
        <div class="row g-3"><?php foreach ($mainFields as $key => $field) render_setting_field($key, $field, $values, $error, $invalid); ?></div>
        <details class="mt-4 border rounded-3 p-3"<?= $invalid && !isset($mainFields[$invalid]) ? ' open' : '' ?>>
            <summary class="fw-semibold">Advanced Settings</summary>
            <div class="row g-3 mt-1"><?php foreach (array_diff_key($fields, $mainFields) as $key => $field) render_setting_field($key, $field, $values, $error, $invalid); ?></div>
        </details>
        <button class="btn btn-primary co-btn-primary mt-3" name="action" value="save">Save Render Settings</button>
    </div>
</form>
<script>
document.getElementById('renderEnvironmentTest').addEventListener('submit', function () {
    const button = this.querySelector('button');
    const action = document.createElement('input');
    action.type = 'hidden'; action.name = 'action'; action.value = 'test';
    this.append(action);
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Testing saved environment…';
});
const renderPresets = {
    shared: {render_fps:25, render_preset:'veryfast', render_crf:22, render_audio_kbps:128, render_threads:1},
    balanced: {render_fps:25, render_preset:'fast', render_crf:20, render_audio_kbps:160, render_threads:1},
    high: {render_fps:30, render_preset:'medium', render_crf:18, render_audio_kbps:192, render_threads:2}
};
function applyRenderFields(fields) {
    Object.entries(fields).forEach(([key, value]) => {
        const input = document.getElementById(key);
        input.value = value;
        input.dispatchEvent(new Event('change', {bubbles:true}));
    });
}
document.getElementById('renderApplyPreset').addEventListener('click', () => applyRenderFields(renderPresets[document.getElementById('renderPreset').value]));
document.getElementById('renderReset').addEventListener('click', () => {
    if (window.confirm('Load recommended rendering values into this form? Save to apply them.')) {
        applyRenderFields({...renderPresets.shared, render_max_seconds:90, render_timeout:900, render_attempts:3, render_retry_delay:5,
            render_storage_mb:4096, render_free_mb:256, render_video_codec:'libx264', render_audio_codec:'aac',
            render_short_video:'hold', render_fit_color:'#151923', render_font:'Noto Sans Devanagari', render_subtitle_size:4,
            render_subtitle_color:'#FFFFFF', render_subtitle_background:'#161822', render_transition:'crossfade', render_voice_volume:100, render_music_volume:20});
    }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
