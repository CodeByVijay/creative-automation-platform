<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
/**
 * CreativeOps Studio — Desktop Collapsible Sidebar
 * Full-height fixed shell with fixed brand, scrollable nav, and anchored account footer.
 */
?>
<aside class="co-sidebar d-none d-lg-flex flex-column" id="coSidebar" aria-label="Primary Navigation">
    <div class="co-sidebar-brand flex-shrink-0">
        <a href="<?= e(app_url('dashboard.php')) ?>" class="d-flex align-items-center gap-2 text-decoration-none min-width-0">
            <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="CreativeOps Studio" class="co-brand-logo" width="34" height="34">
            <div class="co-brand-text min-width-0">
                <div class="co-brand-name text-truncate">CreativeOps</div>
                <div class="co-brand-sub text-truncate">Studio</div>
            </div>
        </a>
    </div>

    <nav class="co-sidebar-nav flex-grow-1" aria-label="Workspace Navigation">
        <div class="co-nav-group">
            <div class="co-nav-label">Workspace</div>
            <a href="<?= e(app_url('dashboard.php')) ?>" class="co-nav-link <?= is_active_nav('dashboard', $activePage) ?>" data-co-tooltip="Dashboard">
                <i class="bi bi-grid-1x2"></i><span>Dashboard</span>
            </a>
            <a href="<?= e(app_url('videos/create.php')) ?>" class="co-nav-link <?= is_active_nav('videos_create', $activePage) ?>" data-co-tooltip="Create Video">
                <i class="bi bi-film"></i><span>Create Video</span>
            </a>
            <a href="<?= e(app_url('videos/index.php')) ?>" class="co-nav-link <?= is_active_nav('videos_index', $activePage) ?>" data-co-tooltip="Video Projects">
                <i class="bi bi-collection-play"></i><span>Video Projects</span>
            </a>
            <a href="<?= e(app_url('rendering/queue.php')) ?>" class="co-nav-link <?= is_active_nav('render_queue', $activePage) ?>" data-co-tooltip="Render Queue">
                <i class="bi bi-cpu"></i><span>Render Queue</span>
            </a>
        </div>

        <div class="co-nav-group">
            <div class="co-nav-label">Libraries</div>
            <a href="<?= e(app_url('libraries/products.php')) ?>" class="co-nav-link <?= is_active_nav('lib_products', $activePage) ?>" data-co-tooltip="Product Library">
                <i class="bi bi-box-seam"></i><span>Product Library</span>
            </a>
            <a href="<?= e(app_url('libraries/media.php')) ?>" class="co-nav-link <?= is_active_nav('lib_media', $activePage) ?>" data-co-tooltip="Media Library">
                <i class="bi bi-images"></i><span>Media Library</span>
            </a>
            <a href="<?= e(app_url('libraries/voices.php')) ?>" class="co-nav-link <?= is_active_nav('lib_voices', $activePage) ?>" data-co-tooltip="Voice Library">
                <i class="bi bi-mic"></i><span>Voice Library</span>
            </a>
            <a href="<?= e(app_url('libraries/music.php')) ?>" class="co-nav-link <?= is_active_nav('lib_music', $activePage) ?>" data-co-tooltip="Music Library">
                <i class="bi bi-music-note-beamed"></i><span>Music Library</span>
            </a>
            <a href="<?= e(app_url('libraries/scripts.php')) ?>" class="co-nav-link <?= is_active_nav('lib_scripts', $activePage) ?>" data-co-tooltip="Script Library">
                <i class="bi bi-file-earmark-text"></i><span>Script Library</span>
            </a>
        </div>

        <div class="co-nav-group mb-0">
            <div class="co-nav-label">Administration</div>
            <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="co-nav-link <?= is_active_nav('set_api', $activePage) ?>" data-co-tooltip="API Configuration">
                <i class="bi bi-plug"></i><span>API Configuration</span>
            </a>
            <a href="<?= e(app_url('settings/ai_models.php')) ?>" class="co-nav-link <?= is_active_nav('set_models', $activePage) ?>" data-co-tooltip="AI Models">
                <i class="bi bi-stars"></i><span>AI Models</span>
            </a>
            <a href="<?= e(app_url('settings/api_usage.php')) ?>" class="co-nav-link <?= is_active_nav('set_usage', $activePage) ?>" data-co-tooltip="API Usage &amp; Costs">
                <i class="bi bi-graph-up-arrow"></i><span>API Usage &amp; Costs</span>
            </a>
            <a href="<?= e(app_url('settings/brand.php')) ?>" class="co-nav-link <?= is_active_nav('set_brand', $activePage) ?>" data-co-tooltip="Brand Settings">
                <i class="bi bi-palette"></i><span>Brand Settings</span>
            </a>
            <a href="<?= e(app_url('settings/product_source.php')) ?>" class="co-nav-link <?= is_active_nav('set_product', $activePage) ?>" data-co-tooltip="Product Source"><i class="bi bi-database-lock"></i><span>Product Source</span></a>
            <a href="<?= e(app_url('settings/prompt_templates.php')) ?>" class="co-nav-link <?= is_active_nav('set_prompts', $activePage) ?>" data-co-tooltip="Prompt Templates"><i class="bi bi-card-text"></i><span>Prompt Templates</span></a>
            <a href="<?= e(app_url('settings/general.php')) ?>" class="co-nav-link <?= is_active_nav('set_general', $activePage) ?>" data-co-tooltip="General Settings">
                <i class="bi bi-sliders"></i><span>General Settings</span>
            </a>
            <a href="<?= e(app_url('settings/render.php')) ?>" class="co-nav-link <?= is_active_nav('set_render', $activePage) ?>" data-co-tooltip="Render Settings">
                <i class="bi bi-gear-wide-connected"></i><span>Render Settings</span>
            </a>
        </div>
    </nav>

    <!-- Anchored Account Footer -->
    <div class="co-sidebar-footer flex-shrink-0">
        <a href="<?= e(app_url('profile.php')) ?>" class="co-nav-link <?= is_active_nav('profile', $activePage) ?>" data-co-tooltip="My Profile">
            <i class="bi bi-person-circle"></i><span>My Profile</span>
        </a>
        <form method="post" action="<?= e(app_url('logout.php')) ?>" class="m-0">
            <?php csrf_field(); ?>
            <button type="submit" class="btn co-nav-link w-100 text-start text-danger-soft" data-co-tooltip="Logout">
                <i class="bi bi-box-arrow-right"></i><span>Logout</span>
            </button>
        </form>
    </div>
</aside>
