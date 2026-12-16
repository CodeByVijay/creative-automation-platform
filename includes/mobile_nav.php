<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
/**
 * CreativeOps Studio — Mobile Header, Offcanvas Drawer & Sticky Bottom Navigation
 */
$isLibraryPage = in_array($activePage, ['lib_products', 'lib_media', 'lib_voices', 'lib_music', 'lib_scripts'], true);
$isMorePage = in_array($activePage, ['render_queue', 'set_api', 'set_models', 'set_usage', 'set_brand', 'set_product', 'set_prompts', 'set_general', 'set_render', 'profile'], true);
?>
<!-- Mobile Top Header (< 992px) -->
<header class="co-mobile-header d-lg-none d-flex align-items-center justify-content-between">
    <div class="d-flex align-items-center gap-2 min-width-0">
        <button class="btn btn-icon" type="button" data-bs-toggle="offcanvas" data-bs-target="#coMobileDrawer" aria-controls="coMobileDrawer" aria-label="Open navigation menu">
            <i class="bi bi-list fs-4"></i>
        </button>
        <a href="<?= e(app_url('dashboard.php')) ?>" class="d-flex align-items-center gap-2 text-decoration-none min-width-0">
            <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="CreativeOps Studio" width="30" height="30">
            <span class="fw-bold text-dark text-truncate" style="font-size: 0.95rem;"><?= e($pageTitle) ?></span>
        </a>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-primary btn-sm co-btn-mobile-create" aria-label="Create Video">
            <i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline ms-1">Create</span>
        </a>
    </div>
</header>

