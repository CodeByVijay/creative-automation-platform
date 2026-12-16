<?php
require_once __DIR__ . '/../includes/script_generation.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
require_csrf();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
$token = post_value('generation_token');
if (post_value('confirmed') !== '1' || ($_SESSION['generation_tokens'][$token] ?? 0) <= time()) {
    http_response_code(409);
    echo json_encode(['error' => 'This request expired or was already submitted. Reload the wizard before generating again.']);
    exit;
}

// Consume the approval before calling the provider. A repeated submission cannot generate twice.
unset($_SESSION['generation_tokens'][$token]);
$result = ['generation_token' => new_generation_token()];
session_write_close();
$stage = 'request_setup';
$diagnostic = [];
try {
    $db = main_database();
    $providerId = setting_integer('provider_id', 'AI provider', 1, 4294967295);
    $provider = chat_provider($db, $providerId);
    $request = campaign_script_request($db, $providerId);
    if ($provider['models_endpoint'] !== '') {
        $stage = 'model_discovery';
        try {
            if (!in_array($request['payload']['model'], chat_provider_models($provider, $diagnostic), true)) {
                throw new InvalidArgumentException('The selected model was not found in the provider model list. Check its ID and account access.');
            }
        } catch (ChatModelListUnsupported $exception) {
            // Some compatible providers validate the model only when accepting the generation request.
        }
    }
    $diagnostic = [];
    $stage = 'usage_reservation';
    $usage = reserve_script_usage($db, $providerId, setting_integer('model_id', 'AI model', 1, 4294967295), $request['payload']);
    ignore_user_abort(true);
    $stage = 'completion_request';
    try {
        $response = chat_request($provider, $provider['endpoint'], $request['payload'], $diagnostic);
    } catch (InvalidArgumentException $exception) {
        fail_script_usage($db, $usage);
        throw $exception;
    } catch (ChatProviderError $exception) {
        if (($diagnostic['stage'] ?? '') === 'response_safety') {
            settle_script_usage($db, $usage, $diagnostic['tokens']);
        } else {
            fail_script_usage($db, $usage, $exception->uncertain);
        }
        throw $exception;
    } catch (Throwable $exception) {
        fail_script_usage($db, $usage, true);
        throw $exception;
    }
    $stage = 'usage_reconciliation';
    unset($diagnostic['stage']);
    settle_script_usage($db, $usage, $diagnostic['tokens']);
    $stage = 'storyboard_response';
    $result += read_generated_storyboard($response, $request['duration'], $request['minimum_scenes'], $request['maximum_scenes'], $diagnostic);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $result['error'] = $exception->getMessage();
} catch (ChatProviderError $exception) {
    http_response_code(502);
    $result['error'] = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    $result['error'] = 'Script generation is currently unavailable. Your draft has been kept.';
}
if (isset($result['error'])) {
    $failure = $diagnostic['stage'] ?? $stage;
    $result['title'] = match ($failure) {
        'provider_connection' => 'AI Script Provider Unavailable',
        'provider_http' => $diagnostic['http_status'] >= 500 ? 'AI Script Provider Unavailable' : 'Provider Request Rejected',
        'truncated_output', 'response_size' => 'Script Output Cut Short',
        'response_json', 'storyboard_json' => 'Malformed JSON Response',
        'storyboard_validation' => 'Storyboard Validation Failed',
        'response_structure', 'completion_status', 'response_safety' => 'Incomplete Script Response',
        default => http_response_code() === 422 ? 'Check Script Generation Settings' : 'Script Generation Unavailable',
    };
    $result['diagnostic'] = ['operation' => $stage, 'stage' => $failure] + $diagnostic + [
        'http_status' => null, 'request_id' => null, 'finish_reason' => null,
        'tokens' => ['input' => null, 'output' => null, 'total' => null],
    ];
    error_log('CreativeOps script generation failure ' . json_encode($result['diagnostic'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
