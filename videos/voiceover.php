<?php
require_once __DIR__ . '/../includes/voiceover.php';
$adminId = (int) require_admin()['id'];
$db = main_database();
header('Content-Type: application/json; charset=UTF-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
require_csrf();
$result = [];
try {
    $action = setting_choice('action', 'voiceover action', ['quote' => true, 'generate' => true, 'select' => true, 'history' => true]);
    if ($action === 'history' || $action === 'select') {
        $draftId = setting_integer('draft_id', 'Campaign', 1, 4294967295);
        if ($action === 'select') {
            $id = setting_integer('voiceover_id', 'Voiceover', 1, 4294967295);
            $db->beginTransaction();
            $query = $db->prepare('SELECT id FROM script_drafts WHERE id=? AND admin_id=? FOR UPDATE');
            $query->execute([$draftId, $adminId]);
            if (!$query->fetchColumn()) throw new InvalidArgumentException('Campaign could not be found.');
            $query = $db->prepare("SELECT id FROM voiceover_generations
                WHERE id=? AND draft_id=? AND admin_id=? AND kind='voiceover' AND status='ready'");
            $query->execute([$id, $draftId, $adminId]);
            if (!$query->fetchColumn()) throw new InvalidArgumentException('Choose a successful voiceover for this campaign.');
            $db->prepare("UPDATE voiceover_generations SET selected=0 WHERE draft_id=? AND selected=1")->execute([$draftId]);
            $db->prepare('UPDATE voiceover_generations SET selected=1 WHERE id=?')->execute([$id]);
            $db->commit();
        }
        if ($action === 'history') reconcile_interrupted_voiceovers($db, $adminId);
        $result['history'] = voiceover_history($db, $adminId, $draftId);
    } elseif ($action === 'quote') {
        $request = voiceover_request($db, $adminId, false);
        $quotes = array_filter($_SESSION['voiceover_quotes'] ?? [], static fn ($quote) => $quote['expires'] > time());
        $token = bin2hex(random_bytes(24));
        $quotes[$token] = ['hash' => hash('sha256', serialize($request)), 'expires' => time() + 300];
        $_SESSION['voiceover_quotes'] = array_slice($quotes, -8, null, true);
        $result = ['token' => $token, 'cost' => $request['cost'], 'characters' => $request['characters']];
    } else {
        $token = post_value('token');
        $quote = $_SESSION['voiceover_quotes'][$token] ?? null;
        unset($_SESSION['voiceover_quotes'][$token]);
        session_write_close();
        if (!$quote || $quote['expires'] <= time()) {
            http_response_code(409);
            throw new InvalidArgumentException('This approval expired or was already used. Review a new estimate before generating.');
        }
        $directory = voiceover_directory();
        if ((!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) || !is_writable($directory)) {
            throw new InvalidArgumentException('The server’s private audio storage is unavailable.');
        }
        reconcile_interrupted_voiceovers($db, $adminId);
        $db->beginTransaction();
        $budget = lock_api_budget($db);
        $request = voiceover_request($db, $adminId, true);
        if (!hash_equals($quote['hash'], hash('sha256', serialize($request)))) {
            http_response_code(409);
            throw new InvalidArgumentException('Your input or the provider configuration changed. Review a new estimate.');
        }
        $provider = $request['provider'];
        $voice = $request['voice'];
        $draftId = $request['draftId'];
        $versionId = $request['versionId'];
        $payload = $request['payload'];
        check_api_budget($db, (int) $provider['id'], (float) $request['cost'], $budget, $provider['daily_budget_inr']);
        if ($request['draft'] !== null) {
            $draftId = insert_script_draft($db, $adminId, $request['title'], 0);
            $versionId = insert_script_version($db, $draftId, $request['draft']);
        }
        $db->prepare('INSERT INTO api_usage_logs (provider_id,model_id,cost_inr) VALUES (?,NULL,?)')
            ->execute([$provider['id'], $request['cost']]);
        $usageId = (int) $db->lastInsertId();
        $name = bin2hex(random_bytes(16)) . '.' . $voice['output_format'];
        $parameters = $payload;
        unset($parameters['text']);
        $db->prepare('INSERT INTO voiceover_generations
            (admin_id,draft_id,script_version_id,usage_id,voice_id,provider_name,voice_name,model_code,voice_code,language,
             kind,narration,parameters,character_count,target_seconds,estimated_cost_inr,audio_format,audio_file)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
                $adminId, $draftId, $versionId, $usageId, $voice['id'], $provider['name'], $voice['name'], $voice['model_code'],
                $voice['voice_code'], $voice['language'], $request['kind'], $payload['text'], json_encode($parameters, JSON_THROW_ON_ERROR),
                $request['characters'], $request['duration'], $request['cost'], $voice['output_format'], $name,
            ]);
        $id = (int) $db->lastInsertId();
        $db->commit();
        ignore_user_abort(true);
        $result = ['id' => $id, 'draft_id' => $draftId, 'script_version_id' => $versionId];

        $requestId = null;
        $audio = null;
        try {
            $response = sarvam_request($provider, $payload);
            $requestId = $response['request_id'];
            $audio = save_voiceover_audio($response['audios'], $name, $voice['output_format'], (int) $voice['sample_rate']);
        } catch (Throwable $error) {
            $diagnostic = $error instanceof SarvamError ? $error->diagnostic : get_class($error);
            $billing = match (true) {
                $error instanceof InvalidArgumentException => 'failed',
                $error instanceof SarvamError && !$error->uncertain => 'failed',
                default => 'uncertain',
            };
            error_log('CreativeOps voiceover ' . $id . ' failed (' . $diagnostic . ').');
            settle_voiceover($db, $id, $usageId, null, $requestId, $diagnostic, $billing);
            throw $error;
        }
        try {
            settle_voiceover($db, $id, $usageId, $audio, $requestId, null, 'estimated');
        } catch (Throwable $error) {
            settle_voiceover($db, $id, $usageId, null, $requestId, 'recording_failed', 'uncertain');
            @unlink($directory . '/' . $name);
            throw $error;
        }
        $result += ['duration_seconds' => $audio['duration_seconds'], 'cost' => $request['cost']];
    }
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    if (http_response_code() !== 409) {
        http_response_code(match (true) {
            $error instanceof InvalidArgumentException => 422,
            $error instanceof SarvamError => 502,
            default => 503,
        });
    }
    if ($error instanceof InvalidArgumentException || $error instanceof SarvamError) {
        $result['error'] = $error->getMessage();
    } else {
        error_log('CreativeOps voiceover operation unavailable (' . get_class($error) . ').');
        $result['error'] = 'Voiceover is temporarily unavailable. Check the campaign history and API Usage.';
    }
}
echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
