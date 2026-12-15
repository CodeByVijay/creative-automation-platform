<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
/**
 * CreativeOps Studio — Common Helper Functions
 */

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');
    $base = defined('BASE_PATH') ? BASE_PATH : '';
    if ($cleanPath === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return $base . '/' . $cleanPath;
}

function asset_url(string $path): string
{
    return app_url('assets/' . ltrim($path, '/')) . '?v=' . urlencode(APP_VERSION);
}

function is_active_nav(string $key, string $activePage): string
{
    return $key === $activePage ? 'active' : '';
}

/**
 * Render a compact, action-oriented empty state.
 */
function render_empty_state(string $icon, string $title, string $description, string $actionLabel = '', string $actionHref = ''): void
{
    ?>
    <div class="co-empty-state">
        <div class="co-empty-icon">
            <i class="bi <?= e($icon) ?>"></i>
        </div>
        <div class="co-empty-body">
            <h3 class="co-empty-title"><?= e($title) ?></h3>
            <p class="co-empty-desc"><?= e($description) ?></p>
        </div>
        <?php if ($actionLabel !== '' && $actionHref !== ''): ?>
            <?php if (strpos($actionHref, '#') === 0): ?>
                <button type="button" class="btn btn-primary btn-sm co-btn-primary flex-shrink-0" data-bs-toggle="modal" data-bs-target="<?= e($actionHref) ?>">
                    <i class="bi bi-plus-lg me-1"></i><?= e($actionLabel) ?>
                </button>
            <?php else: ?>
                <a href="<?= e($actionHref) ?>" class="btn btn-primary btn-sm co-btn-primary flex-shrink-0">
                    <i class="bi bi-plus-lg me-1"></i><?= e($actionLabel) ?>
                </a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}
