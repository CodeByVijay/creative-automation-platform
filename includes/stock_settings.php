<?php
require_once __DIR__ . '/settings.php';

function stock_options(?string $stored = null): array
{
    return (json_decode($stored ?? '', true) ?: []) + [
        'protocol' => '', 'lang' => 'en', 'safesearch' => true, 'kind' => 'video',
        'orientation' => 'auto', 'category' => '', 'image_width' => 640, 'image_height' => 360,
        'video_width' => 640, 'video_height' => 360, 'per_page' => 12, 'download_timeout' => 45,
        'max_mb' => 30, 'cache_hours' => 24, 'daily_downloads' => 20, 'storage_mb' => 512,
        'per_minute' => 30, 'batch_limit' => 12, 'order' => 'popular', 'editors_choice' => false,
        'video_type' => 'film', 'hosts' => 'pixabay.com, cdn.pixabay.com',
    ];
}

function stock_languages(): array
{
    return array_combine(explode(' ', 'cs da de en es fr id it hu nl no pl pt ro sk fi sv tr vi th bg ru el ja ko zh'),
        explode(' ', 'Czech Danish German English Spanish French Indonesian Italian Hungarian Dutch Norwegian Polish Portuguese Romanian Slovak Finnish Swedish Turkish Vietnamese Thai Bulgarian Russian Greek Japanese Korean Chinese'));
}

function stock_categories(): array
{
    $values = explode(' ', 'backgrounds fashion nature science education feelings health people religion places animals industry computer food sports transportation travel buildings business music');
    return ['' => 'All categories'] + array_combine($values, array_map('ucfirst', $values));
}

function stock_orientation(): array
{
    return ['auto' => 'Match video aspect ratio', 'all' => 'Any orientation', 'vertical' => 'Vertical', 'horizontal' => 'Horizontal'];
}

function stock_numeric_fields(): array
{
    return [
        'image_width' => ['Minimum Image Width', 0, 7680], 'image_height' => ['Minimum Image Height', 0, 7680],
        'video_width' => ['Minimum Video Width', 0, 7680], 'video_height' => ['Minimum Video Height', 0, 7680],
        'per_page' => ['Results per Page', 3, 40], 'download_timeout' => ['Download Timeout (Seconds)', 5, 60],
        'max_mb' => ['Maximum Download (MiB)', 1, 128], 'storage_mb' => ['Provider Storage Limit (MiB)', 1, 102400],
        'daily_downloads' => ['Downloads per Day', 1, 250], 'per_minute' => ['Search Requests per Minute', 1, 100],
        'batch_limit' => ['Scenes per Batch', 1, 24], 'cache_hours' => ['Search Cache (Hours)', 24, 168],
    ];
}

function save_stock_options(): ?string
{
    $protocol = setting_choice('stock_protocol', 'stock protocol', ['' => true, 'pixabay' => true]);
    if ($protocol === '') return null;
    $options = [
        'protocol' => $protocol,
        'lang' => setting_choice('stock_lang', 'search language', stock_languages()),
        'safesearch' => (bool) checked_setting('stock_safesearch'),
        'kind' => setting_choice('stock_kind', 'default media type', ['image' => true, 'video' => true]),
        'orientation' => setting_choice('stock_orientation', 'orientation', stock_orientation()),
        'category' => setting_choice('stock_category', 'category', stock_categories()),
        'order' => setting_choice('stock_order', 'sorting', ['popular' => true, 'latest' => true]),
        'video_type' => setting_choice('stock_video_type', 'video type', ['all' => true, 'film' => true, 'animation' => true]),
        'editors_choice' => (bool) checked_setting('stock_editors_choice'),
        'hosts' => implode(', ', array_unique(array_map('trim', explode(',', strtolower(setting_text('stock_hosts', 'Asset hosts', 350)))))),
    ];
    foreach (stock_numeric_fields() as $key => [$label, $min, $max]) {
        $options[$key] = setting_integer('stock_' . $key, $label, $min, $max);
    }
    foreach (explode(', ', $options['hosts']) as $host) {
        if (!preg_match('/\A(?:[a-z0-9][a-z0-9-]*\.)+[a-z][a-z0-9-]*\z/', $host)) {
            throw new InvalidArgumentException('Enter comma-separated HTTPS asset hostnames without paths or wildcards.');
        }
    }
    return json_encode($options, JSON_THROW_ON_ERROR);
}
