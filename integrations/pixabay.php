<?php
require_once __DIR__ . '/../includes/stock_settings.php';
require_once __DIR__ . '/../includes/private_assets.php';

final class StockRequestError extends RuntimeException
{
    public function __construct(string $message, public string $diagnostic, public int $retryAfter = 0, public bool $sent = true,
        public ?int $responseBytes = null, public bool $sizeDeclared = false)
    {
        parent::__construct($message);
    }
}

function media_retry_after(array $headers, bool $search): int
{
    $retry = $headers['retry-after'] ?? '';
    $seconds = null;
    if (preg_match('/\A\d{1,9}\z/', $retry)) {
        $seconds = (int) $retry;
    } elseif (preg_match('/\A[A-Za-z]{3}, \d{2} [A-Za-z]{3} \d{4} \d{2}:\d{2}:\d{2} GMT\z/', $retry)) {
        $format = 'D, d M Y H:i:s \G\M\T';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $retry, new DateTimeZone('UTC'));
        if ($date && $date->format($format) === $retry) $seconds = max(0, $date->getTimestamp() - time());
    }
    $reset = $headers['x-ratelimit-reset'] ?? '';
    if ($search && preg_match('/\A\d{1,9}\z/', $reset)) $seconds = max($seconds ?? 0, (int) $reset);
    return $seconds === null ? 60 : max(1, $seconds);
}

// Use the same pinned HTTPS connection for search and bounded, streamed asset copies.
function media_https_get(string $url, string $query, int $timeout, int $limit, $file = null,
    ?callable $startSearch = null, int &$searchRetryAfter = 0): string
{
    $destination = public_https_destination($url, 'Media URL');
    $address = $destination['addresses'][0];
    foreach ($destination['addresses'] as $candidate) {
        if (!str_contains($candidate, ':')) {
            $address = $candidate;
            break;
        }
    }
    $pin = str_contains($address, ':') ? '[' . $address . ']' : $address;
    $body = '';
    $bytes = 0;
    $tooLarge = false;
    $writeFailed = false;
    $headers = [];
    $contentLength = null;
    $status = 0;
    $curl = curl_init();
    $options = [
        CURLOPT_URL => $url . ($query === '' ? '' : '?' . $query),
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROXY => '',
        CURLOPT_NOPROXY => '*',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
        CURLOPT_RESOLVE => [$destination['host'] . ':443:' . $pin],
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use ($file, $limit, &$headers, &$contentLength, &$status, &$tooLarge): int {
            if (preg_match('/\AHTTP\/\S+ (\d{3})/', $line, $parts)) {
                $headers = [];
                $contentLength = null;
                $status = (int) $parts[1];
            }
            if (preg_match('/\A(retry-after|x-ratelimit-remaining|x-ratelimit-reset):[ \t]*([^\r\n]*)/i', $line, $parts)) {
                $headers[strtolower($parts[1])] = trim($parts[2]);
            }
            if ($file !== null && $status === 200) {
                if (preg_match('/\Acontent-length:[ \t]*(\d{1,18})\s*\z/i', $line, $parts)) $contentLength = (int) $parts[1];
                if (trim($line) === '' && $contentLength > $limit) {
                    $tooLarge = true;
                    return 0;
                }
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($file, $limit, &$body, &$bytes, &$tooLarge, &$writeFailed): int {
            $length = strlen($chunk);
            $bytes += $length;
            if ($bytes > $limit) {
                $tooLarge = true;
                return 0;
            }
            if ($file !== null) {
                $written = @fwrite($file, $chunk);
                if ($written !== $length) {
                    $writeFailed = true;
                    return 0;
                }
            } else {
                $body .= $chunk;
            }
            return $length;
        },
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        unset($options[CURLOPT_PROTOCOLS]);
        $options[CURLOPT_PROTOCOLS_STR] = 'https';
    }
    if ($curl === false || !curl_setopt_array($curl, $options)) {
        throw new StockRequestError('A secure media connection could not be started.', 'curl_init');
    }
    if ($startSearch !== null) $startSearch();
    $ok = curl_exec($curl);
    $errno = curl_errno($curl);
    $http = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $sent = $http !== 0 || curl_getinfo($curl, CURLINFO_REQUEST_SIZE) !== 0;
    unset($curl);
    if ($startSearch !== null && ($http === 429 || preg_match('/\A0+\z/', $headers['x-ratelimit-remaining'] ?? ''))) {
        $searchRetryAfter = media_retry_after($headers, true);
    }
    if ($http === 429) {
        throw new StockRequestError('The media provider’s rate limit was reached (HTTP 429).', 'http_429',
            $startSearch !== null ? $searchRetryAfter : media_retry_after($headers, false));
    }
    if ($tooLarge) {
        throw new StockRequestError('The response exceeded the allowed file size.', 'response_size',
            responseBytes: $bytes ?: $contentLength, sizeDeclared: $bytes === 0 && $contentLength !== null);
    }
    if ($writeFailed) throw new StockRequestError('The server could not write the media file. Check free disk space, the hosting account’s disk quota and private storage permissions.', 'storage_write');
    if (!$ok) {
        throw new StockRequestError($errno === CURLE_OPERATION_TIMEDOUT ? 'The media request timed out.' : 'The media host could not be reached securely.',
            'curl_' . $errno, sent: $sent);
    }
    if ($http !== 200) {
        $message = match ($http) {
            400 => 'The media provider rejected the search parameters.',
            401, 403 => 'The media host rejected the request. Check the provider key and account access.',
            500, 503 => 'The media provider is temporarily unavailable.',
            default => 'The media host did not return an available file or result.',
        };
        throw new StockRequestError($message . ' (HTTP ' . $http . ')', 'http_' . $http);
    }
    return $body;
}

function stock_url($url, array $hosts, string $secret = ''): ?string
{
    if (!is_string($url) || strlen($url) > 1200 || !filter_var($url, FILTER_VALIDATE_URL) || preg_match('~[\\\\\x00-\x20\x7f]~', $url)
        || ($secret !== '' && str_contains(rawurldecode($url), $secret))) return null;
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https' || !in_array(strtolower($parts['host'] ?? ''), $hosts, true)
        || array_intersect(['user', 'pass', 'port', 'query', 'fragment'], array_keys($parts))) return null;
    return $url;
}

function stock_provider(PDO $db, int $id): array
{
    $query = $db->prepare("SELECT * FROM api_providers WHERE id=? AND service_type='stock' AND active=1");
    $query->execute([$id]);
    $provider = $query->fetch(PDO::FETCH_ASSOC);
    if (!$provider || stock_options($provider['stock_options'])['protocol'] !== 'pixabay') {
        throw new InvalidArgumentException('Enable a compatible stock provider in API Configuration.');
    }
    return $provider;
}

function stock_choices(PDO $db): array
{
    $query = $db->prepare("SELECT id,name,stock_options FROM api_providers WHERE service_type='stock' AND active=1 ORDER BY name");
    $query->execute();
    $choices = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $options = stock_options($row['stock_options']);
        if ($options['protocol'] === 'pixabay') {
            $choices[] = array_intersect_key($row, ['id' => true, 'name' => true])
                + array_intersect_key($options, array_flip(['kind', 'orientation', 'category', 'batch_limit']));
        }
    }
    return $choices;
}

