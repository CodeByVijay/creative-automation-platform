<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/auth.php';

function setting_text(string $key, string $label, int $max, bool $required = true): string
{
    $value = trim(post_value($key));
    if (($required && $value === '') || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $max
        || strpos($value, "\0") !== false) {
        throw new InvalidArgumentException($label . ' must contain ' . ($required ? '1 to ' : 'at most ') . $max . ' characters.');
    }
    return $value;
}

function setting_choice(string $key, string $label, array $choices): string
{
    $value = post_value($key);
    if (!array_key_exists($value, $choices)) {
        throw new InvalidArgumentException('Choose a valid ' . $label . '.');
    }
    return $value;
}

function setting_integer(string $key, string $label, int $min, int $max, bool $optional = false): ?int
{
    $raw = trim(post_value($key));
    if ($optional && $raw === '') {
        return null;
    }
    $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false) {
        throw new InvalidArgumentException($label . ' must be a whole number from ' . $min . ' to ' . $max . '.');
    }
    return $value;
}

function setting_decimal(string $key, string $label, float $min, float $max, int $precision, bool $optional = true): ?string
{
    $value = trim(post_value($key));
    if ($optional && $value === '') {
        return null;
    }
    if (!preg_match('/\A-?\d{1,9}(?:\.\d{1,' . $precision . '})?\z/', $value) || (float) $value < $min || (float) $value > $max) {
        throw new InvalidArgumentException($label . ' must be between ' . $min . ' and ' . $max . ', with up to ' . $precision . ' decimal places.');
    }
    return number_format((float) $value, $precision, '.', '');
}

function record_id(): int
{
    $raw = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_value('id') : ($_GET['edit'] ?? '0');
    $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($id === false) {
        http_response_code(404);
        exit('Record not found.');
    }
    return $id;
}

function checked_setting(string $key): int
{
    return post_value($key) === '1' ? 1 : 0;
}

function selected_option($value, $option): string
{
    return (string) $value === (string) $option ? ' selected' : '';
}

function app_settings(PDO $db): array
{
    $query = $db->prepare('SELECT setting_key, setting_value FROM app_settings');
    $query->execute();
    return $query->fetchAll(PDO::FETCH_KEY_PAIR);
}

function available_providers(PDO $db, string $service): array
{
    $query = $db->prepare('SELECT id, name FROM api_providers WHERE service_type = ? ORDER BY name');
    $query->execute([$service]);
    return $query->fetchAll(PDO::FETCH_KEY_PAIR);
}

function encrypted_setting(string $value, string $purpose): string
{
    $key = hash_hmac('sha256', $purpose, base64_decode(private_config()['encryption_key'], true), true);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $key));
}

function decrypted_setting(string $value, string $purpose): string
{
    $data = base64_decode($value, true);
    $key = hash_hmac('sha256', $purpose, base64_decode(private_config()['encryption_key'], true), true);
    if (!$data || strlen($data) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
        throw new RuntimeException('Stored credential is invalid.');
    }
    $nonce = substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plain = sodium_crypto_secretbox_open(substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
    if ($plain === false) {
        throw new RuntimeException('Stored credential is unavailable.');
    }
    return $plain;
}

function public_ip(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $bytes = unpack('Cfirst/Csecond/Cthird', inet_pton($ip));
        return $bytes['first'] < 224
            && !($bytes['first'] === 100 && $bytes['second'] >= 64 && $bytes['second'] <= 127)
            && !($bytes['first'] === 192 && (($bytes['second'] === 0 && in_array($bytes['third'], [0, 2], true))
                || ($bytes['second'] === 88 && $bytes['third'] === 99)))
            && !($bytes['first'] === 198 && (in_array($bytes['second'], [18, 19], true)
                || ($bytes['second'] === 51 && $bytes['third'] === 100)))
            && !($bytes['first'] === 203 && $bytes['second'] === 0 && $bytes['third'] === 113);
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return false;
    }
    $hex = bin2hex(inet_pton($ip));
    return ($hex[0] === '2' || $hex[0] === '3')
        && !(substr($hex, 0, 4) === '2001' && hexdec(substr($hex, 4, 2)) < 2)
        && strpos($hex, '20010db8') !== 0 && strpos($hex, '2002') !== 0 && strpos($hex, '3fff') !== 0;
}

function public_https_url(string $url, string $label): string
{
    if ($url !== '') {
        public_https_destination($url, $label);
    }
    return $url;
}

function public_https_destination(string $url, string $label): array
{
    $parts = parse_url($url);
    $host = strtolower($parts['host'] ?? '');
    if (!filter_var($url, FILTER_VALIDATE_URL) || preg_match('~[\\\\\x00-\x20\x7f]~', $url)
        || ($parts['scheme'] ?? '') !== 'https'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || isset($parts['query'])
        || (isset($parts['port']) && $parts['port'] !== 443)
        || !preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $host)
        || preg_match('/\.(?:localhost|local|internal|test|invalid|onion|example)\z/', $host)) {
        throw new InvalidArgumentException($label . ' needs a public HTTPS hostname and may include a path. Enter credentials in the credential fields.');
    }

    $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA);
    $addresses = [];
    foreach ($records ?: [] as $record) {
        $address = $record['ip'] ?? $record['ipv6'] ?? null;
        if ($address !== null) {
            $addresses[] = $address;
            if (!public_ip($address)) {
                throw new InvalidArgumentException($label . ' must resolve only to public addresses.');
            }
        }
    }
    if (!$addresses) {
        throw new InvalidArgumentException($label . ' could not be resolved.');
    }
    return ['host' => $host, 'addresses' => array_values(array_unique($addresses))];
}

