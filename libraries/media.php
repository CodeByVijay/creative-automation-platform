<?php
require_once __DIR__ . '/../includes/media_library.php';
$admin = (int) require_admin()['id'];
$db = main_database();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !empty($_SERVER['CONTENT_LENGTH'])) {
        http_response_code(413);
        $error = 'The upload exceeded the server’s request size limit.';
    } else {
        require_csrf();
        try {
            $action = setting_choice('action', 'media action', ['upload' => true, 'edit' => true, 'delete' => true]);
            if ($action === 'upload') {
                upload_media_file($db, $admin);
                flash_success('Media is available in your library.');
            } else {
                $id = setting_integer('id', 'Media file', 1, 4294967295);
                if ($action === 'delete') {
                    delete_unused_media($db, $admin, $id);
                    flash_success('Unused media deleted.');
                } else {
                    $values = ['title' => setting_text('title', 'Title', 160), 'tags' => setting_text('tags', 'Tags', 255, false),
                        'approved' => checked_setting('approved'), 'active' => checked_setting('active')];
                    $db->beginTransaction();
                    $query = $db->prepare('SELECT title,tags,approved,active FROM media_assets WHERE id=? AND admin_id=? FOR UPDATE');
                    $query->execute([$id, $admin]);
                    $row = $query->fetch(PDO::FETCH_ASSOC);
                    if (!$row) throw new InvalidArgumentException('Media could not be found.');
                    $changed = changed_fields($row, $values);
                    if ($changed) {
                        $db->prepare('UPDATE media_assets SET title=?,tags=?,approved=?,active=? WHERE id=? AND admin_id=?')
                            ->execute(array_merge(array_values($values), [$id, $admin]));
                        audit_change($db, $admin, 'updated', 'media_asset', $id, $changed);
                    }
                    $db->commit();
                    flash_success('Media details saved.');
                }
            }
            redirect_to('libraries/media.php');
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            $error = settings_error($exception);
        }
    }
}
$types = ['' => 'All media', 'image' => 'Images', 'video' => 'Videos'];
$sources = ['' => 'All sources', 'upload' => 'Uploads', 'product' => 'Product photos', 'stock' => 'Stock media'];
$states = ['' => 'Any status', '1' => 'Active', '0' => 'Inactive'];
$q = mb_substr(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', 0, 100, 'UTF-8');
$filters = ['q' => $q];
foreach (['kind' => $types, 'source' => $sources, 'active' => $states] as $field => $allowed) {
    $value = $_GET[$field] ?? '';
    $filters[$field] = is_string($value) && isset($allowed[$value]) ? $value : '';
}
$page = max(1, min(500, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));
$results = media_list($db, $admin, $filters, $page);
$settings = app_settings($db);
$pageTitle = 'Media Library';
$pageSubtitle = 'Manage images and footage for your campaigns';
$activePage = 'lib_media';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
?>
<div class="co-card mb-3">
    <div class="co-card-body">
        <form class="row g-2 align-items-end" method="get">
            <div class="col-12 col-lg-4">
                <label class="form-label small fw-semibold" for="media_q">Search Titles or Tags</label>
                <input class="form-control" type="search" id="media_q" name="q" value="<?= e($q) ?>" maxlength="100">
            </div>
            <?php foreach (['kind' => ['Type', $types], 'source' => ['Source', $sources], 'active' => ['Status', $states]] as $key => [$label, $options]): ?>
                <div class="col-6 col-lg-2">
                    <label class="form-label small fw-semibold" for="filter_<?= e($key) ?>"><?= e($label) ?></label>
                    <select class="form-select" id="filter_<?= e($key) ?>" name="<?= e($key) ?>">
                    <?php foreach ($options as $value => $name): ?>
                        <option value="<?= e((string) $value) ?>"<?= selected_option($filters[$key], $value) ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <div class="col-6 col-lg-2"><button class="btn btn-outline-primary w-100">Search</button></div>
        </form>
    </div>
</div>
<details class="co-card mb-3"<?= $error !== '' && post_value('action') === 'upload' ? ' open' : '' ?>>
    <summary class="co-card-header co-settings-summary">Upload Media</summary>
    <div class="co-card-body">
        <form class="row g-2 align-items-end" method="post" enctype="multipart/form-data">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="upload">
            <div class="col-12 col-lg-5">
                <label class="form-label small fw-semibold" for="media_file">JPEG, PNG, WebP or H.264 MP4</label>
                <input class="form-control" type="file" id="media_file" name="media_file" accept=".jpg,.jpeg,.png,.webp,.mp4" required>
                <div class="form-text">Workspace limit <?= (int) $settings['media_max_mb'] ?> MiB per file.</div>
            </div>
            <?php settings_input('title', 'Title (Optional)', '', 'text', 'maxlength="160"'); ?>
            <?php settings_input('tags', 'Tags (Optional)', '', 'text', 'maxlength="255"'); ?>
            <div class="col-12"><button class="btn btn-primary co-btn-primary">Upload</button></div>
        </form>
    </div>
</details>
<?php if (!$results['items']): ?>
    <p class="alert alert-light border">No matching media. Upload a file or select an asset in the video wizard.</p>
<?php endif; ?>
<div class="row g-3">
<?php foreach ($results['items'] as $item):
    $url = app_url('libraries/media_file.php?id=' . $item['id']);
    $metadata = $item['metadata'];
?>
    <article class="col-12 col-sm-6 col-xl-4">
        <div class="co-card h-100">
            <div class="co-card-body">
                <?php if ($item['kind'] === 'video'): ?>
                    <video src="<?= e($url) ?>" class="co-library-preview" controls playsinline preload="none" aria-label="<?= e($item['title']) ?>"></video>
                <?php else: ?>
                    <a class="d-block" href="<?= e($url) ?>" target="_blank" rel="noopener"><img class="co-library-preview" loading="lazy" src="<?= e($url) ?>" alt="<?= e($item['title']) ?>"></a>
                <?php endif; ?>
                <h2 class="h6 text-break mt-2 mb-1"><?= e($item['title']) ?></h2>
                <p class="small text-muted mb-1"><?= e($sources[$item['source']]) ?> · <?= (int) $item['width'] ?> × <?= (int) $item['height'] ?>
                    <?= $item['duration'] ? ' · ' . number_format((float) $item['duration'], 2) . ' s' : '' ?>
                    · <?= number_format((float) $item['bytes'] / 1024, 0) ?> KiB</p>
                <p class="small mb-1"><?= $item['active'] ? 'Active' : 'Inactive' ?> · <?= $item['approved'] ? 'Approved' : 'Pending approval' ?>
                    · <?= (int) $item['campaigns'] ?> campaign(s) · <?= e($item['created_at']) ?> UTC</p>
                <?php if ($item['tags']): ?><p class="small text-break mb-1"><?= e($item['tags']) ?></p><?php endif; ?>
                <?php if (!empty($metadata['credit'])): ?>
                    <a class="btn btn-outline-secondary" href="<?= e($metadata['credit']) ?>" target="_blank" rel="noopener">Pixabay<?= $metadata['author'] ? ' · ' . e($metadata['author']) : '' ?></a>
                <?php elseif (!empty($metadata['product_name'])): ?>
                    <p class="small mb-1 text-break">Product · <?= e($metadata['product_name']) ?></p>
                <?php endif; ?>
                <a class="btn btn-outline-secondary" href="<?= e($url . '&download=1') ?>">Download</a>
                <details class="mt-2">
                    <summary class="co-settings-summary">Manage Asset</summary>
                    <form method="post" class="vstack gap-2">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                        <label class="small">Title<input name="title" class="form-control" maxlength="160" required value="<?= e($item['title']) ?>"></label>
                        <label class="small">Tags<input name="tags" class="form-control" maxlength="255" value="<?= e($item['tags']) ?>"></label>
                        <label class="co-settings-summary d-flex align-items-center gap-2"><input name="approved" type="checkbox" value="1"<?= $item['approved'] ? ' checked' : '' ?>>Approved</label>
                        <label class="co-settings-summary d-flex align-items-center gap-2"><input name="active" type="checkbox" value="1"<?= $item['active'] ? ' checked' : '' ?>>Active</label>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" name="action" value="edit">Save</button>
                            <button class="btn btn-outline-danger" name="action" value="delete" formnovalidate<?= $item['campaigns'] ? ' disabled' : '' ?>
                                onclick="return confirm('Permanently delete this unused media file?');">Delete Unused File</button>
                        </div>
                        <?php if ($item['campaigns']): ?><p class="small text-muted mb-0">Remove the saved scene assignments before deleting this asset.</p><?php endif; ?>
                    </form>
                </details>
            </div>
        </div>
    </article>
<?php endforeach; ?>
</div>
<?php if ($page > 1 || $results['more']): ?>
<nav class="d-flex flex-wrap justify-content-between gap-2 mt-3" aria-label="Media library pages">
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?<?= e(http_build_query($filters + ['page' => $page - 1])) ?>">Previous Page</a><?php endif; ?>
    <?php if ($results['more']): ?><a class="btn btn-outline-secondary ms-auto" href="?<?= e(http_build_query($filters + ['page' => $page + 1])) ?>">Next Page</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
