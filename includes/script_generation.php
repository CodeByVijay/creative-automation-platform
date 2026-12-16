<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/api_budget.php';
require_once __DIR__ . '/marketing_prompt.php';
require_once __DIR__ . '/script_drafts.php';
require_once __DIR__ . '/voiceover.php';
require_once __DIR__ . '/../integrations/openai_chat.php';
require_once __DIR__ . '/../config/product_database.php';

function new_generation_token(): string
{
    $tokens = array_filter($_SESSION['generation_tokens'] ?? [], function (int $expires): bool {
        return $expires > time();
    });
    $token = bin2hex(random_bytes(24));
    $tokens[$token] = time() + 1800;
    $_SESSION['generation_tokens'] = array_slice($tokens, -8, null, true);
    return $token;
}

function selected_campaign_products(?array $source): array
{
    $ids = $_POST['products'] ?? [];
    if (!is_array($ids) || count($ids) > 5) {
        throw new InvalidArgumentException('Choose up to five products for the campaign.');
    }
    foreach ($ids as $id) {
        if (!is_string($id) || $id === '' || strlen($id) > 128 || strpos($id, "\0") !== false) {
            throw new InvalidArgumentException('Choose valid catalog products.');
        }
    }
    if (!$ids) {
        return [];
    }
    if (empty($source['active'])) {
        throw new InvalidArgumentException('The product source is unavailable. You can generate without selected products.');
    }
    $ids = array_values(array_unique($ids));
    try {
        $products = product_catalog($source, count($ids), null, $ids);
    } catch (Throwable $exception) {
        throw new InvalidArgumentException('The product source is unavailable. You can generate without selected products.');
    }

    $selected = [];
    foreach ($products as $product) {
        if (!in_array((string) $product['id'], $ids, true)) {
            continue;
        }
        // Send only brief-relevant catalog fields for items explicitly chosen in the wizard.
        $details = array_intersect_key($product, array_flip(['name', 'description', 'category', 'price', 'weight', 'quantity']));
        $selected[(string) $product['id']] = array_map(function ($value): string {
            return mb_substr(trim((string) $value), 0, 500, 'UTF-8');
        }, $details);
    }
    if (count($selected) !== count($ids)) {
        throw new InvalidArgumentException('A selected product is no longer available. Update the product selection.');
    }
    return array_values($selected);
}