function valid_provider_path(string $path): bool
{
    return $path === '' || (preg_match('~\A/(?:[A-Za-z0-9._\~-]+(?:/[A-Za-z0-9._\~-]+)*/?)?\z~', $path)
        && !array_intersect(['.', '..'], explode('/', $path)));
}

function settings_error(Throwable $error): string
{
    if ($error instanceof InvalidArgumentException) {
        http_response_code(422);
        return $error->getMessage();
    }
    if ($error instanceof PDOException) {
        $sqlState = (string) ($error->errorInfo[0] ?? $error->getCode());
        $driverCode = (int) ($error->errorInfo[1] ?? 0);
        if ($sqlState === '23000' || $driverCode === 1062) {
            http_response_code(422);
            return 'A configuration with these identifiers already exists or is in use.';
        }
        error_log(sprintf('CreativeOps settings save failed (PDOException SQLSTATE=%s code=%d).', $sqlState, $driverCode));
        if ($sqlState === '42S22' || $driverCode === 1054 || $sqlState === '42S02' || $driverCode === 1146) {
            http_response_code(503);
            return 'Database schema is missing an expected column or table. Apply the required database upgrade SQL script and try again.';
        }
        http_response_code(503);
        return 'Your changes could not be saved. Please try again.';
    }
    error_log('CreativeOps settings save failed (' . get_class($error) . ').');
    http_response_code(503);
    return 'Your changes could not be saved. Please try again.';
}

function settings_alert(string $error, string $heading = 'Action could not be completed'): void
{
    if ($error !== '') {
        echo '<div class="alert alert-danger alert-dismissible fade show small d-flex align-items-start gap-2" role="alert" data-co-alert="error">'
            . '<i class="bi bi-x-circle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>'
            . '<div class="flex-grow-1"><div class="fw-semibold">' . e($heading) . '</div><div>' . e($error) . '</div></div>'
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
            . '</div>';
    }
}

function campaign_types(): array
{
    return [
        'customer_acquisition' => 'Customer Acquisition', 'partner_recruitment' => 'Partner Recruitment',
        'product_promotion' => 'Product Promotion', 'brand_awareness' => 'Brand Awareness',
        'problem_solution' => 'Problem & Solution', 'festival' => 'Festival Campaign', 'custom' => 'Custom Campaign',
    ];
}

function campaign_languages(): array
{
    return [
        'en' => 'English', 'hi' => 'Hindi', 'hinglish' => 'Hinglish',
        'ta' => 'Tamil', 'te' => 'Telugu', 'mr' => 'Marathi',
    ];
}

function script_placeholders(): array
{
    return [
        'business_name' => 'Saved business name', 'campaign_objective' => 'Campaign goal',
        'target_audience' => 'Intended audience', 'products' => 'Selected catalog products',
        'language' => 'Selected script language', 'writing_system' => 'Primary writing system for the selected language',
        'duration' => 'Requested length in seconds', 'minimum_words' => 'Lower end of the spoken-word target',
        'maximum_words' => 'Upper end of the spoken-word target',
        'benefits' => 'Key benefits from the brief', 'call_to_action' => 'Campaign call to action',
    ];
}

function chat_token_limit_parameters(): array
{
    return ['max_tokens' => 'max_tokens', 'max_completion_tokens' => 'max_completion_tokens'];
}

function subtitle_styles(): array
{
    return ['modern_bold' => 'Modern Bold', 'pill_highlight' => 'High-Contrast Pill', 'minimal' => 'Minimal Clean'];
}

function aspect_ratios(): array
{
    return ['9:16' => '9:16 Vertical', '1:1' => '1:1 Square', '16:9' => '16:9 Landscape'];
}

function render_schedules(): array
{
    return ['nighttime' => 'Nighttime', 'anytime' => 'Anytime', 'manual' => 'Manual only'];
}

function settings_input(string $name, string $label, $value, string $type = 'text', string $attributes = '', string $help = ''): void
{
    ?>
    <div class="col-12 col-sm-6">
        <label class="form-label small fw-semibold" for="<?= e($name) ?>"><?= e($label) ?></label>
        <input class="form-control" id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>"
            value="<?= e((string) $value) ?>" <?= $attributes ?>>
        <?php if ($help !== ''): ?><div class="form-text"><?= e($help) ?></div><?php endif; ?>
    </div>
    <?php
}

function settings_select(string $name, string $label, $value, array $options, string $attributes = ''): void
{
    ?>
    <div class="col-12 col-sm-6">
        <label class="form-label small fw-semibold" for="<?= e($name) ?>"><?= e($label) ?></label>
        <select class="form-select" id="<?= e($name) ?>" name="<?= e($name) ?>" <?= $attributes ?>>
            <?php foreach ($options as $key => $text): ?>
                <option value="<?= e((string) $key) ?>"<?= selected_option($value, $key) ?>><?= e($text) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
}

function settings_active(bool $active, string $label = 'Active'): void
{
    ?>
    <div class="col-12">
        <div class="form-check form-switch d-flex align-items-center gap-2 co-settings-switch">
            <input type="checkbox" class="form-check-input mt-0" id="active" name="active" value="1"<?= $active ? ' checked' : '' ?>>
            <label class="form-check-label d-flex align-items-center" for="active"><?= e($label) ?></label>
        </div>
    </div>
    <?php
}

function changed_fields(array $previous, array $next): array
{
    $fields = [];
    foreach ($next as $key => $value) {
        if (!array_key_exists($key, $previous) || ($previous[$key] === null) !== ($value === null)
            || (string) $previous[$key] !== (string) $value) {
            $fields[] = $key;
        }
    }
    return $fields;
}
