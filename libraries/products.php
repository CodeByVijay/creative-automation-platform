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

// Collect unique categories for the filter dropdown.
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

$shortDescription = static function (string $text, int $limit = 110): string {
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
    <div class="co-card mb-4">
        <div class="co-card-body">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-md-7">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                        <input type="search" id="productSearchInput" class="form-control" placeholder="Search products by name, SKU, or description..." aria-label="Search products">
                    </div>
                </div>
                <div class="col-12 col-md-5">
                    <select id="productCategoryFilter" class="form-select" aria-label="Filter by category">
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
            <h2 class="h6 fw-bold mb-0">Catalog Products (<span id="visibleProductCount"><?= count($products) ?></span>)</h2>
            <span class="small text-muted">Up to 50 entries</span>
        </div>
        <div class="co-card-body">
            <div class="row g-3" id="productCatalogGrid">
                <?php foreach ($products as $idx => $product): ?>
                    <?php
                    $gallery = $product['gallery'] ?? [];
                    $primaryImage = (string) ($product['image'] ?? ($gallery[0]['url'] ?? ''));
                    $imageCount = count($gallery) ?: ($primaryImage !== '' ? 1 : 0);
                    $variantCount = !empty($product['variants']) ? count($product['variants']) : 0;
                    $fullDesc = (string) ($product['description'] ?? '');
                    $shortDesc = $shortDescription($fullDesc);
                    $catText = trim((string) ($product['category'] ?? ''));
                    $searchBlob = strtolower(trim(($product['name'] ?? '') . ' ' . ($product['sku'] ?? '') . ' ' . $catText . ' ' . $fullDesc));
                    $productPayload = [
                        'name' => (string) ($product['name'] ?? ''),
                        'category' => $catText,
                        'sku' => (string) ($product['sku'] ?? ''),
                        'price' => (string) ($product['price'] ?? ''),
                        'weight' => (string) ($product['weight'] ?? ''),
                        'quantity' => (string) ($product['quantity'] ?? ''),
                        'availability' => (string) ($product['availability'] ?? ''),
                        'status' => (string) ($product['status'] ?? ''),
                        'description' => $fullDesc,
                        'image' => $primaryImage,
                        'gallery' => $gallery,
                        'variants' => $product['variants'] ?? [],
                        'attributes' => $product['attributes'] ?? [],
                    ];
                    ?>
                    <div class="col-12 col-sm-6 col-xl-4 co-product-col"
                        data-search="<?= e($searchBlob) ?>"
                        data-category="<?= e(strtolower($catText)) ?>">
                        <div class="border rounded-3 overflow-hidden h-100 d-flex flex-column bg-white">
                            <div class="position-relative bg-light border-bottom ratio ratio-4x3">
                                <?php if ($primaryImage !== ''): ?>
                                    <button type="button" class="btn p-0 border-0 w-100 h-100 co-product-img-btn"
                                        data-preview-url="<?= e($primaryImage) ?>"
                                        data-preview-title="<?= e((string) $product['name']) ?>"
                                        aria-label="Preview image for <?= e((string) $product['name']) ?>">
                                        <img src="<?= e($primaryImage) ?>"
                                            alt="<?= e((string) ($gallery[0]['alt'] ?: $product['name'])) ?>"
                                            class="w-100 h-100 object-fit-cover co-product-card-img"
                                            loading="lazy">
                                    </button>
                                <?php endif; ?>
                                <div class="d-flex flex-column align-items-center justify-content-center text-muted co-product-img-fallback<?= $primaryImage !== '' ? ' d-none' : '' ?>">
                                    <i class="bi bi-image fs-2 mb-1" aria-hidden="true"></i>
                                    <span class="small">No image</span>
                                </div>
                                <div class="position-absolute top-0 end-0 p-2 d-flex gap-1 flex-wrap justify-content-end pe-none">
                                    <span class="badge text-bg-dark bg-opacity-75">
                                        <i class="bi bi-images me-1" aria-hidden="true"></i><?= $imageCount ?>
                                    </span>
                                    <?php if ($variantCount > 0): ?>
                                        <span class="badge text-bg-primary bg-opacity-90">
                                            <?= $variantCount ?> variant<?= $variantCount === 1 ? '' : 's' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="p-3 d-flex flex-column flex-grow-1 text-break">
                                <h3 class="h6 fw-bold mb-1"><?= e((string) $product['name']) ?></h3>
                                <?php if ($catText !== ''): ?>
                                    <p class="small text-muted mb-2"><?= e($catText) ?></p>
                                <?php endif; ?>
                                <?php if ($shortDesc !== ''): ?>
                                    <p class="small text-secondary mb-2"><?= e($shortDesc) ?></p>
                                <?php endif; ?>
                                <div class="small mt-auto mb-3">
                                    <?php foreach (['sku' => 'SKU', 'price' => 'Price', 'weight' => 'Weight', 'availability' => 'Availability'] as $key => $label): ?>
                                        <?php if (isset($product[$key]) && $product[$key] !== ''): ?>
                                            <div><strong><?= e($label) ?>:</strong> <?= e((string) $product[$key]) ?></div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button"
                                    class="btn btn-outline-primary btn-sm w-100 co-view-product-btn"
                                    data-product="<?= e(json_encode($productPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                                    <i class="bi bi-eye me-1" aria-hidden="true"></i>View Details
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div id="productFilterEmpty" class="text-center py-4 text-muted small d-none">
                <i class="bi bi-search fs-4 d-block mb-2" aria-hidden="true"></i>
                No products match your search or category filter.
            </div>
        </div>
    </div>

    <!-- Product Details Modal -->
    <div class="modal fade" id="productDetailModal" tabindex="-1" aria-labelledby="productDetailTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title h6 fw-bold mb-0" id="productDetailTitle">Product Details</h3>
                        <small class="text-muted" id="productDetailCategory"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-5">
                            <div class="border rounded-3 bg-light ratio ratio-1x1 overflow-hidden mb-2 position-relative">
                                <img id="detailMainImage" src="" alt="" class="w-100 h-100 object-fit-contain d-none" style="cursor: zoom-in;">
                                <div id="detailImageFallback" class="d-flex flex-column align-items-center justify-content-center text-muted">
                                    <i class="bi bi-image fs-1 mb-1" aria-hidden="true"></i>
                                    <span class="small">No image available</span>
                                </div>
                            </div>
                            <div id="detailGalleryThumbs" class="d-flex flex-wrap gap-2"></div>
                        </div>
                        <div class="col-12 col-md-7 text-break">
                            <div id="detailMetaList" class="small mb-3"></div>
                            <h4 class="small fw-bold text-uppercase text-muted mb-1">Description</h4>
                            <p id="detailDescription" class="small mb-3"></p>
                            <div id="detailAttributesSection" class="mb-3 d-none">
                                <h4 class="small fw-bold text-uppercase text-muted mb-1">Attributes</h4>
                                <div id="detailAttributesList" class="d-flex flex-wrap gap-1"></div>
                            </div>
                        </div>
                    </div>
                    <div id="detailVariantsSection" class="mt-3 pt-3 border-top d-none">
                        <h4 class="small fw-bold text-uppercase text-muted mb-2">Variants</h4>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle small mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Variant</th>
                                        <th>SKU</th>
                                        <th>Price</th>
                                        <th>Weight</th>
                                        <th>Stock / Status</th>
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
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title h6 fw-bold mb-0 text-truncate" id="imagePreviewTitle">Image Preview</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center bg-light p-2">
                    <img id="imagePreviewTarget" src="" alt="" class="img-fluid rounded" style="max-height: 75vh;">
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        // Handle broken image URLs gracefully on cards.
        $(document).on('error', '.co-product-card-img', function () {
            var $btn = $(this).closest('.co-product-img-btn');
            $btn.addClass('d-none');
            $btn.siblings('.co-product-img-fallback').removeClass('d-none');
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

        function openImagePreview(url, title) {
            if (!url) return;
            $('#imagePreviewTitle').text(title || 'Image Preview');
            $('#imagePreviewTarget').attr({src: url, alt: title || 'Product image'});
            bootstrap.Modal.getOrCreateInstance(document.getElementById('imagePreviewModal')).show();
        }

        $(document).on('click', '.co-product-img-btn', function () {
            openImagePreview($(this).attr('data-preview-url'), $(this).attr('data-preview-title'));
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
                openImagePreview(src, $('#productDetailTitle').text());
            }
        });

        $(document).on('click', '.co-view-product-btn', function () {
            var data = JSON.parse($(this).attr('data-product') || '{}');
            $('#productDetailTitle').text(data.name || 'Product Details');
            $('#productDetailCategory').text(data.category || '');
            $('#detailDescription').text(data.description || 'No description provided.');

            var $meta = $('#detailMetaList').empty();
            [['SKU', data.sku], ['Price', data.price], ['Weight', data.weight], ['Quantity', data.quantity], ['Availability', data.availability], ['Status', data.status]].forEach(function (pair) {
                if (pair[1]) {
                    $('<div>').append($('<strong>').text(pair[0] + ': '), document.createTextNode(pair[1])).appendTo($meta);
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
                    class: 'btn p-0 border rounded overflow-hidden' + (idx === 0 ? ' border-primary border-2' : ''),
                    style: 'width: 56px; height: 56px;',
                    title: item.is_primary ? 'Primary image' : 'Gallery image ' + (idx + 1)
                });
                $('<img>', {
                    src: item.url,
                    alt: item.alt || data.name || '',
                    class: 'w-100 h-100 object-fit-cover',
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
                var txt = (attr.name ? attr.name + ': ' : '') + (attr.value || '');
                $('<span>', {class: 'badge text-bg-light border'}).text(txt).appendTo($attrWrap);
            });

            var variants = Array.isArray(data.variants) ? data.variants : [];
            var $vBody = $('#detailVariantsBody').empty();
            $('#detailVariantsSection').toggleClass('d-none', variants.length === 0);
            variants.forEach(function (v) {
                var $tr = $('<tr>');
                var $nameTd = $('<td>');
                if (v.image) {
                    $('<img>', {src: v.image, alt: v.name || '', class: 'rounded me-2 object-fit-cover', style: 'width:28px;height:28px;', loading: 'lazy'})
                        .on('error', function () { $(this).remove(); })
                        .appendTo($nameTd);
                }
                $nameTd.append(document.createTextNode(v.name || '—'));
                $tr.append($nameTd);
                $tr.append($('<td>').text(v.sku || '—'));
                $tr.append($('<td>').text(v.price || '—'));
                $tr.append($('<td>').text(v.weight || '—'));
                var stockTxt = [v.quantity, v.availability, v.status].filter(Boolean).join(' · ') || '—';
                $tr.append($('<td>').text(stockTxt));
                $vBody.append($tr);
            });

            bootstrap.Modal.getOrCreateInstance(document.getElementById('productDetailModal')).show();
        });
    });
    </script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
