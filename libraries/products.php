<?php
require_once __DIR__ . '/../config/product_database.php';
require_admin();
$db = main_database();
$source = product_source($db);
$products = [];
$totalProducts = 0;
$perPage = 24;
$page = max(1, (int) ($_GET['page'] ?? 1));
$totalPages = 1;
$unavailable = false;

if (!empty($source['active'])) {
    try {
        $totalProducts = product_catalog_count($source);
        $totalPages = max(1, (int) ceil($totalProducts / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $products = product_catalog($source, $perPage, null, [], $offset);
    } catch (Throwable $error) {
        $unavailable = true;
        error_log('CreativeOps product catalog unavailable.');
    }
}

$categories = [];
foreach ($products as $p) {
    $rawCat = trim((string) ($p['category'] ?? ''));
    if ($rawCat !== '') {
        foreach (explode(',', $rawCat) as $part) {
            $c = trim($part);
            if ($c !== '' && !in_array($c, $categories, true)) {
                $categories[] = $c;
            }
        }
    }
}
sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

$formatPrice = static function ($value): string {
    $raw = trim((string) ($value ?? ''));
    if ($raw === '') {
        return '—';
    }
    if (is_numeric($raw)) {
        return '₹' . number_format((float) $raw, 2);
    }
    return $raw;
};

$formatStatus = static function ($value): string {
    $raw = trim((string) ($value ?? ''));
    if ($raw === '') {
        return '—';
    }
    $norm = strtolower($raw);
    $map = [
        '1' => 'Active',
        'true' => 'Active',
        'active' => 'Active',
        'published' => 'Published',
        'enabled' => 'Enabled',
        '0' => 'Inactive',
        'false' => 'Inactive',
        'inactive' => 'Inactive',
        'draft' => 'Draft',
        'archived' => 'Archived',
        'disabled' => 'Disabled',
        'in_stock' => 'In Stock',
        'instock' => 'In Stock',
        'out_of_stock' => 'Out of Stock',
        'outofstock' => 'Out of Stock',
        'low_stock' => 'Low Stock',
        'preorder' => 'Pre-Order',
        'available' => 'Available',
        'unavailable' => 'Unavailable',
    ];
    return $map[$norm] ?? ucwords(str_replace('_', ' ', $raw));
};

$shortDescription = static function (string $text, int $limit = 95): string {
    $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $limit) {
        return $clean;
    }
    return rtrim(mb_substr($clean, 0, $limit - 1, 'UTF-8')) . '…';
};

$pageTitle = 'Product Library';
$pageSubtitle = 'Read-only product catalog';
$activePage = 'lib_products';
include __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-light border small d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div><i class="bi bi-database-lock text-primary me-1" aria-hidden="true"></i><strong>Read-Only Catalog</strong></div>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/product_source.php')) ?>">Product Source Settings</a>
</div>
<?php if ($unavailable || (!$products && $totalProducts === 0)): ?>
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
    <div class="co-card mb-4">
        <div class="co-card-body">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-md-7">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                        <input type="search" id="productSearchInput" class="form-control" placeholder="Search products on this page by name, SKU, or description..." aria-label="Search products">
                    </div>
                </div>
                <div class="col-12 col-md-5">
                    <select id="productCategoryFilter" class="form-select" data-select2="true" aria-label="Filter by category">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="co-card">
        <div class="co-card-header flex-wrap gap-2">
            <h2 class="h6 fw-bold mb-0">Catalog Products (<span id="visibleProductCount"><?= count($products) ?></span> of <?= $totalProducts ?>)</h2>
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
        </div>
        <div class="co-card-body">
            <div class="co-product-grid" id="productCatalogGrid">
                <?php foreach ($products as $product): ?>
                    <?php
                    $gallery = $product['gallery'] ?? [];
                    $primaryImage = (string) ($product['image'] ?? ($gallery[0]['url'] ?? ''));
                    $imageCount = count($gallery) ?: ($primaryImage !== '' ? 1 : 0);
                    $variantCount = !empty($product['variants']) ? count($product['variants']) : 0;
                    $fullDesc = trim((string) ($product['description'] ?? ''));
                    $shortDesc = $shortDescription($fullDesc);
                    $catText = trim((string) ($product['category'] ?? ''));
                    $priceText = $formatPrice($product['price'] ?? '');
                    $availText = $formatStatus($product['availability'] ?? '');
                    $statusText = $formatStatus($product['status'] ?? '');
                    $searchBlob = strtolower(trim(($product['name'] ?? '') . ' ' . ($product['sku'] ?? '') . ' ' . $catText . ' ' . $fullDesc));

                    $formattedVariants = [];
                    foreach (($product['variants'] ?? []) as $v) {
                        $formattedVariants[] = [
                            'name' => trim((string) ($v['name'] ?? '')) ?: '—',
                            'sku' => trim((string) ($v['sku'] ?? '')) ?: '—',
                            'price' => $formatPrice($v['price'] ?? ''),
                            'weight' => trim((string) ($v['weight'] ?? '')) ?: '—',
                            'min_order_qty' => trim((string) ($v['quantity'] ?? '')) !== '' ? (string) $v['quantity'] : '—',
                            'available_stock' => $formatStatus($v['availability'] ?? ''),
                            'status' => $formatStatus($v['status'] ?? ''),
                        ];
                    }

                    $productPayload = [
                        'name' => (string) ($product['name'] ?? ''),
                        'category' => $catText,
                        'sku' => trim((string) ($product['sku'] ?? '')),
                        'price' => $priceText,
                        'weight' => trim((string) ($product['weight'] ?? '')),
                        'min_order_qty' => trim((string) ($product['quantity'] ?? '')),
                        'availability' => $availText,
                        'status' => $statusText,
                        'description' => $fullDesc,
                        'image' => $primaryImage,
                        'gallery' => $gallery,
                        'variants' => $formattedVariants,
                        'attributes' => $product['attributes'] ?? [],
                    ];
                    ?>
                    <div class="co-product-col"
                        data-search="<?= e($searchBlob) ?>"
                        data-category="<?= e(strtolower($catText)) ?>">
                        <div class="co-product-card">
                            <div class="co-product-media">
                                <?php if ($primaryImage !== ''): ?>
                                    <button type="button" class="co-product-img-btn"
                                        data-preview-url="<?= e($primaryImage) ?>"
                                        data-preview-title="<?= e((string) $product['name']) ?>"
                                        aria-label="Preview image for <?= e((string) $product['name']) ?>">
                                        <img src="<?= e($primaryImage) ?>"
                                            alt="<?= e((string) ($gallery[0]['alt'] ?: $product['name'])) ?>"
                                            class="co-product-card-img"
                                            loading="lazy">
                                    </button>
                                <?php endif; ?>
                                <div class="d-flex flex-column align-items-center justify-content-center text-muted co-product-img-fallback<?= $primaryImage !== '' ? ' d-none' : '' ?>">
                                    <i class="bi bi-image fs-3 mb-1" aria-hidden="true"></i>
                                    <span style="font-size: 0.72rem;">No image</span>
                                </div>
                                <div class="co-product-badges">
                                    <span class="badge text-bg-dark bg-opacity-75" style="font-size: 0.7rem;">
                                        <i class="bi bi-images me-1" aria-hidden="true"></i><?= $imageCount ?>
                                    </span>
                                    <?php if ($variantCount > 0): ?>
                                        <span class="badge text-bg-primary" style="font-size: 0.7rem;">
                                            <?= $variantCount ?> var
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="co-product-card-body text-break">
                                <h3 class="co-product-title" title="<?= e((string) $product['name']) ?>"><?= e((string) $product['name']) ?></h3>
                                <?php if ($catText !== ''): ?>
                                    <div class="text-muted text-truncate mb-1" style="font-size: 0.74rem;"><?= e($catText) ?></div>
                                <?php endif; ?>
                                <?php if ($shortDesc !== ''): ?>
                                    <p class="co-product-desc"><?= e($shortDesc) ?></p>
                                <?php endif; ?>
                                <div class="mt-auto pt-1">
                                    <?php if ($priceText !== '—' || $availText !== '—'): ?>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-1 mb-2" style="font-size: 0.78rem;">
                                            <?php if ($priceText !== '—'): ?>
                                                <span class="fw-bold text-dark"><?= e($priceText) ?></span>
                                            <?php endif; ?>
                                            <?php if ($availText !== '—'): ?>
                                                <span class="text-muted"><?= e($availText) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <button type="button"
                                        class="btn btn-outline-primary btn-sm w-100 co-view-product-btn"
                                        data-product="<?= e(json_encode($productPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>View Details
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div id="productFilterEmpty" class="text-center py-4 text-muted small d-none">
                <i class="bi bi-search fs-4 d-block mb-2" aria-hidden="true"></i>
                No products on this page match your search or category filter.
            </div>
            <?php if ($totalPages > 1): ?>
                <nav class="mt-4 d-flex justify-content-center" aria-label="Product catalog pagination">
                    <ul class="pagination pagination-sm flex-wrap mb-0">
                        <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                            <a class="page-link" href="<?= e(app_url('libraries/products.php?page=' . max(1, $page - 1))) ?>">Previous</a>
                        </li>
                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        for ($pNum = $startPage; $pNum <= $endPage; $pNum++):
                        ?>
                            <li class="page-item<?= $pNum === $page ? ' active' : '' ?>">
                                <a class="page-link" href="<?= e(app_url('libraries/products.php?page=' . $pNum)) ?>"><?= $pNum ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                            <a class="page-link" href="<?= e(app_url('libraries/products.php?page=' . min($totalPages, $page + 1))) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>

    <!-- Product Details Modal -->
    <div class="modal fade" id="productDetailModal" tabindex="-1" aria-labelledby="productDetailTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="min-width-0">
                        <h3 class="modal-title h6 fw-bold mb-0 text-truncate" id="productDetailTitle">Product Details</h3>
                        <small class="text-muted text-truncate d-block" id="productDetailCategory"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-5">
                            <div class="co-product-detail-media mb-2">
                                <img id="detailMainImage" src="" alt="" class="co-product-card-img d-none" style="cursor: zoom-in;">
                                <div id="detailImageFallback" class="d-flex flex-column align-items-center justify-content-center text-muted">
                                    <i class="bi bi-image fs-1 mb-1" aria-hidden="true"></i>
                                    <span class="small">No image available</span>
                                </div>
                            </div>
                            <div id="detailGalleryThumbs" class="d-flex flex-wrap gap-2"></div>
                        </div>
                        <div class="col-12 col-md-7 text-break">
                            <div id="detailMetaList" class="row g-2 small mb-3"></div>
                            <h4 class="small fw-bold text-uppercase text-muted mb-1">Description</h4>
                            <div id="detailDescription" class="small mb-3"></div>
                            <div id="detailAttributesSection" class="mb-2 d-none">
                                <h4 class="small fw-bold text-uppercase text-muted mb-2">Attributes</h4>
                                <dl id="detailAttributesList" class="row g-1 small mb-0"></dl>
                            </div>
                        </div>
                    </div>
                    <div id="detailVariantsSection" class="mt-3 pt-3 border-top d-none">
                        <h4 class="small fw-bold text-uppercase text-muted mb-2">Variants</h4>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle small mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Variant Name</th>
                                        <th>SKU</th>
                                        <th>Price</th>
                                        <th>Weight</th>
                                        <th>Min Order Qty</th>
                                        <th>Available Stock</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="detailVariantsBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Lightbox Modal -->
    <div class="modal fade" id="imagePreviewModal" tabindex="-1" aria-labelledby="imagePreviewTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title h6 fw-bold mb-0 text-truncate" id="imagePreviewTitle">Image Preview</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center bg-light p-2">
                    <img id="imagePreviewTarget" src="" alt="" class="img-fluid rounded" style="max-height: 75vh; object-fit: contain;">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        // Move modals to body so they never inherit scroll-container stacking contexts.
        var detailEl = document.getElementById('productDetailModal');
        var previewEl = document.getElementById('imagePreviewModal');
        if (detailEl) document.body.appendChild(detailEl);
        if (previewEl) document.body.appendChild(previewEl);

        var reopenDetailAfterPreview = false;

        // Handle broken image URLs gracefully on cards.
        $(document).on('error', '.co-product-card-img', function () {
            var $btn = $(this).closest('.co-product-img-btn');
            if ($btn.length) {
                $btn.addClass('d-none');
                $btn.siblings('.co-product-img-fallback').removeClass('d-none');
            }
        });

        function applyCatalogFilters() {
            var q = ($('#productSearchInput').val() || '').trim().toLowerCase();
            var cat = ($('#productCategoryFilter').val() || '').trim().toLowerCase();
            var visible = 0;
            $('.co-product-col').each(function () {
                var $col = $(this);
                var search = String($col.attr('data-search') || '');
                var itemCat = String($col.attr('data-category') || '');
                var matchesQuery = !q || search.indexOf(q) !== -1;
                var matchesCat = !cat || itemCat.split(',').some(function (c) { return c.trim() === cat; });
                var show = matchesQuery && matchesCat;
                $col.toggleClass('d-none', !show);
                if (show) {
                    visible++;
                }
            });
            $('#visibleProductCount').text(visible);
            $('#productFilterEmpty').toggleClass('d-none', visible > 0);
        }

        $('#productSearchInput').on('input', applyCatalogFilters);
        $('#productCategoryFilter').on('change', applyCatalogFilters);

        function openImagePreview(url, title, fromDetail) {
            if (!url) return;
            $('#imagePreviewTitle').text(title || 'Image Preview');
            $('#imagePreviewTarget').attr({src: url, alt: title || 'Product image'});
            var detailModal = bootstrap.Modal.getInstance(detailEl);
            if (fromDetail && detailModal && $(detailEl).hasClass('show')) {
                reopenDetailAfterPreview = true;
                $(detailEl).one('hidden.bs.modal', function () {
                    bootstrap.Modal.getOrCreateInstance(previewEl).show();
                });
                detailModal.hide();
            } else {
                reopenDetailAfterPreview = false;
                bootstrap.Modal.getOrCreateInstance(previewEl).show();
            }
        }

        $(previewEl).on('hidden.bs.modal', function () {
            if (reopenDetailAfterPreview) {
                reopenDetailAfterPreview = false;
                bootstrap.Modal.getOrCreateInstance(detailEl).show();
            }
        });

        $(document).on('click', '.co-product-img-btn', function () {
            openImagePreview($(this).attr('data-preview-url'), $(this).attr('data-preview-title'), false);
        });

        function setDetailMainImage(url, alt) {
            var $img = $('#detailMainImage');
            var $fb = $('#detailImageFallback');
            if (!url) {
                $img.addClass('d-none').attr('src', '');
                $fb.removeClass('d-none');
                return;
            }
            $fb.addClass('d-none');
            $img.removeClass('d-none').off('error').on('error', function () {
                $img.addClass('d-none');
                $fb.removeClass('d-none');
            }).attr({src: url, alt: alt || ''});
        }

        $('#detailMainImage').on('click', function () {
            var src = $(this).attr('src');
            if (src) {
                openImagePreview(src, $('#productDetailTitle').text(), true);
            }
        });

        $(detailEl).on('shown.bs.modal', function () {
            $(detailEl).find('.modal-body').scrollTop(0);
        });

        $(document).on('click', '.co-view-product-btn', function () {
            var data = JSON.parse($(this).attr('data-product') || '{}');
            $('#productDetailTitle').text(data.name || 'Product Details');
            $('#productDetailCategory').text(data.category || '');

            // Render paragraphs cleanly.
            var $desc = $('#detailDescription').empty();
            var rawDesc = String(data.description || '').trim();
            if (rawDesc) {
                rawDesc.split(/\r?\n+/).forEach(function (para) {
                    var trimmed = para.trim();
                    if (trimmed) {
                        $('<p>', {class: 'mb-2'}).text(trimmed).appendTo($desc);
                    }
                });
            } else {
                $('<p>', {class: 'text-muted mb-0'}).text('No description provided.').appendTo($desc);
            }

            var $meta = $('#detailMetaList').empty();
            [
                ['Price', data.price],
                ['SKU', data.sku],
                ['Weight', data.weight],
                ['Min Order Qty', data.min_order_qty],
                ['Availability', data.availability],
                ['Status', data.status]
            ].forEach(function (pair) {
                if (pair[1] && pair[1] !== '—') {
                    var $col = $('<div>', {class: 'col-6'});
                    $col.append($('<span class="text-muted d-block" style="font-size:0.75rem;"></span>').text(pair[0]));
                    $col.append($('<span class="fw-semibold"></span>').text(pair[1]));
                    $meta.append($col);
                }
            });

            var gallery = Array.isArray(data.gallery) ? data.gallery : [];
            if (!gallery.length && data.image) {
                gallery = [{url: data.image, alt: data.name || '', is_primary: true}];
            }
            var $thumbs = $('#detailGalleryThumbs').empty();
            setDetailMainImage(gallery[0] ? gallery[0].url : '', gallery[0] ? (gallery[0].alt || data.name) : '');
            gallery.forEach(function (item, idx) {
                var $btn = $('<button>', {
                    type: 'button',
                    class: 'btn border rounded co-product-thumb-btn' + (idx === 0 ? ' border-primary border-2' : ''),
                    title: item.is_primary ? 'Primary image' : 'Gallery image ' + (idx + 1)
                });
                $('<img>', {
                    src: item.url,
                    alt: item.alt || data.name || '',
                    loading: 'lazy'
                }).on('error', function () {
                    $btn.addClass('d-none');
                }).appendTo($btn);
                $btn.on('click', function () {
                    $thumbs.find('button').removeClass('border-primary border-2');
                    $btn.addClass('border-primary border-2');
                    setDetailMainImage(item.url, item.alt || data.name);
                });
                $thumbs.append($btn);
            });

            var attrs = Array.isArray(data.attributes) ? data.attributes : [];
            var $attrWrap = $('#detailAttributesList').empty();
            $('#detailAttributesSection').toggleClass('d-none', attrs.length === 0);
            attrs.forEach(function (attr) {
                $('<dt>', {class: 'col-5 text-muted fw-medium'}).text(attr.name || 'Attribute').appendTo($attrWrap);
                $('<dd>', {class: 'col-7 mb-1'}).text(attr.value || '—').appendTo($attrWrap);
            });

            var variants = Array.isArray(data.variants) ? data.variants : [];
            var $vBody = $('#detailVariantsBody').empty();
            $('#detailVariantsSection').toggleClass('d-none', variants.length === 0);
            variants.forEach(function (v) {
                var $tr = $('<tr>');
                $tr.append($('<td class="fw-medium">').text(v.name || '—'));
                $tr.append($('<td>').text(v.sku || '—'));
                $tr.append($('<td>').text(v.price || '—'));
                $tr.append($('<td>').text(v.weight || '—'));
                $tr.append($('<td>').text(v.min_order_qty || '—'));
                $tr.append($('<td>').text(v.available_stock || '—'));
                $tr.append($('<td>').text(v.status || '—'));
                $vBody.append($tr);
            });

            $(detailEl).find('.modal-body').scrollTop(0);
            bootstrap.Modal.getOrCreateInstance(detailEl).show();
        });
    });
    </script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
