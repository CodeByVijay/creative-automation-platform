<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../includes/settings.php';

class ChatProviderError extends RuntimeException
{
}

class ChatModelListUnsupported extends ChatProviderError
{
}

function chat_provider(PDO $db, int $id, bool $enabled = true, bool $lock = false): array
{
    $query = $db->prepare("SELECT id, service_type, active, chat_protocol, base_url, endpoint, models_endpoint,
        auth_method, auth_name, api_key, headers, timeout_seconds FROM api_providers WHERE id = ?" . ($lock ? ' LOCK IN SHARE MODE' : ''));
    $query->execute([$id]);
    $provider = $query->fetch(PDO::FETCH_ASSOC);
    if (!$provider || $provider['service_type'] !== 'script'
        || ($enabled && ($provider['chat_protocol'] !== 'openai_chat' || !(int) $provider['active']))) {
        throw new InvalidArgumentException('Choose a configured OpenAI-compatible script provider.');
    }
    return $provider;
}

function chat_header_allowed(string $name): bool
{
    return preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/', $name)
        && !preg_match('/\A(?:proxy-|x-forwarded-|x-http-)/i', $name)
        && !in_array(strtolower($name), [
            'accept', 'authorization', 'connection', 'content-encoding', 'content-length', 'content-type',
            'cookie', 'expect', 'forwarded', 'host', 'keep-alive', 'te', 'trailer', 'transfer-encoding', 'upgrade',
        ], true);
}

function chat_request(array $provider, string $path, ?array $payload = null): array
{
    if (!function_exists('curl_init')) {
        throw new ChatProviderError('The server needs the PHP cURL extension to connect to the provider.');
    }
    if ($provider['base_url'] === '' || $path === '' || !valid_provider_path($path)) {
        throw new InvalidArgumentException('Save the provider API URL and endpoint before connecting.');
    }

    // Recheck DNS for every request and use a verified address while retaining the HTTPS hostname.
    $url = rtrim($provider['base_url'], '/') . $path;
    $destination = public_https_destination($url, 'Provider API URL');
    $address = $destination['addresses'][0];
    foreach ($destination['addresses'] as $candidate) {
        if (strpos($candidate, ':') === false) {
            $address = $candidate;
            break;
        }
    }
    $pinnedAddress = strpos($address, ':') === false ? $address : '[' . $address . ']';

    $headers = ['Accept: application/json'];
    $key = $provider['api_key'] === null ? '' : decrypted_setting($provider['api_key'], 'provider-key');
    $credentials = $key === '' ? [] : [$key];
    $method = $provider['auth_method'];
    $authName = $provider['auth_name'];
    if ($method !== 'none' && ($key === '' || preg_match('/[\x00-\x20\x7f]/', $key))) {
        throw new InvalidArgumentException('Save a valid API key for this provider.');
    }
    if ($method === 'bearer') {
        $headers[] = 'Authorization: Bearer ' . $key;
    } elseif ($method === 'header' && chat_header_allowed($authName)) {
        $headers[] = $authName . ': ' . $key;
    } elseif ($method === 'query' && preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/', $authName)) {
        $url .= '?' . http_build_query([$authName => $key], '', '&', PHP_QUERY_RFC3986);
    } elseif ($method !== 'none') {
        throw new InvalidArgumentException('Review the provider authentication method and header name.');
    }
    if ($provider['headers'] !== null) {
        $additional = json_decode(decrypted_setting($provider['headers'], 'provider-headers'));
        if (!is_object($additional)) {
            throw new InvalidArgumentException('Review the saved additional provider headers.');
        }
        foreach ($additional as $name => $value) {
            if (!chat_header_allowed($name) || ($method === 'header' && strcasecmp($authName, $name) === 0)
                || !is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new InvalidArgumentException('Review the saved additional provider headers.');
            }
            $headers[] = $name . ': ' . $value;
            if ($value !== '') {
                $credentials[] = $value;
            }
        }
    }

    $timeout = max(1, min(120, (int) $provider['timeout_seconds']));
    $response = '';
    $tooLarge = false;
    $options = [
        CURLOPT_URL => $url,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROXY => '',
        CURLOPT_NOPROXY => '*',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
        CURLOPT_RESOLVE => [$destination['host'] . ':443:' . $pinnedAddress],
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT => $payload === null ? min(12, $timeout) : $timeout,
        CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$response, &$tooLarge): int {
            if (strlen($response) + strlen($chunk) > 1048576) {
                $tooLarge = true;
                return 0;
            }
            $response .= $chunk;
            return strlen($chunk);
        },
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        unset($options[CURLOPT_PROTOCOLS]);
        $options[CURLOPT_PROTOCOLS_STR] = 'https';
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    $options[CURLOPT_HTTPHEADER] = $headers;
    $curl = curl_init();
    if ($curl === false || !curl_setopt_array($curl, $options)) {
        throw new ChatProviderError('The server could not initialize a secure provider connection.');
    }
    $ok = curl_exec($curl);
    $number = curl_errno($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    unset($curl);

    if ($ok === false) {
        if ($tooLarge) {
            throw new ChatProviderError('The provider response was too large.');
        }
        throw new ChatProviderError($number === CURLE_OPERATION_TIMEDOUT
            ? 'The provider timed out. Check the provider before retrying.'
            : 'The provider could not be reached securely. Check the URL and provider availability.');
    }
    $result = json_decode($response, true, 32);
    if ($status < 200 || $status >= 300) {
        if ($status === 401 || $status === 403) {
            throw new ChatProviderError('The provider rejected authentication. Check the API key and account access.');
        }
        if ($status === 429) {
            throw new ChatProviderError('The provider rate limit was reached. Wait before retrying.');
        }
        if ($status === 402) {
            throw new ChatProviderError('The provider rejected the request because of account billing or limits.');
        }
        if (in_array($result['error']['code'] ?? '', ['model_not_found', 'invalid_model', 'unsupported_model'], true)) {
            throw new ChatProviderError('The provider does not recognize the selected model or your account cannot use it.');
        }
        if ($payload === null && in_array($status, [404, 405, 501], true)) {
            throw new ChatModelListUnsupported('The model list endpoint is unavailable. Check its path or leave it blank if your provider does not support discovery.');
        }
        if ($status >= 500) {
            throw new ChatProviderError('The provider is temporarily unavailable.');
        }
        if ($status >= 300 && $status < 400) {
            throw new ChatProviderError('The provider redirected the request. Save its direct HTTPS URL.');
        }
        if ($status === 404 || $status === 405) {
            throw new ChatProviderError('The provider could not find the chat endpoint or model. Check both saved values.');
        }
        throw new ChatProviderError($payload === null
            ? 'The provider rejected the model list request (HTTP ' . $status . '). Check the saved path and account access.'
            : 'The provider rejected the request. Check the saved model and supported parameters.');
    }
    if (!is_array($result)) {
        throw new ChatProviderError('The provider returned an unreadable response.');
    }
    $content = $result['choices'][0]['message']['content'] ?? null;
    if ($payload !== null && $key !== '' && is_string($content) && strpos($content, $key) !== false) {
        throw new ChatProviderError('The provider returned an unsafe script response.');
    }
    if ($payload === null && is_array($result['data'] ?? null)) {
        foreach ($result['data'] as $item) {
            foreach (['id', 'name', 'display_name'] as $field) {
                $value = $item[$field] ?? null;
                foreach (is_string($value) ? $credentials : [] as $credential) {
                    if (strpos($value, $credential) !== false) {
                        throw new ChatProviderError('The provider returned credentials in its model data.');
                    }
                }
            }
        }
    }
    return $result;
}

function chat_model_catalog(array $provider): array
{
    if ($provider['models_endpoint'] === '' || rtrim($provider['models_endpoint'], '/') === rtrim($provider['endpoint'], '/')) {
        throw new ChatModelListUnsupported('Save a separate model list path in Advanced Settings to use discovery.');
    }
    $result = chat_request($provider, $provider['models_endpoint']);
    if (!isset($result['data']) || !is_array($result['data']) || array_values($result['data']) !== $result['data']) {
        throw new ChatProviderError('The provider did not return a model list.');
    }
    $models = [];
    foreach ($result['data'] as $item) {
        $id = $item['id'] ?? null;
        if (!is_string($id) || $id === '' || trim($id) !== $id || mb_strlen($id, 'UTF-8') > 160
            || preg_match('/[\x00-\x1f\x7f]/', $id) || isset($models[$id])) {
            continue;
        }
        $name = $item['display_name'] ?? $item['name'] ?? '';
        $name = is_string($name) ? trim($name) : '';
        $models[$id] = [
            'id' => $id,
            'name' => mb_substr($name === '' || preg_match('/[\x00-\x1f\x7f]/', $name) ? $id : $name, 0, 100, 'UTF-8'),
        ];
    }
    if ($result['data'] && !$models) {
        throw new ChatProviderError('The provider returned an invalid model list.');
    }
    return $models;
}

function chat_provider_models(array $provider): array
{
    return array_column(chat_model_catalog($provider), 'id');
}

function chat_model_cache_key(array $provider): string
{
    return hash('sha256', serialize($provider));
}
