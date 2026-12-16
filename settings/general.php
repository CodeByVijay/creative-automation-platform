<?php
require_once __DIR__ . '/../includes/settings.php';
$admin = require_admin();
$db = main_database();
$error = '';
$schedules = render_schedules();
$mediaSources = ['catalog_and_stock' => 'Product catalog and stock', 'catalog' => 'Product catalog only', 'stock' => 'Stock only', 'uploads' => 'Uploads only'];
$timezones = array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $values = [
            'video_duration' => setting_integer('video_duration', 'Default duration', 15, 90),
            'typical_min' => setting_integer('typical_min', 'Typical minimum', 15, 90),
            'typical_max' => setting_integer('typical_max', 'Typical maximum', 15, 90),
            'daily_video_target' => setting_integer('daily_video_target', 'Daily video target', 1, 1000),
            'monthly_budget_inr' => setting_decimal('monthly_budget_inr', 'Monthly budget', 0, 100000000, 2, false),
            'aspect_ratio' => setting_choice('aspect_ratio', 'aspect ratio', aspect_ratios()),
            'video_width' => setting_integer('video_width', 'Video width', 144, 4320),
            'video_height' => setting_integer('video_height', 'Video height', 144, 4320),
            'timezone' => setting_choice('timezone', 'timezone', $timezones),
            'simultaneous_renders' => setting_integer('simultaneous_renders', 'Simultaneous renders', 1, 10),
            'render_schedule' => setting_choice('render_schedule', 'render schedule', $schedules),
            'temp_retention_hours' => setting_integer('temp_retention_hours', 'Temporary file retention', 1, 720),
            'media_source' => setting_choice('media_source', 'media source', $mediaSources),
            'media_max_mb' => setting_integer('media_max_mb', 'Maximum media file', 1, 128),
            'media_storage_mb' => setting_integer('media_storage_mb', 'Media storage capacity', 1, 102400),
            'media_repeat' => setting_choice('media_repeat', 'repeat preference', ['allow' => true, 'scenes' => true, 'recent' => true]),
            'media_recent_days' => setting_integer('media_recent_days', 'Recent campaign window', 1, 365),
            'media_cache_days' => setting_integer('media_cache_days', 'Media cache retention', 1, 365),
        ];
        if ($values['render_schedule'] === 'nighttime') {
            $values['render_start'] = setting_text('render_start', 'Window start', 5);
            $values['render_end'] = setting_text('render_end', 'Window end', 5);
        }
        if ($values['typical_min'] > $values['video_duration'] || $values['typical_max'] < $values['video_duration']) {
            throw new InvalidArgumentException('The typical range must contain the default duration.');
        }
        [$ratioWidth, $ratioHeight] = array_map('intval', explode(':', $values['aspect_ratio']));
        if ($values['video_width'] % 2 || $values['video_height'] % 2
            || $values['video_width'] * $ratioHeight !== $values['video_height'] * $ratioWidth) {
            throw new InvalidArgumentException('Resolution must use even dimensions that match the selected aspect ratio.');
        }
        $timePattern = '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/';
        if ($values['render_schedule'] === 'nighttime'
            && (!preg_match($timePattern, $values['render_start']) || !preg_match($timePattern, $values['render_end'])
                || $values['render_start'] === $values['render_end'])) {
            throw new InvalidArgumentException('Enter a valid starting and ending time for the render window.');
        }
        $db->beginTransaction();
        $lock = $db->prepare('SELECT setting_key, setting_value FROM app_settings ORDER BY setting_key FOR UPDATE');
        $lock->execute();
        $previous = $lock->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($values['render_schedule'] !== 'nighttime') {
            $values['render_start'] = $previous['render_start'] ?? '22:00';
            $values['render_end'] = $previous['render_end'] ?? '06:00';
        }
        $changed = changed_fields($previous, $values);
        $save = $db->prepare('UPDATE app_settings SET setting_value = ? WHERE setting_key = ?');
        foreach ($changed as $key) {
            $save->execute([$values[$key], $key]);
        }
        if ($changed) {
            audit_change($db, (int) $admin['id'], 'updated', 'app_settings', null, $changed);
        }
        $db->commit();
        flash_success('General settings saved.');
        redirect_to('settings/general.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = settings_error($exception);
    }
}
$values = app_settings($db);
$pageTitle = 'General Settings';
$pageSubtitle = 'Video defaults, budgets, media and rendering preferences';
$activePage = 'set_general';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="co-card">
            <div class="co-card-header">
                <h2 class="h6 fw-bold mb-0">Workspace Defaults</h2>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="resetGeneralDefaultsBtn">Reset to Recommended Defaults</button>
            </div>
            <div class="co-card-body">
                <form class="row g-3" method="post" id="generalSettingsForm">
                    <?php csrf_field(); ?>
                    <?php
                    settings_input('video_duration', 'Default Duration (Seconds) *', $values['video_duration'], 'number', 'min="15" max="90" required', 'Supported: 15–90s. Recommended: 35s for Reels/Shorts.');
                    settings_input('daily_video_target', 'Daily Video Target *', $values['daily_video_target'], 'number', 'min="1" max="1000" required', 'Supported: 1–1,000 videos/day. Recommended: 2.');
                    settings_input('typical_min', 'Typical Minimum (Seconds) *', $values['typical_min'], 'number', 'min="15" max="90" required', 'Supported: 15–90s. Must be <= Default Duration (Recommended: 30s).');
                    settings_input('typical_max', 'Typical Maximum (Seconds) *', $values['typical_max'], 'number', 'min="15" max="90" required', 'Supported: 15–90s. Must be >= Default Duration (Recommended: 40s).');
                    settings_select('aspect_ratio', 'Default Aspect Ratio *', $values['aspect_ratio'], aspect_ratios());
                    settings_select('timezone', 'Timezone *', $values['timezone'], $timezones);
                    settings_input('video_width', 'Frame Width (Pixels) *', $values['video_width'], 'number', 'min="144" max="4320" step="2" required', 'Even number (144–4320). 9:16 = 1080, 1:1 = 1080, 16:9 = 1920.');
                    settings_input('video_height', 'Frame Height (Pixels) *', $values['video_height'], 'number', 'min="144" max="4320" step="2" required', 'Even number (144–4320). 9:16 = 1920, 1:1 = 1080, 16:9 = 1080.');
                    settings_input('monthly_budget_inr', 'Monthly API Budget (INR) *', $values['monthly_budget_inr'], 'number', 'min="0" max="100000000" step="0.01" required', 'Total monthly cap across all AI & voice APIs (0–100,000,000). Recommended: ₹100–₹500 for testing.');
                    ?>
                    <div class="col-12"><h3 class="h6 fw-bold pt-3 border-top mb-0">Media Sources</h3></div>
                    <?php
                    settings_select('media_source', 'Preferred Media Source *', $values['media_source'], $mediaSources);
                    settings_select('media_repeat', 'Media Repetition *', $values['media_repeat'], ['allow' => 'Allow repeats', 'scenes' => 'Prefer a different asset in each scene', 'recent' => 'Avoid repeats in scenes and recent campaigns']);
                    settings_input('media_recent_days', 'Recent Campaign Window (Days) *', $values['media_recent_days'], 'number', 'min="1" max="365" required', 'Supported: 1–365 days (Recommended: 14).');
                    settings_input('media_max_mb', 'Maximum Media File (MiB) *', $values['media_max_mb'], 'number', 'min="1" max="128" required', 'Applies to each upload and media download. Range 1–128 MiB. Recommended 25 MiB. Stock downloads also follow the provider’s own limit.');
                    settings_input('media_storage_mb', 'Media Storage Capacity (MiB) *', $values['media_storage_mb'], 'number', 'min="1" max="102400" required', 'Supported: 1–102,400 MiB total media disk limit.');
                    settings_input('media_cache_days', 'Cache Retention (Days) *', $values['media_cache_days'], 'number', 'min="1" max="365" required', 'Reserved for future media retention. Stock searches use the provider’s cache hours, and selected assets are kept in My Media.');
                    ?>
                    <div class="col-12"><h3 class="h6 fw-bold pt-3 border-top mb-0">Rendering</h3></div>
                    <?php
                    settings_select('render_schedule', 'Preferred Schedule *', $values['render_schedule'], $schedules);
                    settings_input('simultaneous_renders', 'Max Concurrent Renders *', $values['simultaneous_renders'], 'number', 'min="1" max="10" required', 'Supported: 1–10. Keep at 1 on shared hosting.');
                    $isNighttime = ($values['render_schedule'] ?? '') === 'nighttime';
                    $nighttimeAttr = $isNighttime ? 'required' : 'disabled';
                    ?>
                    <div class="col-12" id="nighttimeWindowFields"<?= $isNighttime ? '' : ' hidden' ?>>
                        <div class="row g-3">
                            <?php
                            settings_input('render_start', 'Nighttime Window Start *', $values['render_start'], 'time', $nighttimeAttr);
                            settings_input('render_end', 'Nighttime Window End *', $values['render_end'], 'time', $nighttimeAttr);
                            ?>
                        </div>
                    </div>
                    <?php
                    settings_input('temp_retention_hours', 'Temporary File Retention (Hours) *', $values['temp_retention_hours'], 'number', 'min="1" max="720" required', 'Supported: 1–720 hours (Recommended: 24).');
                    ?>
                    <div class="col-12"><button type="submit" class="btn btn-primary co-btn-primary"><i class="bi bi-check2 me-1"></i>Save General Settings</button></div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="co-card">
            <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Environment</h2></div>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2 px-3 py-2"><span>PHP</span><strong class="text-break"><?= e(PHP_VERSION) ?></strong></li>
                <li class="list-group-item d-flex justify-content-between px-3 py-2"><span>Application</span><strong><?= e(APP_VERSION) ?></strong></li>
                <li class="list-group-item d-flex justify-content-between px-3 py-2"><span>Main Database</span><span class="co-badge co-badge-success">Connected</span></li>
            </ul>
        </div>
        <a href="<?= e(app_url('settings/activity.php')) ?>" class="btn btn-outline-secondary mt-3">View Configuration History</a>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    function syncNighttimeWindow() {
        var isNighttime = $('#render_schedule').val() === 'nighttime';
        $('#nighttimeWindowFields').prop('hidden', !isNighttime);
        $('#render_start, #render_end').prop({
            required: isNighttime,
            disabled: !isNighttime
        });
    }
    $('#render_schedule').on('change', syncNighttimeWindow);
    window.addEventListener('pageshow', syncNighttimeWindow);
    syncNighttimeWindow();

    $('#resetGeneralDefaultsBtn').on('click', function () {
        if (!confirm('Reset General, Media, Budget, and Rendering fields to recommended defaults? Click Save General Settings to apply.')) {
            return;
        }
        var defaults = {
            video_duration: '35', typical_min: '30', typical_max: '40', daily_video_target: '2',
            monthly_budget_inr: '100.00', aspect_ratio: '9:16', video_width: '1080', video_height: '1920',
            timezone: 'Asia/Kolkata', media_source: 'catalog_and_stock', media_repeat: 'scenes',
            media_recent_days: '14', media_max_mb: '25', media_storage_mb: '2048', media_cache_days: '30',
            render_schedule: 'nighttime', simultaneous_renders: '1', render_start: '22:00', render_end: '06:00',
            temp_retention_hours: '24'
        };
        Object.keys(defaults).forEach(function (k) {
            var $el = $('#' + k);
            if ($el.length) {
                $el.val(defaults[k]);
                if ($el.data('select2')) $el.trigger('change.select2');
            }
        });
        syncNighttimeWindow();
    });

    $('#generalSettingsForm').on('submit', function (e) {
        var dur = parseInt($('#video_duration').val(), 10);
        var minD = parseInt($('#typical_min').val(), 10);
        var maxD = parseInt($('#typical_max').val(), 10);
        if (minD > dur || maxD < dur) {
            e.preventDefault();
            alert('Typical Minimum must be <= Default Duration and Typical Maximum must be >= Default Duration.');
        }
    });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
