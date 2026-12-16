<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
/**
 * CreativeOps Studio — Shared Page Header
 */
require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? APP_NAME;
$activePage = $activePage ?? '';
$pageSubtitle = $pageSubtitle ?? '';
$isAuthPage = $isAuthPage ?? false;
if (!$isAuthPage) {
    $admin = require_admin();
}
$fullTitle = $pageTitle === APP_NAME ? APP_NAME : $pageTitle . ' — ' . APP_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0B1120">
    <title><?= e($fullTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset_url('images/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('vendor/select2/css/select2.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
</head>
<body class="<?= $isAuthPage ? 'co-auth-body' : 'co-app-body' ?>">
<?php if (!$isAuthPage): ?>
<div class="co-shell" id="coShell">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="co-main-wrapper">
        <?php include __DIR__ . '/mobile_nav.php'; ?>
        <header class="co-topbar d-none d-lg-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3 min-width-0">
                <button type="button" class="btn btn-icon co-sidebar-toggle" id="coSidebarToggle" aria-label="Toggle navigation sidebar" title="Toggle sidebar">
                    <i class="bi bi-layout-sidebar"></i>
                </button>
                <div class="min-width-0">
                    <h1 class="co-page-title mb-0 text-truncate"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="co-page-subtitle mb-0 text-truncate"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-primary btn-sm co-btn-primary">
                    <i class="bi bi-stars me-1"></i>Create AI Video
                </a>
                <a href="<?= e(app_url('profile.php')) ?>" class="co-avatar-btn" title="My Profile" aria-label="My Profile">
                    <span><?= e(admin_initial($admin)) ?></span>
                </a>
            </div>
        </header>
        <div class="co-main-scroll" id="coMainScroll">
            <main class="co-main-content flex-grow-1">
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show py-2 small d-flex align-items-center gap-2" role="status">
                        <i class="bi bi-check-circle-fill flex-shrink-0" aria-hidden="true"></i>
                        <span class="flex-grow-1"><?= e($_SESSION['success']) ?></span>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
<?php endif; ?>
