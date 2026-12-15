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
try {
    $db = main_database();
    $providerId = setting_integer('provider_id', 'AI provider', 1, 4294967295);
    $provider = chat_provider($db, $providerId);
    $request = campaign_script_request($db, $providerId);
    if ($provider['models_endpoint'] !== '') {
        try {
            if (!in_array($request['payload']['model'], chat_provider_models($provider), true)) {
                throw new InvalidArgumentException('The selected model was not found in the provider model list. Check its ID and account access.');
            }
        } catch (ChatModelListUnsupported $exception) {
            // Some compatible providers validate the model only when accepting the generation request.
        }
    }
    $sceneDuration = setting_integer('scene_duration', 'Scene duration', 1, 90, true);
    if ($sceneDuration !== null) {
        $scene = setting_text('scene_context', 'Scene context', 4000);
        $request['payload']['messages'][0]['content'] .= ' This is an individual scene revision. Return exactly one scene lasting '
            . $sceneDuration . ' seconds, with the same JSON structure and a script string containing only that scene’s narration.';
        $request['payload']['messages'][1]['content'] .= "\nScene to revise: " . $scene;
    }
    $usage = reserve_script_usage($db, $providerId, setting_integer('model_id', 'AI model', 1, 4294967295), $request['payload']);
    try {
        $response = chat_request($provider, $provider['endpoint'], $request['payload']);
    } catch (ChatProviderError $exception) {
        fail_script_usage($db, $usage, $exception->uncertain);
        throw $exception;
    } catch (Throwable $exception) {
        fail_script_usage($db, $usage, true);
        throw $exception;
    }
    settle_script_usage($db, $usage, $response);
    $generated = read_generated_storyboard($response, $sceneDuration ?? $request['duration'], $sceneDuration === null ? 2 : 1);
    if ($sceneDuration !== null && count($generated['scenes']) !== 1) {
        throw new ChatProviderError('The provider did not return one replacement scene.');
    }
    $result += $generated;
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $result['error'] = $exception->getMessage();
} catch (ChatProviderError $exception) {
    http_response_code(502);
    $result['error'] = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('CreativeOps script generation unavailable (' . get_class($exception) . ').');
    $result['error'] = 'Script generation is currently unavailable. Your draft has been kept.';
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
