<?php
require_once __DIR__ . '/../includes/render_config.php';

$admin = (int) require_admin()['id'];
$db = main_database();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $path = null;
    $lock = null;
    try {
        $title = setting_text('title', 'Track name', 120);
        $license = setting_text('license', 'Usage rights', 255);
        $settings = render_configuration($db);
        $upload = $_FILES['track'] ?? [];
        $file = $upload['tmp_name'] ?? '';
        $size = (int) ($upload['size'] ?? 0);
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file)
            || $size <= 0 || $size > (int) $settings['media_max_mb'] * 1048576) {
            throw new InvalidArgumentException('Choose a WAV or MP3 within the workspace and server upload limits.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        $ext = match ($mime) {
            'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
            'audio/mpeg', 'audio/mp3' => 'mp3',
            default => throw new InvalidArgumentException('Choose a valid WAV or MP3 music file.'),
        };
        $lock = private_asset_lock('render-music-writes');
        $folder = private_asset_directory('music', true);
        $query = $db->prepare('SELECT COALESCE(SUM(bytes),0) FROM render_music');
        $query->execute();
        if ((int) $query->fetchColumn() + $size > (int) $settings['media_storage_mb'] * 1048576
            || (float) disk_free_space($folder) < (int) $settings['render_free_mb'] * 1048576 + $size) {
            throw new InvalidArgumentException('The private music library needs more storage. Check General and Render Settings.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $path = $folder . '/' . $name;
        if (!move_uploaded_file($file, $path) || !chmod($path, 0600)) throw new InvalidArgumentException('The server could not store this track privately.');
        $seconds = render_audio_duration(render_binary('ffprobe', $settings['render_ffprobe']), $path, microtime(true) + 5);
        if ($seconds > 1800) throw new InvalidArgumentException('Choose a track of 30 minutes or less.');
        $db->beginTransaction();
        $db->prepare('INSERT INTO render_music (admin_id,title,license_note,file_name,bytes,duration) VALUES (?,?,?,?,?,?)')
            ->execute([$admin, $title, $license, $name, $size, $seconds]);
        audit_change($db, $admin, 'created', 'render_music', (int) $db->lastInsertId(), ['title','license_note','file']);
        $db->commit();
        $path = null;
        flash_success('Music uploaded. You can select it in Step 5 of any campaign.');
        redirect_to('libraries/music.php');
    } catch (Throwable $failure) {
        if ($db->inTransaction()) $db->rollBack();
        if ($path !== null && is_file($path)) @unlink($path);
        $error = settings_error($failure);
    } finally {
        if ($lock) fclose($lock);
    }
}
$query = $db->prepare('SELECT id,title,license_note,bytes,duration FROM render_music WHERE admin_id=? ORDER BY id DESC LIMIT 100');
$query->execute([$admin]);
$tracks = $query->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Music Library';
$pageSubtitle = 'Licensed background tracks for your videos';
$activePage = 'lib_music';
include __DIR__ . '/../includes/header.php';
?>
<div class="co-card mb-3">
    <div class="co-card-body">
        <?php settings_alert($error); ?>
        <form method="post" enctype="multipart/form-data" class="row g-3">
            <?php csrf_field(); ?>
            <?php settings_input('title', 'Track name *', post_value('title'), 'text', 'maxlength="120" required');
            settings_input('license', 'Usage rights *', post_value('license'), 'text', 'maxlength="255" required', 'Enter the license or describe your permission to use this music commercially.'); ?>
            <div class="col-12 col-sm-6">
                <label for="track" class="form-label fw-semibold small">WAV or MP3 file *</label>
                <input class="form-control" type="file" id="track" name="track" accept=".mp3,.wav,audio/mpeg,audio/wav" required>
            </div>
            <div class="col-12"><button class="btn btn-primary co-btn-primary"><i class="bi bi-upload me-2"></i>Upload Track</button></div>
        </form>
    </div>
</div>
<div class="row row-cols-1 row-cols-lg-2 g-3">
    <?php foreach ($tracks as $track): ?>
        <div class="col"><article class="co-card h-100"><div class="co-card-body">
            <h2 class="h6 text-break"><?= e($track['title']) ?></h2>
            <p class="small text-muted text-break"><?= e($track['license_note']) ?> · <?= number_format((float) $track['duration'], 1) ?>s</p>
            <audio class="w-100" controls preload="none" src="<?= e(app_url('libraries/music_file.php?id=' . $track['id'])) ?>"></audio>
        </div></article></div>
    <?php endforeach; ?>
</div>
<?php if (!$tracks) render_empty_state('bi-music-note-beamed', 'No music tracks yet', 'Upload a track to reuse it across your campaigns.'); ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
