<?php
require_once __DIR__ . '/../includes/settings.php';
require_admin();
if (isset($_GET['add']) || isset($_GET['edit'])) {
    $id = record_id();
    redirect_to('settings/ai_model.php' . ($id ? '?edit=' . $id : ''));
}
$db = main_database();
$list = $db->prepare('SELECT c.id, c.name, c.model_code, c.active, p.name AS provider_name
    FROM ai_models c INNER JOIN api_providers p ON p.id = c.provider_id ORDER BY c.name, c.id');
$list->execute();
$records = $list->fetchAll(PDO::FETCH_ASSOC);
$importResult = $_SESSION['model_import_result'] ?? null;
unset($_SESSION['model_import_result']);
$pageTitle = 'AI Models';
$pageSubtitle = 'Manage script models and token pricing';
$activePage = 'set_models';
include __DIR__ . '/../includes/header.php';
?>
<?php if ($importResult): ?>
    <div class="alert alert-<?= $importResult['failed'] ? 'warning' : 'success' ?> small" role="status">
        <?= (int) $importResult['saved'] ?> imported, <?= (int) $importResult['skipped'] ?> skipped (already configured), <?= (int) $importResult['failed'] ?> failed.
    </div>
<?php endif; ?>
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="btn btn-outline-secondary align-content-center">API Configuration</a>
    <a href="<?= e(app_url('settings/ai_model.php')) ?>" class="btn btn-primary co-btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Model</a>
</div>
<div class="alert alert-light border small mb-3">
    <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1 text-primary" aria-hidden="true"></i>How AI Models &amp; Token Pricing Work</div>
    <p class="mb-0">Models generate your video scripts and storyboards. Pricing is set in <strong>INR per 1M tokens</strong> (1M tokens &approx; 750,000 words; a 35-second video script typically uses ~1,000&ndash;2,000 tokens). Click <strong>Add Model</strong>, pick your script provider, and use <strong>Fetch Models</strong> to import supported models without typing IDs manually.</p>
</div>
<div class="co-card mb-4">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Configured Models (<?= count($records) ?>)</h2></div>
    <div class="co-card-body">
        <?php if (!$records): ?><p class="small text-muted mb-0">No models configured yet.</p><?php endif; ?>
        <?php foreach ($records as $row): ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-bottom">
                <div class="text-break"><div class="fw-semibold"><?= e($row['name']) ?></div><div class="small text-muted"><?= e($row['provider_name'] . ' · ' . $row['model_code']) ?></div></div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="co-badge <?= $row['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                    <a class="btn align-content-center btn-outline-secondary" href="<?= e(app_url('settings/ai_model.php?edit=' . $row['id'])) ?>">Edit</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
