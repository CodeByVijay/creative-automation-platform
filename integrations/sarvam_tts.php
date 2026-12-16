<?php
require_once __DIR__ . '/openai_chat.php'; // Reuse the outbound header validation rules.

final class SarvamError extends RuntimeException
{
    public function __construct(string $message, public string $diagnostic, public bool $uncertain = true)
    {
        parent::__construct($message);
    }
}

function sarvam_request(array $provider, array $payload): array
{
    $path = $provider['endpoint'];
    if ($provider['base_url'] === '' || $path === '' || !valid_provider_path($path) || !function_exists('curl_init')) {
        throw new InvalidArgumentException('Check the provider URL, endpoint and PHP cURL extension.');
    }
    $url = rtrim($provider['base_url'], '/') . $path;
    $destination = public_https_destination($url, 'Voice provider API URL');
    $ip = $destination['addresses'][0];
    foreach ($destination['addresses'] as $address) {
        if (!str_contains($address, ':')) {
            $ip = $address;
            break;
        }
    }
    $ip = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;

    $method = $provider['auth_method'];
    $authName = $provider['auth_name'];
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    $secretValues = [];
    try {
        $key = $method === 'none' ? '' : decrypted_setting($provider['api_key'] ?? '', 'provider-key');
        $extra = $provider['headers'] === null ? null : json_decode(decrypted_setting($provider['headers'], 'provider-headers'));
    } catch (RuntimeException $error) {
        throw new InvalidArgumentException('Save the voice provider credentials again before generating.');
    }
    if ($method !== 'none') {
        if ($key === '' || preg_match('/[\x00-\x20\x7f]/', $key)) {
            throw new InvalidArgumentException('Save a valid API key for this voice provider.');
        }
        if ($method === 'bearer') {
            $headers[] = 'Authorization: Bearer ' . $key;
        } elseif ($method === 'header' && chat_header_allowed($authName)) {
            $headers[] = $authName . ': ' . $key;
        } else {
            throw new InvalidArgumentException('Review the voice provider authentication settings.');
        }
        $secretValues[] = $key;
    }
    if ($provider['headers'] !== null) {
        if (!is_object($extra)) {
            throw new InvalidArgumentException('Review the saved additional voice provider headers.');
        }
        foreach ($extra as $name => $value) {
            if (!chat_header_allowed($name) || ($method === 'header' && strcasecmp($name, $authName) === 0)
                || !is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new InvalidArgumentException('Review the saved additional voice provider headers.');
            }
            $headers[] = $name . ': ' . $value;
            if ($value !== '') $secretValues[] = $value;
        }
    }

    $timeout = max(1, min(120, (int) $provider['timeout_seconds']));
    $body = '';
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
        CURLOPT_RESOLVE => [$destination['host'] . ':443:' . $ip],
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
            if (strlen($body) + strlen($chunk) > 32 * 1024 * 1024) {
                $tooLarge = true;
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        unset($options[CURLOPT_PROTOCOLS]);
        $options[CURLOPT_PROTOCOLS_STR] = 'https';
    }
    $curl = curl_init();
    if ($curl === false || !curl_setopt_array($curl, $options)) {
        throw new SarvamError('The server could not initialize the voice provider connection.', 'curl_init', false);
    }
    $success = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $errno = curl_errno($curl);
    unset($curl);

    if ($success === false) {
        if ($tooLarge) throw new SarvamError('The provider returned too much audio.', 'response_limit');
        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            throw new SarvamError('The voice provider timed out. Check API Usage before requesting another clip.', 'timeout');
        }
        $beforeRequest = in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT,
            CURLE_SSL_CONNECT_ERROR, CURLE_PEER_FAILED_VERIFICATION], true);
        throw new SarvamError('The server could not communicate securely with the voice provider.', 'curl_' . $errno, !$beforeRequest);
    }
    if ($status < 200 || $status >= 300) {
        $message = match ($status) {
            400, 422 => 'The provider rejected the voice, language, or generation settings. Check the Voice Library.',
            401, 403 => 'The provider rejected authentication. Check its API key and account access.',
            402 => 'The voice provider account may need credits.',
            429 => 'The provider rate limit was reached. Wait before making another request.',
            500, 503 => 'The voice provider is temporarily unavailable. Check API Usage before requesting another clip.',
            default => 'The voice provider rejected the request.',
        };
        throw new SarvamError($message . ' (HTTP ' . $status . ')', 'http_' . $status,
            $status >= 500 || $status === 408);
    }
    $data = json_decode($body, true, 12);
    if (!is_array($data)) {
        throw new SarvamError('The voice provider returned an unreadable response.', 'invalid_json');
    }
    $id = $data['request_id'] ?? null;
    if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/', $id)
        || in_array($id, $secretValues, true)) {
        $id = null;
    }
    return ['request_id' => $id, 'audios' => $data['audios'] ?? null];
}