function media_usage(PDO $db, int $admin, ?int $provider, string $action, string $status, ?int $bytes = null, ?string $account = null): int
{
    $db->prepare('INSERT INTO media_usage_logs (admin_id,provider_id,action,status,bytes,account_key) VALUES (?,?,?,?,?,?)')
        ->execute([$admin, $provider, $action, $status, $bytes, $account]);
    return (int) $db->lastInsertId();
}

function settle_media_usage(PDO $db, int $id, string $status, ?int $bytes = null, ?StockRequestError $error = null, int $retryAfter = 0): void
{
    $retryAfter = $retryAfter ?: ($error?->retryAfter ?? 0);
    $db->prepare('UPDATE media_usage_logs SET status=?,bytes=?,diagnostic=?,retry_at=TIMESTAMPADD(SECOND,?,UTC_TIMESTAMP()) WHERE id=?')
        ->execute([$status, $bytes, $error?->diagnostic, $retryAfter ?: null, $id]);
}

function read_stock_hits(array $hits, string $kind, array $options, string $key): array
{
    $hosts = explode(', ', $options['hosts']);
    $results = [];
    foreach (array_slice($hits, 0, $options['per_page']) as $hit) {
        if (!is_array($hit) || !isset($hit['id']) || !is_int($hit['id']) || $hit['id'] < 1) continue;
        $credit = stock_url($hit['pageURL'] ?? '', $hosts, $key);
        $tags = is_string($hit['tags'] ?? null) ? mb_substr($hit['tags'], 0, 255, 'UTF-8') : '';
        $author = is_string($hit['user'] ?? null) ? mb_substr($hit['user'], 0, 100, 'UTF-8') : '';
        // Skip values that reflect the account credential into metadata.
        if (!$credit || str_contains($tags, $key) || str_contains($author, $key)) continue;
        $item = ['id' => $hit['id'], 'credit' => $credit, 'author' => $author, 'tags' => $tags, 'duration' => null, 'bytes' => null];
        if ($kind === 'image') {
            $url = stock_url($hit['largeImageURL'] ?? $hit['webformatURL'] ?? '', $hosts, $key);
            if (!$url) continue;
            $item += ['url' => $url, 'preview' => stock_url($hit['previewURL'] ?? '', $hosts, $key) ?? $url,
                'width' => (int) ($hit['imageWidth'] ?? 0), 'height' => (int) ($hit['imageHeight'] ?? 0)];
        } else {
            $variants = [];
            foreach (['tiny', 'small', 'medium', 'large'] as $size) {
                $variant = $hit['videos'][$size] ?? [];
                $url = stock_url($variant['url'] ?? '', $hosts, $key);
                $bytes = (int) ($variant['size'] ?? 0);
                if ($url && $bytes >= 0) {
                    $variants[] = ['url' => $url, 'preview' => stock_url($variant['thumbnail'] ?? '', $hosts, $key),
                        'width' => (int) ($variant['width'] ?? 0), 'height' => (int) ($variant['height'] ?? 0),
                        'bytes' => $bytes ?: null];
                }
            }
            if (!$variants || (int) ($hit['duration'] ?? 0) <= 0) continue;
            $item['duration'] = (int) $hit['duration'];
            $item['variants'] = $variants;
        }
        $results[] = $item;
    }
    return $results;
}