<!-- Mobile Offcanvas Drawer -->
<div class="offcanvas offcanvas-start co-offcanvas" tabindex="-1" id="coMobileDrawer" aria-labelledby="coMobileDrawerLabel">
    <div class="offcanvas-header border-bottom">
        <div class="d-flex align-items-center gap-2">
            <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="CreativeOps Studio" width="32" height="32">
            <div>
                <h2 class="offcanvas-title h6 fw-bold mb-0" id="coMobileDrawerLabel">CreativeOps Studio</h2>
                <small class="text-muted" style="font-size: 0.72rem;">AI Creative Automation</small>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-3">
        <div class="co-nav-group">
            <div class="co-nav-label">Workspace</div>
            <a href="<?= e(app_url('dashboard.php')) ?>" class="co-nav-link <?= is_active_nav('dashboard', $activePage) ?>"><i class="bi bi-grid-1x2"></i><span>Dashboard</span></a>
            <a href="<?= e(app_url('videos/create.php')) ?>" class="co-nav-link <?= is_active_nav('videos_create', $activePage) ?>"><i class="bi bi-film"></i><span>Create Video</span></a>
            <a href="<?= e(app_url('videos/index.php')) ?>" class="co-nav-link <?= is_active_nav('videos_index', $activePage) ?>"><i class="bi bi-collection-play"></i><span>Video Projects</span></a>
            <a href="<?= e(app_url('rendering/queue.php')) ?>" class="co-nav-link <?= is_active_nav('render_queue', $activePage) ?>"><i class="bi bi-cpu"></i><span>Render Queue</span></a>
        </div>

        <div class="co-nav-group">
            <div class="co-nav-label">Libraries</div>
            <a href="<?= e(app_url('libraries/products.php')) ?>" class="co-nav-link <?= is_active_nav('lib_products', $activePage) ?>"><i class="bi bi-box-seam"></i><span>Product Library</span></a>
            <a href="<?= e(app_url('libraries/media.php')) ?>" class="co-nav-link <?= is_active_nav('lib_media', $activePage) ?>"><i class="bi bi-images"></i><span>Media Library</span></a>
            <a href="<?= e(app_url('libraries/voices.php')) ?>" class="co-nav-link <?= is_active_nav('lib_voices', $activePage) ?>"><i class="bi bi-mic"></i><span>Voice Library</span></a>
            <a href="<?= e(app_url('libraries/music.php')) ?>" class="co-nav-link <?= is_active_nav('lib_music', $activePage) ?>"><i class="bi bi-music-note-beamed"></i><span>Music Library</span></a>
            <a href="<?= e(app_url('libraries/scripts.php')) ?>" class="co-nav-link <?= is_active_nav('lib_scripts', $activePage) ?>"><i class="bi bi-file-earmark-text"></i><span>Script Library</span></a>
        </div>

        <div class="co-nav-group">
            <div class="co-nav-label">Administration</div>
            <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="co-nav-link <?= is_active_nav('set_api', $activePage) ?>"><i class="bi bi-plug"></i><span>API Configuration</span></a>
            <a href="<?= e(app_url('settings/ai_models.php')) ?>" class="co-nav-link <?= is_active_nav('set_models', $activePage) ?>"><i class="bi bi-stars"></i><span>AI Models</span></a>
            <a href="<?= e(app_url('settings/api_usage.php')) ?>" class="co-nav-link <?= is_active_nav('set_usage', $activePage) ?>"><i class="bi bi-graph-up-arrow"></i><span>API Usage &amp; Costs</span></a>
            <a href="<?= e(app_url('settings/brand.php')) ?>" class="co-nav-link <?= is_active_nav('set_brand', $activePage) ?>"><i class="bi bi-palette"></i><span>Brand Settings</span></a>
            <a href="<?= e(app_url('settings/product_source.php')) ?>" class="co-nav-link <?= is_active_nav('set_product', $activePage) ?>"><i class="bi bi-database-lock"></i><span>Product Source</span></a>
            <a href="<?= e(app_url('settings/prompt_templates.php')) ?>" class="co-nav-link <?= is_active_nav('set_prompts', $activePage) ?>"><i class="bi bi-card-text"></i><span>Prompt Templates</span></a>
            <a href="<?= e(app_url('settings/general.php')) ?>" class="co-nav-link <?= is_active_nav('set_general', $activePage) ?>"><i class="bi bi-sliders"></i><span>General Settings</span></a>
            <a href="<?= e(app_url('settings/render.php')) ?>" class="co-nav-link <?= is_active_nav('set_render', $activePage) ?>"><i class="bi bi-gear-wide-connected"></i><span>Render Settings</span></a>
        </div>

        <div class="co-nav-group mb-0">
            <div class="co-nav-label">Account</div>
            <a href="<?= e(app_url('profile.php')) ?>" class="co-nav-link <?= is_active_nav('profile', $activePage) ?>"><i class="bi bi-person-circle"></i><span>My Profile</span></a>
            <form method="post" action="<?= e(app_url('logout.php')) ?>" class="m-0">
                <?php csrf_field(); ?>
                <button type="submit" class="btn co-nav-link w-100 text-start text-danger">
                    <i class="bi bi-box-arrow-right"></i><span>Logout</span>
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Mobile Bottom Navigation (< 992px) -->
<nav class="co-bottom-nav d-lg-none" aria-label="Mobile Quick Navigation">
    <a href="<?= e(app_url('dashboard.php')) ?>" class="co-bottom-item <?= is_active_nav('dashboard', $activePage) ?>">
        <i class="bi bi-grid-1x2"></i>
        <span>Dashboard</span>
    </a>
    <a href="<?= e(app_url('videos/create.php')) ?>" class="co-bottom-item <?= is_active_nav('videos_create', $activePage) ?>">
        <i class="bi bi-plus-circle-fill co-bottom-create-icon"></i>
        <span>Create</span>
    </a>
    <a href="<?= e(app_url('videos/index.php')) ?>" class="co-bottom-item <?= is_active_nav('videos_index', $activePage) ?>">
        <i class="bi bi-collection-play"></i>
        <span>Projects</span>
    </a>
    <a href="<?= e(app_url('libraries/products.php')) ?>" class="co-bottom-item <?= $isLibraryPage ? 'active' : '' ?>">
        <i class="bi bi-folder2-open"></i>
        <span>Libraries</span>
    </a>
    <button type="button" class="co-bottom-item border-0 bg-transparent <?= $isMorePage ? 'active' : '' ?>" data-bs-toggle="offcanvas" data-bs-target="#coMobileDrawer" aria-controls="coMobileDrawer">
        <i class="bi bi-three-dots"></i>
        <span>More</span>
    </button>
</nav>
