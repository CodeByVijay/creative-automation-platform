<?php
require_once __DIR__ . '/../integrations/openai_chat.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
require_csrf();
header('Content-Type: application/json; charset=UTF-8');
$db = main_database();
$id = record_id();

try {
    $provider = chat_provider($db, $id, false);
    $key = chat_model_cache_key($provider);
    $catalogs = array_filter($_SESSION['model_catalogs'] ?? [], static function (array $catalog): bool {
        return $catalog['expires'] > time();
    });
    $catalog = $catalogs[$id] ?? null;
    if (post_value('refresh') === '1' || ($catalog['key'] ?? '') !== $key) {
        unset($catalogs[$id]);
        $_SESSION['model_catalogs'] = $catalogs;
        $catalog = ['models' => chat_model_catalog($provider), 'key' => $key, 'expires' => time() + 300];
        $catalogs[$id] = $catalog;
        $_SESSION['model_catalogs'] = array_slice($catalogs, -3, null, true);
    }

    $query = $db->prepare('SELECT model_code FROM ai_models WHERE provider_id = ?');
    $query->execute([$id]);
    $configured = array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);
    $models = [];
    foreach ($catalog['models'] as $model) {
        $models[] = $model + ['configured' => isset($configured[$model['id']])];
    }
    echo json_encode(['models' => $models], JSON_THROW_ON_ERROR);
} catch (ChatModelListUnsupported $exception) {
    http_response_code(422);
    echo json_encode(['error' => $exception->getMessage(), 'unsupported' => true]);
} catch (ChatProviderError $exception) {
    http_response_code(502);
    echo json_encode(['error' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    echo json_encode(['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('CreativeOps model discovery failed (' . get_class($exception) . ').');
    http_response_code(503);
    echo json_encode(['error' => 'Studio could not read the model list. Check the saved credentials and try again.']);
}