function stock_rendition(array $item, array $options, int $width, int $height): ?array
{
    $hosts = explode(', ', $options['hosts']);
    if (!stock_url($item['credit'], $hosts)) return null;
    if (!isset($item['variants'])) {
        if (!stock_url($item['url'], $hosts) || $item['width'] < 1 || $item['height'] < 1) return null;
        $item['preview'] = stock_url($item['preview'], $hosts) ?? $item['url'];
        return $item;
    }
    $chosen = $smallest = null;
    foreach ($item['variants'] as $variant) {
        if (!stock_url($variant['url'], $hosts)
            || ($variant['bytes'] !== null && $variant['bytes'] > $options['max_mb'] * 1048576)
            || $variant['width'] < 1 || $variant['height'] < 1) continue;
        $smallest ??= $variant;
        if ($variant['width'] < $options['video_width'] || $variant['height'] < $options['video_height']) continue;
        $chosen = $variant;
        if (max($variant['width'], $variant['height']) >= max($width, $height)
            && min($variant['width'], $variant['height']) >= min($width, $height)) break;
    }
    if (!$chosen) return null;
    unset($item['variants']);
    $item['bytes'] = $chosen['bytes'];
    $item['clip'] = $smallest['url'];
    $item['preview'] = stock_url($chosen['preview'] ?? $smallest['preview'], $hosts);
    return $item + $chosen;
}

function media_output_size(array $settings, string $aspect): array
{
    if ($settings['aspect_ratio'] === $aspect) return [(int) $settings['video_width'], (int) $settings['video_height']];
    return ['9:16' => [1080, 1920], '16:9' => [1920, 1080], '1:1' => [1080, 1080]][$aspect];
}

function present_stock_page(array $results, array $options, int $width, int $height): array
{
    $results['items'] = array_values(array_filter(array_map(
        static fn (array $item) => stock_rendition($item, $options, $width, $height), $results['items']
    )));
    foreach ($results['items'] as &$item) $item['rendition'] = hash('sha256', $item['url']);
    return $results;
}

function cached_stock_page(PDO $db, int $admin, int $provider, string $key, array $options, int $width, int $height): ?array
{
    $read = $db->prepare('SELECT results FROM stock_search_cache WHERE cache_key=? AND expires_at>UTC_TIMESTAMP()');
    $read->execute([$key]);
    $stored = $read->fetchColumn();
    if ($stored === false) return null;
    media_usage($db, $admin, $provider, 'cache_hit', 'success');
    return present_stock_page(json_decode($stored, true, 16, JSON_THROW_ON_ERROR), $options, $width, $height);
}

