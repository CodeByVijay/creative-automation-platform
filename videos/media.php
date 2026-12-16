<?php
require_once __DIR__ . '/../includes/scene_media.php';
$admin = (int) require_admin()['id'];
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
require_csrf();
session_write_close();
header('Content-Type: application/json; charset=UTF-8');
$db = main_database();
try {
    $actions = array_fill_keys(['save', 'stock', 'products', 'library', 'stock_copy', 'product_copy', 'upload'], true);
    $action = setting_choice('action', 'media action', $actions);
    if (in_array($action, ['stock_copy', 'product_copy', 'upload'], true)) ignore_user_abort(true);
    $page = setting_integer('page', 'Page', 1, 500, true) ?? 1;
    if ($action === 'save') {
        $result = ['plan' => save_media_plan($db, $admin)];
    } elseif ($action === 'upload') {
        $result = ['id' => upload_media_file($db, $admin)];
    } elseif ($action === 'stock') {
        $provider = stock_provider($db, setting_integer('provider_id', 'Stock provider', 1, 4294967295));
        $kind = setting_choice('kind', 'media type', ['image' => true, 'video' => true]);
        $options = stock_options($provider['stock_options']);
        $category = setting_choice('category', 'category', stock_categories());
        $orientation = setting_choice('orientation', 'orientation', stock_orientation());
        $aspect = setting_choice('aspect', 'aspect ratio', aspect_ratios());
        if ($orientation === 'auto') $orientation = ['9:16' => 'vertical', '16:9' => 'horizontal'][$aspect] ?? 'all';
        $settings = app_settings($db);
        [$width, $height] = media_output_size($settings, $aspect);
        $result = search_stock($db, $admin, $provider, $kind, setting_text('q', 'Search', 100, false),
            $category, $orientation, $page, $width, $height);
        $matches = [];
        if ($result['items']) {
            $keys = array_map(static fn (array $row) => hash('sha256', $row['credit']), $result['items']);
            $query = $db->prepare("SELECT m.id,m.source_key,m.width,m.height,m.bytes,m.duration,EXISTS(SELECT 1 FROM campaign_media_scenes s
                JOIN campaign_media_plans p ON p.draft_id=s.draft_id WHERE s.media_id=m.id
                AND p.updated_at>=TIMESTAMPADD(DAY,-?,UTC_TIMESTAMP())) AS recent
                FROM media_assets m WHERE m.admin_id=? AND m.source='stock' AND m.active=1 AND m.source_key IN ("
                . implode(',', array_fill(0, count($keys), '?')) . ')');
            $query->execute(array_merge([(int) $settings['media_recent_days'], $admin], $keys));
            $matches = array_column($query->fetchAll(PDO::FETCH_ASSOC), null, 'source_key');
        }
        foreach ($result['items'] as &$item) {
            $match = $matches[hash('sha256', $item['credit'])] ?? [];
            $item['asset_id'] = $match['id'] ?? null;
            $item['recent'] = $match['recent'] ?? false;
            if ($match) {
                foreach (['width', 'height', 'bytes', 'duration'] as $field) $item[$field] = $match[$field];
            }
            // Download URLs stay in the server-side search cache. A small video URL is used only on preview.
            unset($item['url']);
        }
        unset($item);
    } elseif ($action === 'products') {
        $ids = media_product_ids(json_decode(post_value('products') ?: '[]', true));
        $products = media_products($db, $ids, $page);
        $items = [];
        $terms = mb_strtolower(setting_text('q', 'Search', 100, false), 'UTF-8');
        foreach (array_slice($products, 0, 12) as $product) {
            foreach (product_media_images($product) as $image) {
                if ($terms === '' || str_contains(mb_strtolower($image['title'] . ' ' . $image['product_name'], 'UTF-8'), $terms)) {
                    $items[] = $image;
                }
            }
        }
        $result = ['items' => $items, 'more' => !$ids && count($products) > 12];
    } elseif ($action === 'library') {
        $kind = setting_choice('kind', 'media type', ['' => true, 'image' => true, 'video' => true]);
        $settings = app_settings($db);
        $avoid = json_decode(post_value('avoid') ?: '[]', true);
        $result = media_list($db, $admin, [
            'q' => setting_text('q', 'Search', 100, false), 'kind' => $kind, 'active' => '1', 'picker' => true,
            'recent' => $settings['media_repeat'] === 'recent' ? (int) $settings['media_recent_days'] : 0,
            'avoid' => $settings['media_repeat'] === 'allow' || !is_array($avoid) ? [] : array_slice($avoid, 0, 24),
        ], $page);
    } elseif ($action === 'stock_copy') {
        $cache = setting_text('cache', 'Search reference', 64);
        $id = setting_integer('stock_id', 'Stock image or video', 1, 4294967295);
        $query = $db->prepare('SELECT provider_id,kind,results FROM stock_search_cache WHERE cache_key=? AND expires_at>UTC_TIMESTAMP()');
        $query->execute([$cache]);
        $entry = $query->fetch(PDO::FETCH_ASSOC);
        $match = $entry ? array_column(json_decode($entry['results'], true)['items'], null, 'id')[$id] ?? null : null;
        if (!$match) throw new InvalidArgumentException('Search again before selecting this result.');
        $provider = stock_provider($db, (int) $entry['provider_id']);
        $options = stock_options($provider['stock_options']);
        $settings = app_settings($db);
        $aspect = post_value('aspect') !== '' ? setting_choice('aspect', 'aspect ratio', aspect_ratios()) : $settings['aspect_ratio'];
        [$width, $height] = media_output_size($settings, $aspect);
        $match = stock_rendition($match, $options, $width, $height);
        $url = $match['url'] ?? null;
        if ($url === null || !hash_equals(hash('sha256', $url), post_value('rendition'))) {
            throw new InvalidArgumentException('The selected stock rendition is no longer available for this result. Refresh the page and search again before selecting it.');
        }
        $sourceKey = hash('sha256', $match['credit']);
        $result = ['id' => save_media_file($db, $admin, 'stock', $sourceKey,
            mb_substr($match['tags'] ?: 'Pixabay ' . $entry['kind'] . ' #' . $id, 0, 160, 'UTF-8'), $match['tags'],
            ['source_id' => $id, 'source_url' => $url, 'credit' => $match['credit'], 'author' => $match['author'],
                'source_bytes' => $match['bytes'], 'source_width' => $match['width'], 'source_height' => $match['height'],
                'license' => 'Pixabay Content License', 'license_url' => 'https://pixabay.com/service/license-summary/'],
            $provider, $url, null, $entry['kind'])];
    } else {
        $productId = setting_text('product_id', 'Product reference', 120);
        $key = setting_text('image_id', 'Product image reference', 64);
        $product = media_products($db, [$productId])[0] ?? null;
        $image = $product ? array_column(product_media_images($product), null, 'id')[$key] ?? null : null;
        if (!$image) throw new InvalidArgumentException('The product image is no longer available from the catalog.');
        $result = ['id' => save_media_file($db, $admin, 'product', hash('sha256', $productId . '|' . $key),
            mb_substr($image['title'], 0, 160, 'UTF-8'), mb_substr($image['product_name'], 0, 255, 'UTF-8'),
            ['product_id' => $productId, 'product_name' => $image['product_name'], 'source_url' => $image['preview']],
            null, $image['preview'], null, 'image')];
    }
    if (isset($result['id'])) $result['asset'] = media_asset_summary($db, $admin, $result['id']);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    $expected = $error instanceof InvalidArgumentException || $error instanceof StockRequestError;
    $rateLimit = $error instanceof StockRequestError ? match ($error->diagnostic) {
        'local_rate_limit' => 'application_search_limit',
        'provider_rate_limit' => 'provider_search_limit',
        'http_429' => $action === 'stock' ? 'provider_search_limit' : 'provider_download_limit',
        default => null,
    } : null;
    $message = $expected ? $error->getMessage() : 'Media is temporarily unavailable. Try again in a moment.';
    $result = [];
    if ($rateLimit !== null) {
        $result['code'] = $rateLimit;
        if ($error->diagnostic === 'http_429') {
            $message = $rateLimit === 'provider_search_limit'
                ? 'The stock provider returned HTTP 429. Its search rate limit was reached. Cached results remain available.'
                : 'The media download host returned HTTP 429. Its download rate limit was reached.';
        }
        if ($error->retryAfter > 0) {
            header('Retry-After: ' . $error->retryAfter);
            $result['retry_after'] = $error->retryAfter;
            $message .= ' Try again in ' . $error->retryAfter . ($error->retryAfter === 1 ? ' second.' : ' seconds.');
        }
    }
    http_response_code($rateLimit !== null ? 429 : ($expected ? 422 : 503));
    if (!$expected) error_log('CreativeOps media request failed (' . get_class($error) . ').');
    echo json_encode(['error' => $message] + $result);
}