function campaign_script_request(PDO $db, int $providerId): array
{
    $modelId = setting_integer('model_id', 'AI model', 1, 4294967295);
    $modelQuery = $db->prepare('SELECT model_code, temperature, max_output_tokens, token_limit_param
        FROM ai_models WHERE id = ? AND provider_id = ? AND active = 1');
    $modelQuery->execute([$modelId, $providerId]);
    $model = $modelQuery->fetch(PDO::FETCH_ASSOC);
    if (!$model || $model['model_code'] === '' || !isset(chat_token_limit_parameters()[$model['token_limit_param']])
        || (int) $model['max_output_tokens'] < 100 || (int) $model['max_output_tokens'] > 8000) {
        throw new InvalidArgumentException('Select an active model configured for this script provider.');
    }

    $objective = trim(campaign_objective(post_value('campaign_objective')));
    if ($objective === '') {
        throw new InvalidArgumentException('Enter a Campaign Idea / Objective before generating.');
    }
    $category = setting_choice('campaign_type', 'campaign type', campaign_types());
    $language = setting_choice('language', 'language', campaign_languages());
    $duration = setting_integer('duration', 'Video duration', 15, 90);
    $sceneDuration = setting_integer('scene_duration', 'Scene duration', 1, 90, true);
    $targetDuration = $sceneDuration ?? $duration;
    $minimumScenes = $sceneDuration === null ? 2 : 1;
    $maximumScenes = $sceneDuration === null ? 12 : 1;
    $defaults = app_settings($db);
    $defaultVoiceId = (int) ($defaults['default_tts_voice'] ?? 0);
    $voice = $defaultVoiceId ? script_default_voice(voiceover_choices($db), $defaultVoiceId) : null;
    $profile = script_narration_profiles($voice)[$language];
    $minimumWords = max(1, (int) round($targetDuration * $profile['min_wpm'] * $profile['pace'] / 60));
    $maximumWords = max($minimumWords, (int) round($targetDuration * $profile['max_wpm'] * $profile['pace'] / 60));
    $marketingPrompt = marketing_prompt_template($db, $defaults)['instructions'] ?? recommended_marketing_prompt();
    $templateId = setting_integer('template_id', 'Prompt template', 1, 4294967295, true);
    $template = '';
    if ($templateId !== null) {
        $query = $db->prepare('SELECT instructions FROM prompt_templates WHERE id = ? AND campaign_type = ? AND active = 1');
        $query->execute([$templateId, $category]);
        $template = $query->fetchColumn();
        if ($template === false) {
            throw new InvalidArgumentException('Select an active template for this campaign type.');
        }
    }

    $brandQuery = $db->prepare('SELECT business_name, website_url, cta FROM brand_settings WHERE id = 1');
    $brandQuery->execute();
    $brand = $brandQuery->fetch(PDO::FETCH_ASSOC) ?: [];
    $source = product_source($db);
    $products = selected_campaign_products($source);
    $cta = setting_text('call_to_action', 'Call to action', 100, false);
    $brief = [
        'business_name' => $brand['business_name'] ?? '',
        'business_website' => ($brand['website_url'] ?? '') ?: ($source['website_url'] ?? ''),
        'campaign_name' => setting_text('campaign_name', 'Campaign name', 120, false),
        'campaign_type' => campaign_types()[$category],
        'campaign_objective' => $objective,
        'target_audience' => setting_text('target_audience', 'Target audience', 200, false),
        'products' => $products,
        'language' => campaign_languages()[$language],
        'language_code' => $language,
        'writing_system' => $profile['script'],
        'tone' => setting_text('tone', 'Tone', 100, false),
        'duration' => $targetDuration,
        'key_message' => setting_text('key_message', 'Key message', 400, false),
        'benefits' => setting_text('benefits', 'Benefits', 500, false),
        'call_to_action' => $cta !== '' ? $cta : ($brand['cta'] ?? ''),
        'additional_instructions' => setting_text('additional_instructions', 'Additional instructions', 2000, false),
        'narration_target' => [
            'minimum_words' => $minimumWords,
            'maximum_words' => $maximumWords,
            'voice_pace_multiplier' => $profile['pace'],
        ],
    ];
    if ($profile['max_chars'] > 0) {
        $brief['narration_target']['voice_character_limit'] = $profile['max_chars'];
    }
    $placeholders = [];
    foreach (script_placeholders() as $name => $description) {
        $value = $brief[$name] ?? $brief['narration_target'][$name];
        $placeholders['{{' . $name . '}}'] = is_array($value)
            ? implode(', ', array_column($value, 'name')) : (string) $value;
    }
    if ($template !== '') {
        $brief['template_instructions'] = strtr($template, $placeholders);
    }
    if ($sceneDuration !== null) {
        $brief['scene_revision'] = [
            'campaign_duration_seconds' => $duration,
            'duration_seconds' => $sceneDuration,
            'current_scene' => setting_text('scene_context', 'Scene context', 4000),
        ];
    }

    $system = 'The selected language is ' . $brief['language'] . ' and its primary writing system is ' . $profile['script'] . '. '
        . 'The supplied narration target is ' . $minimumWords . '–' . $maximumWords . ' spoken words in ' . $targetDuration . ' seconds. '
        . ($profile['max_chars'] > 0 ? 'The full script must fit within the configured voice limit of ' . $profile['max_chars'] . ' characters. ' : '')
        . 'Use the campaign brief as source material. Apply its template instructions as campaign-specific guidance '
        . 'within the selected language, timing, default marketing guidance and output contract. '
        . 'Return one valid JSON object using the exact keys "script" and "scenes". Do not include Markdown or commentary. '
        . '"script" is the non-empty full voiceover (at most 8000 characters). "scenes" is a JSON array of '
        . ($sceneDuration === null ? '2 to 12 scene objects. ' : 'exactly one replacement scene object. The script is for this scene only. ')
        . 'Every scene must contain "duration_seconds" (a positive JSON integer with no quotes), '
        . '"narration" (string, at most 1600 characters), "visual" (non-empty string, at most 1200 characters), '
        . 'and "on_screen_text" (string, at most 400 characters). Use an empty string for silent narration or absent on-screen text. '
        . 'Optional "keywords" may contain English media search terms. The integer scene durations must add up to exactly '
        . $targetDuration . ' seconds. Check the keys, scene count and duration total before returning the JSON.'
        . "\n\n" . strtr($marketingPrompt, array_intersect_key($placeholders, array_flip([
            '{{language}}', '{{writing_system}}', '{{duration}}', '{{minimum_words}}', '{{maximum_words}}',
        ])));
    $payload = [
        'model' => $model['model_code'],
        $model['token_limit_param'] => (int) $model['max_output_tokens'],
        'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => json_encode($brief, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
        ],
    ];
    if ($model['temperature'] !== null) {
        $payload['temperature'] = (float) $model['temperature'];
    }
    return ['payload' => $payload, 'duration' => $targetDuration, 'minimum_scenes' => $minimumScenes, 'maximum_scenes' => $maximumScenes];
}

