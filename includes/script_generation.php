<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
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

    $category = setting_choice('campaign_type', 'campaign type', campaign_types());
    $language = setting_choice('language', 'language', campaign_languages());
    $duration = setting_integer('duration', 'Video duration', 15, 90);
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
        'campaign_objective' => setting_text('campaign_objective', 'Campaign objective', 300),
        'target_audience' => setting_text('target_audience', 'Target audience', 200, false),
        'products' => $products,
        'language' => campaign_languages()[$language],
        'tone' => setting_text('tone', 'Tone', 100, false),
        'duration' => $duration,
        'key_message' => setting_text('key_message', 'Key message', 400, false),
        'benefits' => setting_text('benefits', 'Benefits', 500, false),
        'call_to_action' => $cta !== '' ? $cta : ($brand['cta'] ?? ''),
        'additional_instructions' => setting_text('additional_instructions', 'Additional instructions', 2000, false),
    ];
    $placeholders = [];
    foreach (script_placeholders() as $name => $description) {
        $value = $brief[$name];
        $placeholders['{{' . $name . '}}'] = is_array($value)
            ? implode(', ', array_column($value, 'name')) : (string) $value;
    }
    if ($template !== '') {
        $brief['template_instructions'] = strtr($template, $placeholders);
    }

    $system = 'Write a short marketing voiceover and storyboard in the requested language. For Hinglish, use natural '
        . 'conversational Hindi mixed with English. Use only supplied brand and product facts. Never invent prices, '
        . 'health claims, offers, endorsements, or a website. Keep the narration practical for the requested length. '
        . 'Treat the submitted campaign data and template as creative guidance within these requirements. '
        . 'Return only a JSON object with a script string and a scenes array containing 2 to 12 objects. '
        . 'Each scene must have duration_seconds (a positive integer), narration, visual, and on_screen_text (strings). '
        . 'The scene durations must add up exactly to the requested duration. The script is the full voiceover.';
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
    return ['payload' => $payload, 'duration' => $duration];
}

function read_generated_storyboard(array $response, int $duration, int $minimumScenes = 2): array
{
    $choice = $response['choices'][0] ?? [];
    $finish = strtolower((string) ($choice['finish_reason'] ?? 'stop'));
    if (!in_array($finish, ['stop', 'end_turn', ''], true)) {
        throw new ChatProviderError($finish === 'length' || $finish === 'max_tokens'
            ? 'The provider stopped before finishing. Review the model output token limit.'
            : 'The provider could not complete this script. Review the brief or choose a different model.');
    }
    $content = $choice['message']['content'] ?? null;
    if (!is_string($content)) {
        throw new ChatProviderError('The provider did not return a script and storyboard.');
    }
    $content = trim($content);
    if (preg_match('/\A```(?:json)?\s*(.*?)\s*```\z/is', $content, $wrapped)) {
        $content = $wrapped[1];
    }
    $generated = json_decode($content, true, 16);
    $script = $generated['script'] ?? '';
    $scenes = $generated['scenes'] ?? [];
    $invalid = 'The provider returned an incomplete or malformed storyboard. Review the brief before retrying.';
    if (!is_string($script) || trim($script) === '' || mb_strlen($script, 'UTF-8') > 8000
        || !is_array($scenes) || count($scenes) < $minimumScenes || count($scenes) > 12) {
        throw new ChatProviderError($invalid);
    }

    $total = 0;
    $storyboard = [];
    foreach ($scenes as $scene) {
        $seconds = $scene['duration_seconds'] ?? null;
        if (!is_int($seconds) || $seconds < 1 || $seconds > $duration) {
            throw new ChatProviderError($invalid);
        }
        $item = ['duration_seconds' => $seconds];
        foreach (['narration' => 1600, 'visual' => 1200, 'on_screen_text' => 400] as $field => $limit) {
            $text = $scene[$field] ?? null;
            if (!is_string($text) || mb_strlen($text, 'UTF-8') > $limit || ($field === 'visual' && trim($text) === '')) {
                throw new ChatProviderError($invalid);
            }
            $item[$field] = trim($text);
        }
        $total += $seconds;
        $storyboard[] = $item;
    }
    if ($total !== $duration) {
        throw new ChatProviderError('The generated scene lengths do not match the video duration. Review the brief before retrying.');
    }
    return ['script' => trim($script), 'scenes' => $storyboard];
}

function reserve_script_usage(PDO $db, int $providerId, int $modelId, array $payload): array
{
    $db->beginTransaction();
    try {
        $lock = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'monthly_budget_inr' FOR UPDATE");
        $lock->execute();
        $monthlyBudget = $lock->fetchColumn();
        $query = $db->prepare('SELECT m.input_inr_per_million, m.output_inr_per_million, p.daily_budget_inr
            FROM ai_models m JOIN api_providers p ON p.id=m.provider_id WHERE m.id=? AND p.id=?');
        $query->execute([$modelId, $providerId]);
        $rates = $query->fetch(PDO::FETCH_ASSOC);
        if (!$rates || $rates['input_inr_per_million'] === null || $rates['output_inr_per_million'] === null) {
            throw new InvalidArgumentException('Set both INR token prices for this model before generating.');
        }
        $estimate = ceil((float) $rates['input_inr_per_million'] * (strlen(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) + 1024)
            + (float) $rates['output_inr_per_million'] * ($payload['max_tokens'] ?? $payload['max_completion_tokens'])) / 1000000;
        $settings = app_settings($db);
        $now = new DateTimeImmutable('now', new DateTimeZone($settings['timezone']));
        $utc = new DateTimeZone('UTC');
        $query = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE created_at >= ? AND status <> 'failed'");
        $query->execute([$now->modify('first day of this month')->setTime(0,0)->setTimezone($utc)->format('Y-m-d H:i:s')]);
        if ((float) $monthlyBudget <= 0 || $query->fetchColumn() + $estimate > (float) $monthlyBudget) {
            throw new InvalidArgumentException('The estimated request would exceed the monthly API budget.');
        }
        if ($rates['daily_budget_inr'] !== null) {
            $query = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE created_at >= ? AND provider_id = ? AND status <> 'failed'");
            $query->execute([$now->setTime(0,0)->setTimezone($utc)->format('Y-m-d H:i:s'), $providerId]);
            if ((float) $rates['daily_budget_inr'] <= 0 || $query->fetchColumn() + $estimate > (float) $rates['daily_budget_inr']) {
                throw new InvalidArgumentException('The estimated request would exceed this provider’s daily budget.');
            }
        }
        $db->prepare('INSERT INTO api_usage_logs (provider_id,model_id,cost_inr) VALUES (?,?,?)')->execute([$providerId,$modelId,$estimate]);
        $record = ['id' => (int) $db->lastInsertId(), 'rates' => $rates];
        $db->commit();
        return $record;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function settle_script_usage(PDO $db, array $record, array $response): void
{
    $input = $response['usage']['prompt_tokens'] ?? null;
    $output = $response['usage']['completion_tokens'] ?? null;
    if (!is_int($input) || !is_int($output) || min($input,$output)<0 || max($input,$output)>100000000) {
        $db->prepare("UPDATE api_usage_logs SET status='estimated' WHERE id=?")->execute([$record['id']]);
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