function check_stock_rate(PDO $db, string $account, int $limit): void
{
    // A new outbound search is admitted only after any previous provider cooldown expires.
    $last = $db->prepare("SELECT TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),retry_at) FROM media_usage_logs
        WHERE account_key=? AND action='search' AND created_at<=UTC_TIMESTAMP()
        ORDER BY created_at DESC,id DESC LIMIT 1");
    $last->execute([$account]);
    $retry = (int) $last->fetchColumn();
    if ($retry > 0) {
        throw new StockRequestError('The stock provider’s search rate limit is active. Cached results remain available.', 'provider_rate_limit', $retry);
    }

    // Find when enough slots will open, even if the administrator lowered the limit.
    $window = $db->prepare("SELECT TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),created_at + INTERVAL 60 SECOND) FROM media_usage_logs
        WHERE account_key=? AND action='search' AND created_at>UTC_TIMESTAMP()-INTERVAL 60 SECOND AND created_at<=UTC_TIMESTAMP()
        ORDER BY created_at DESC LIMIT 1 OFFSET ?");
    $window->bindValue(1, $account);
    $window->bindValue(2, max(0, $limit - 1), PDO::PARAM_INT);
    $window->execute();
    $retry = (int) $window->fetchColumn();
    if ($retry > 0) {
        throw new StockRequestError('CreativeOps Studio’s configured search limit was reached. Cached results remain available.', 'local_rate_limit', $retry);
    }
}

function search_stock(PDO $db, int $admin, array $provider, string $kind, string $text, string $category, string $orientation, int $page, int $width, int $height): array
{
    $options = stock_options($provider['stock_options']);
    $path = $kind === 'video' ? $provider['video_endpoint'] : $provider['endpoint'];
    $authName = $provider['auth_name'];
    if ($path === '' || !valid_provider_path($path) || $provider['auth_method'] !== 'query'
        || !preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,79}\z/', $authName) || empty($provider['api_key'])) {
        throw new InvalidArgumentException('Save the stock provider’s URL, search paths and API key.');
    }
    try {
        $key = decrypted_setting($provider['api_key'], 'provider-key');
    } catch (RuntimeException $error) {
        throw new InvalidArgumentException('Save the stock provider’s API key again.');
    }
    $params = [
        'q' => $text, 'lang' => $options['lang'], 'category' => $category, 'safesearch' => $options['safesearch'] ? 'true' : 'false',
        'editors_choice' => $options['editors_choice'] ? 'true' : 'false', 'order' => $options['order'],
        'page' => $page, 'per_page' => $options['per_page'], 'min_width' => $options[$kind . '_width'], 'min_height' => $options[$kind . '_height'],
    ];
    $params += $kind === 'image' ? ['image_type' => 'photo', 'orientation' => $orientation] : ['video_type' => $options['video_type']];
    if ($key === '' || isset($params[$authName])) throw new InvalidArgumentException('Review the stock provider authentication parameter.');
    $url = rtrim($provider['base_url'], '/') . $path;
    $account = hash('sha256', $key);
    $cacheKey = hash('sha256', serialize([$provider['id'], $account, $url, $authName, $params]));
    $providerId = (int) $provider['id'];

    $cached = cached_stock_page($db, $admin, $providerId, $cacheKey, $options, $width, $height);
    if ($cached !== null) return $cached;
    $lock = private_asset_lock('stock-' . $account);
    try {
        $cached = cached_stock_page($db, $admin, $providerId, $cacheKey, $options, $width, $height);
        if ($cached !== null) return $cached;
        check_stock_rate($db, $account, (int) $options['per_minute']);
        $id = null;
        $retryAfter = 0;
        try {
            $raw = media_https_get(
                $url, http_build_query([$authName => $key] + $params, '', '&', PHP_QUERY_RFC3986),
                (int) $provider['timeout_seconds'], 2 * 1048576, null,
                static function () use ($db, $admin, $providerId, $account, &$id): void {
                    $id = media_usage($db, $admin, $providerId, 'search', 'pending', null, $account);
                },
                $retryAfter
            );
            $response = json_decode($raw, true, 16);
            if (!is_array($response['hits'] ?? null)) {
                throw new StockRequestError('The stock provider returned unreadable search results.', 'bad_response');
            }
            $results = ['items' => read_stock_hits($response['hits'], $kind, $options, $key),
                'more' => min(500, (int) ($response['totalHits'] ?? 0)) > $page * $options['per_page'],
                'cache' => $cacheKey];
            $encoded = json_encode($results, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $db->prepare('INSERT INTO stock_search_cache (cache_key,provider_id,kind,results,expires_at) VALUES (?,?,?,?,TIMESTAMPADD(HOUR,?,UTC_TIMESTAMP()))
                ON DUPLICATE KEY UPDATE results=?,expires_at=TIMESTAMPADD(HOUR,?,UTC_TIMESTAMP())')
                ->execute([$cacheKey, $providerId, $kind, $encoded, (int) $options['cache_hours'], $encoded, (int) $options['cache_hours']]);
            $db->prepare('DELETE FROM stock_search_cache WHERE expires_at<=UTC_TIMESTAMP() ORDER BY expires_at LIMIT 25')->execute();
            settle_media_usage($db, $id, 'success', retryAfter: $retryAfter);
            return present_stock_page($results, $options, $width, $height);
        } catch (Throwable $error) {
            if ($id !== null) {
                if ($error instanceof StockRequestError && !$error->sent) {
                    $db->prepare("DELETE FROM media_usage_logs WHERE id=? AND status='pending'")->execute([$id]);
                } else {
                    settle_media_usage($db, $id, 'failed', null, $error instanceof StockRequestError ? $error : null, $retryAfter);
                }
            }
            throw $error;
        }
    } finally {
        fclose($lock);
    }
}