function read_generated_storyboard(array $response, int $duration, int $minimumScenes, int $maximumScenes, array &$diagnostic): array
{
    $diagnostic['stage'] = 'response_structure';
    $choice = $response['choices'][0] ?? [];
    $finish = $diagnostic['finish_reason'];
    if (in_array($finish, ['length', 'max_tokens', 'max_output_tokens'], true)) {
        $diagnostic['stage'] = 'truncated_output';
        throw new ChatProviderError('The provider reached its output limit. Review the model’s output token cap or try a shorter brief.');
    }
    $message = $choice['message'] ?? [];
    if (!in_array($finish, [null, 'stop', 'end_turn', 'stop_sequence'], true) || !empty($message['refusal'])) {
        $diagnostic['stage'] = 'completion_status';
        throw new ChatProviderError('The provider stopped without completing the script. Review the brief or choose a different model.');
    }
    $content = $message['content'] ?? null;
    if (is_array($content) && array_is_list($content) && $content) {
        $parts = [];
        foreach ($content as $part) {
            if (($part['type'] ?? null) !== 'text' || !is_string($part['text'] ?? null)) {
                $diagnostic['validation_errors'] = ['choices[0].message.content must contain text parts only.'];
                throw new ChatProviderError('The provider returned an unsupported message format. Check that the model supports text chat completions.');
            }
            $parts[] = $part['text'];
        }
        $content = implode('', $parts);
    }
    if (!is_string($content) || trim($content, " \t\r\n") === '') {
        $diagnostic['validation_errors'] = ['choices[0].message.content must contain non-empty text.'];
        throw new ChatProviderError('The provider returned no script text. Check that the model supports text chat completions.');
    }
    $content = trim($content, " \t\r\n");
    if (preg_match('/\A```(?:json)?[ \t\r\n]*(.*?)[ \t\r\n]*```\z/is', $content, $wrapped)) {
        $content = $wrapped[1];
    }
    $diagnostic['stage'] = 'storyboard_json';
    try {
        $generated = json_decode($content, false, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        $diagnostic['validation_errors'] = [$exception->getMessage()];
        throw new ChatProviderError('The script response could not be read as JSON. Check the prompt template and retry.');
    }

    $diagnostic['stage'] = 'storyboard_validation';
    $invalid = 'The provider returned a storyboard that did not meet the required format. See the validation details before retrying.';
    if (!$generated instanceof stdClass) {
        $diagnostic['validation_errors'] = ['The response must be a JSON object.'];
        throw new ChatProviderError($invalid);
    }
    $errors = [];
    $script = $generated->script ?? null;
    if (!is_string($script) || trim($script) === '' || mb_strlen($script, 'UTF-8') > 8000) {
        $errors[] = 'script must be a non-empty string of at most 8000 characters.';
    }
    $scenes = $generated->scenes ?? null;
    if (!is_array($scenes) || count($scenes) < $minimumScenes || count($scenes) > $maximumScenes) {
        $errors[] = $minimumScenes === $maximumScenes
            ? 'scenes must be a JSON array containing exactly one scene.'
            : "scenes must be a JSON array containing $minimumScenes to $maximumScenes scenes.";
        $diagnostic['validation_errors'] = $errors;
        throw new ChatProviderError($invalid);
    }
    $total = 0;
    $validDurations = true;
    $storyboard = [];
    foreach ($scenes as $index => $scene) {
        $label = 'Scene ' . ($index + 1);
        if (!$scene instanceof stdClass) {
            $errors[] = "$label must be a JSON object.";
            $validDurations = false;
            continue;
        }
        $seconds = $scene->duration_seconds ?? null;
        if (!is_int($seconds) || $seconds < 1 || $seconds > $duration) {
            $errors[] = "$label duration_seconds must be an integer between 1 and $duration.";
            $validDurations = false;
        } else {
            $total += $seconds;
        }
        $item = ['duration_seconds' => $seconds];
        foreach (['narration' => 1600, 'visual' => 1200, 'on_screen_text' => 400] as $field => $limit) {
            $text = $scene->$field ?? null;
            if (!is_string($text) || mb_strlen($text, 'UTF-8') > $limit) {
                $errors[] = "$label $field must be a string of at most $limit characters.";
                continue;
            }
            if ($field === 'visual' && trim($text) === '') {
                $errors[] = "$label visual must describe what to show.";
            }
            $item[$field] = trim($text);
        }
        $keywords = $scene->keywords ?? $scene->media_keywords ?? '';
        if (is_array($keywords)) $keywords = implode(', ', array_filter($keywords, 'is_string'));
        if (is_string($keywords) && $keywords !== '') $item['keywords'] = mb_substr(trim($keywords), 0, 255, 'UTF-8');
        $storyboard[] = $item;
    }
    if ($validDurations && $total !== $duration) {
        $errors[] = "Scene durations total $total seconds. The requested duration is $duration seconds.";
    }
    if ($errors) {
        $diagnostic['validation_errors'] = $errors;
        throw new ChatProviderError($invalid);
    }
    return ['script' => trim($script), 'scenes' => $storyboard];
}

function reserve_script_usage(PDO $db, int $providerId, int $modelId, array $payload): array
{
    $db->beginTransaction();
    try {
        $monthlyBudget = lock_api_budget($db);
        $query = $db->prepare('SELECT m.input_inr_per_million, m.output_inr_per_million, p.daily_budget_inr
            FROM ai_models m JOIN api_providers p ON p.id=m.provider_id WHERE m.id=? AND p.id=?');
        $query->execute([$modelId, $providerId]);
        $rates = $query->fetch(PDO::FETCH_ASSOC);
        if (!$rates || $rates['input_inr_per_million'] === null || $rates['output_inr_per_million'] === null) {
            throw new InvalidArgumentException('Set both INR token prices for this model before generating.');
        }
        $estimate = ceil((float) $rates['input_inr_per_million'] * (strlen(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) + 1024)
            + (float) $rates['output_inr_per_million'] * ($payload['max_tokens'] ?? $payload['max_completion_tokens'])) / 1000000;
        check_api_budget($db, $providerId, $estimate, $monthlyBudget, $rates['daily_budget_inr']);
        $db->prepare('INSERT INTO api_usage_logs (provider_id,model_id,cost_inr) VALUES (?,?,?)')->execute([$providerId,$modelId,$estimate]);
        $record = ['id' => (int) $db->lastInsertId(), 'rates' => $rates];
        $db->commit();
        return $record;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function settle_script_usage(PDO $db, array $record, array $tokens): void
{
    $input = $tokens['input'] ?? null;
    $output = $tokens['output'] ?? null;
    if ($input === null || $output === null) {
        $db->prepare("UPDATE api_usage_logs SET status='estimated', prompt_tokens=?, output_tokens=? WHERE id=?")
            ->execute([$input, $output, $record['id']]);
        return;
    }
    $cost = ($input * $record['rates']['input_inr_per_million'] + $output * $record['rates']['output_inr_per_million']) / 1000000;
    $db->prepare("UPDATE api_usage_logs SET status='measured', cost_inr=?, prompt_tokens=?, output_tokens=? WHERE id=?")
        ->execute([number_format($cost,8,'.',''),$input,$output,$record['id']]);
}

function fail_script_usage(PDO $db, array $record, bool $uncertain = false): void
{
    if ($uncertain) {
        $db->prepare("UPDATE api_usage_logs SET status='uncertain', prompt_tokens=NULL, output_tokens=NULL WHERE id=?")->execute([$record['id']]);
        return;
    }
    $db->prepare("UPDATE api_usage_logs SET status='failed', cost_inr=0, prompt_tokens=NULL, output_tokens=NULL WHERE id=?")->execute([$record['id']]);
}
