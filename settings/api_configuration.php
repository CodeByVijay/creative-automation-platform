<?php
require_once __DIR__ . '/../includes/settings.php';
require_admin();
if (isset($_GET['add']) || isset($_GET['edit'])) {
    $id = record_id();
    redirect_to('settings/api_provider.php' . ($id ? '?edit=' . $id : ''));
}
$db = main_database();
$services = ['script' => 'Scripts & Storyboards', 'tts' => 'Text-to-Speech', 'stock' => 'Stock Media'];
$query = $db->prepare('SELECT id, name, service_type, base_url, active, api_key IS NOT NULL AS has_key FROM api_providers ORDER BY id');
$query->execute();
$providers = $query->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'API Configuration';
$pageSubtitle = 'Configure providers for AI scripts, voiceovers, and stock media';
$activePage = 'set_api';
include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(app_url('settings/ai_models.php')) ?>" class="btn btn-outline-secondary align-content-center"><i class="bi bi-stars me-1" aria-hidden="true"></i>AI Models</a>
        <a href="<?= e(app_url('libraries/voices.php')) ?>" class="btn btn-outline-secondary align-content-center"><i class="bi bi-mic me-1" aria-hidden="true"></i>Voice Library</a>
    </div>
    <a href="<?= e(app_url('settings/api_provider.php')) ?>" class="btn btn-primary co-btn-primary align-content-center"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Provider</a>
</div>

<div class="alert alert-light border small mb-4">
    <div class="fw-semibold mb-1"><i class="bi bi-signpost-split me-1 text-primary" aria-hidden="true"></i>Quick Setup Guide for New Administrators</div>
    <ol class="mb-0 ps-3">
        <li><strong>Script Provider:</strong> Click <em>Add Provider</em>, choose <strong>Auvryn Claude</strong> (or another OpenAI-compatible provider), paste your API key, save, and then add models in <a href="<?= e(app_url('settings/ai_models.php')) ?>">AI Models</a>.</li>
        <li><strong>Voice Provider:</strong> Add <strong>Sarvam AI</strong> with your subscription key, then add speakers in <a href="<?= e(app_url('libraries/voices.php')) ?>">Voice Library</a>.</li>
        <li><strong>Stock Media (Optional):</strong> Add <strong>Pixabay</strong> with a free API key to search stock images and videos.</li>
    </ol>
</div>

<div class="co-card mb-4">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">Configured Providers (<?= count($providers) ?>)</h2>
    </div>
    <div class="co-card-body">
        <?php if (!$providers): ?>
            <?php render_empty_state('bi-plug', 'No providers configured yet', 'Add Auvryn Claude, Sarvam AI, Pixabay, or any compatible HTTPS provider.'); ?>
        <?php else: ?>
            <?php foreach ($providers as $row): ?>
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between border-bottom py-2">
                    <div class="text-break">
                        <div class="fw-semibold"><?= e($row['name']) ?></div>
                        <div class="small text-muted">
                            <?= e($services[$row['service_type']]) ?>
                            <?php if ($row['base_url'] !== ''): ?> &middot; <?= e(parse_url($row['base_url'], PHP_URL_HOST) ?: '') ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="co-badge <?= $row['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                        <?php if ($row['has_key']): ?><span class="co-badge co-badge-indigo" title="API key saved encrypted"><i class="bi bi-key" aria-hidden="true"></i>Saved</span><?php endif; ?>
                        <a class="btn align-content-center btn-outline-secondary" href="<?= e(app_url('settings/api_provider.php?edit=' . $row['id'])) ?>">Configure</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
