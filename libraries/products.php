<?php
require_once __DIR__ . '/../config/product_database.php';
require_admin();
$db = main_database();
$source = product_source($db);
$products = [];
$unavailable = false;
if (!empty($source['active'])) {
    try {
        $products = product_catalog($source);
    } catch (Throwable $error) {
        $unavailable = true;
        error_log('CreativeOps product catalog unavailable.');
    }
}
$pageTitle = 'Product Library';
$pageSubtitle = 'Read-only product catalog';
$activePage = 'lib_products';
include __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-light border small d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div><i class="bi bi-database-lock text-primary me-1"></i><strong>Read-Only Catalog</strong></div>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/product_source.php')) ?>">Product Source Settings</a>
</div>
<?php if ($unavailable || !$products): ?>
    <div class="co-card"><div class="co-card-body">
        <?php
        if (empty($source['active'])) {
            render_empty_state('bi-box-seam', 'Catalog disconnected', 'Connect and map your product source to view catalog entries.', 'Configure Source', app_url('settings/product_source.php'));
        } elseif ($unavailable) {
            render_empty_state('bi-database-exclamation', 'Catalog temporarily unavailable', 'Check the product database connection and column mapping.', 'Review Source', app_url('settings/product_source.php'));
        } else {
            render_empty_state('bi-box-seam', 'No products found', 'The connected catalog currently has no entries.');
        }
        ?>
    </div></div>
<?php else: ?>
    <div class="co-card">
        <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Catalog Products</h2><span class="small text-muted">Up to 50 entries</span></div>
        <div class="co-card-body">
            <div class="row g-3">
                <?php foreach ($products as $product): ?>
                    <div class="col-12 col-sm-6 col-xl-4">
                        <div class="border rounded-3 p-3 h-100 text-break">
                            <h3 class="h6 fw-bold mb-1"><?= e((string) $product['name']) ?></h3>
                            <?php if (isset($product['category'])): ?><p class="small text-muted mb-1"><?= e((string) $product['category']) ?></p><?php endif; ?>
                            <?php if (isset($product['description'])): ?><p class="small mb-2"><?= e((string) $product['description']) ?></p><?php endif; ?>
                            <?php foreach (['sku' => 'SKU', 'price' => 'Price', 'weight' => 'Weight', 'quantity' => 'Quantity', 'availability' => 'Availability', 'status' => 'Status'] as $key => $label): ?>
                                <?php if (isset($product[$key]) && $product[$key] !== ''): ?><div class="small"><strong><?= e($label) ?></strong> <?= e((string) $product[$key]) ?></div><?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (!empty($product['variants'])): ?>
                                <div class="small text-muted mt-1"><?= count($product['variants']) ?> variant(s)</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
