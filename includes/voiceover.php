<?php
require_once __DIR__ . '/sarvam_config.php';
require_once __DIR__ . '/api_budget.php';
require_once __DIR__ . '/script_drafts.php';
require_once __DIR__ . '/voiceover_audio.php';

function voiceover_rate(array $voice, array $provider): ?string
{
    return $voice['inr_per_thousand_chars'] ?? ($provider['price_unit'] === 'per 1K chars' ? $provider['price_inr'] : null);
}

function voiceover_choices(PDO $db): array
{
    $query = $db->prepare("SELECT v.*, p.name AS provider_name, p.price_unit, p.price_inr
        FROM voice_configurations v JOIN api_providers p ON p.id=v.provider_id
        WHERE p.service_type='tts' AND p.tts_protocol='sarvam_rest' AND p.active=1 AND v.active=1
          AND v.tts_settings IS NOT NULL ORDER BY p.name, v.name");
    $query->execute();
    $choices = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $voice) {
        $settings = json_decode($voice['tts_settings'], true);
        $choices[] = array_intersect_key($voice, array_flip([
            'id', 'provider_id', 'provider_name', 'name', 'model_code', 'language', 'gender',
            'speed', 'pitch_min', 'pitch_max', 'temperature_min', 'temperature_max',
        ])) + [
            'price' => voiceover_rate($voice, $voice),
            'max_chars' => (int) $settings['max_chars'],
            'preview_sample' => $settings['preview_sample'],
            'loudness' => $settings['loudness'],
        ];
    }
    return $choices;
}

function voiceover_request(PDO $db, int $adminId, bool $lock): array
{
    $kind = setting_choice('kind', 'request type', ['preview' => true, 'voiceover' => true]);
    $voiceId = setting_integer('voice_id', 'Voice', 1, 4294967295);
    $lockSql = $lock ? ' LOCK IN SHARE MODE' : '';
    $query = $db->prepare('SELECT * FROM voice_configurations WHERE id=? AND active=1' . $lockSql);
    $query->execute([$voiceId]);
    $voice = $query->fetch(PDO::FETCH_ASSOC);
    $query = $db->prepare("SELECT * FROM api_providers WHERE id=? AND active=1 AND service_type='tts'
        AND tts_protocol='sarvam_rest'" . $lockSql);
    $query->execute([$voice['provider_id'] ?? 0]);
    $provider = $query->fetch(PDO::FETCH_ASSOC);
    if (!$provider || !$voice['tts_settings']) {
        throw new InvalidArgumentException('Choose an active voice configured for a compatible voice provider.');
    }
    validate_sarvam_voice($voice);
    $options = json_decode($voice['tts_settings'], true, 8, JSON_THROW_ON_ERROR);
    $rate = voiceover_rate($voice, $provider);
    if ($rate === null) {
        throw new InvalidArgumentException('Set the INR price per 1,000 characters in the Voice Library.');
    }
    if ($provider['auth_method'] !== 'none' && empty($provider['api_key'])) {
        throw new InvalidArgumentException('Save an API key for the voice provider.');
    }
    if ($voice['output_format'] === 'mp3' && voiceover_ffprobe() === null) {
        throw new InvalidArgumentException('MP3 requires FFprobe on this server. Choose WAV in the Voice Library.');
    }

    $limit = max(1, min(SARVAM_TEXT_LIMIT, (int) $options['max_chars']));
    $text = $kind === 'preview' ? $options['preview_sample'] : post_value('text');
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    $characters = mb_strlen($text, 'UTF-8');
    if ($characters < 1 || $characters > $limit || !mb_check_encoding($text, 'UTF-8')
        || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $text)) {
        throw new InvalidArgumentException('Enter valid narration with 1 to ' . $limit . ' characters.');
    }
    $duration = setting_integer('duration', 'Target duration', 15, 90);
    $draftId = setting_integer('draft_id', 'Campaign', 1, 4294967295, true);
    $versionId = setting_integer('script_version_id', 'Script version', 1, 4294967295, true);
    if ($kind === 'voiceover' && ($draftId === null || $versionId === null)) {
        throw new InvalidArgumentException('Review and approve the script in Step 2 before generating a voiceover.');
    }
    if ($draftId !== null) {
        $query = $db->prepare('SELECT id FROM script_drafts WHERE id=? AND admin_id=?' . $lockSql);
        $query->execute([$draftId, $adminId]);
        if (!$query->fetchColumn()) throw new InvalidArgumentException('Campaign could not be found.');
    }
    if ($versionId !== null) {
        $query = $db->prepare('SELECT content FROM script_versions WHERE id=? AND draft_id=?');
        $query->execute([$versionId, $draftId]);
        $content = $query->fetchColumn();
        if ($content === false) throw new InvalidArgumentException('Script version could not be found in this campaign.');
        if ($kind === 'voiceover') {
            $version = json_decode($content, true);
            $script = $version['script'] ?? null;
            if (empty($version['approved']) || !is_string($script)
                || trim(str_replace(["\r\n", "\r"], "\n", $script)) !== $text) {
                throw new InvalidArgumentException('Review and approve this narration in Step 2 before generating a voiceover.');
            }
        }
    }
    $payload = [
        'text' => $text,
        'language_code' => $voice['language'] === 'hinglish' ? 'hi-IN' : $voice['language'],
        'model' => $voice['model_code'],
        'speaker' => $voice['voice_code'],
        'pace' => (float) (setting_decimal('pace', 'Speaking speed', 0.5, 2, 2) ?? $voice['speed']),
        'speech_sample_rate' => (int) $voice['sample_rate'],
        'output_audio_codec' => $voice['output_format'],
        'enable_preprocessing' => (bool) $options['enable_preprocessing'],
    ];
    foreach (['pitch', 'temperature'] as $parameter) {
        if ($voice[$parameter . '_min'] !== null && $voice[$parameter . '_max'] !== null) {
            $value = setting_decimal($parameter, ucfirst($parameter), (float) $voice[$parameter . '_min'],
                (float) $voice[$parameter . '_max'], 2);
            if ($value !== null) $payload[$parameter] = (float) $value;
        }
    }
    $loudness = setting_decimal('loudness', 'Loudness', 0.1, 2.5, 2) ?? $options['loudness'];
    if ($loudness !== null) $payload['loudness'] = (float) $loudness;
    if ($options['dict_id'] !== '') $payload['dict_id'] = $options['dict_id'];
    $cost = number_format($characters * (float) $rate / 1000, 8, '.', '');
    return compact('kind', 'voiceId', 'voice', 'provider', 'payload', 'characters', 'duration', 'draftId', 'versionId', 'cost');
}

// A terminated PHP worker may leave a reservation and a partial file.
function reconcile_interrupted_voiceovers(PDO $db, int $adminId): void
{
    $condition = "v.admin_id=? AND v.status='pending' AND v.created_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE";
    $db->beginTransaction();
    try {
        $query = $db->prepare("SELECT v.audio_file FROM voiceover_generations v WHERE $condition FOR UPDATE");
        $query->execute([$adminId]);
        $files = $query->fetchAll(PDO::FETCH_COLUMN);
        if ($files) {
            $db->prepare("UPDATE voiceover_generations v JOIN api_usage_logs u ON u.id=v.usage_id
                SET v.status='failed', v.diagnostic='interrupted', v.audio_file=NULL, u.status='uncertain'
                WHERE $condition")->execute([$adminId]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    foreach ($files as $file) {
        if (is_string($file) && preg_match('/\A[a-f0-9]{32}\.(wav|mp3)\z/', $file)) {
            try {
                $path = voiceover_directory() . '/' . $file;
            } catch (InvalidArgumentException $error) {
                return;
            }
            if (is_file($path)) @unlink($path);
            if (is_file($path . '.tmp')) @unlink($path . '.tmp');
        }
    }
}

function voiceover_history(PDO $db, int $adminId, int $draftId): array
{
    $query = $db->prepare("SELECT v.id, v.script_version_id, v.voice_id, v.provider_name, v.voice_name,
        v.model_code, v.language, v.narration, v.parameters, v.character_count, v.target_seconds,
        v.estimated_cost_inr, v.status, v.audio_format, v.audio_bytes, v.duration_seconds,
        v.selected, v.created_at, u.status AS usage_status, u.cost_inr
        FROM voiceover_generations v JOIN api_usage_logs u ON u.id=v.usage_id
        WHERE v.admin_id=? AND v.draft_id=? AND v.kind='voiceover' ORDER BY v.selected DESC, v.id DESC");
    $query->execute([$adminId, $draftId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function settle_voiceover(PDO $db, int $id, int $usageId, ?array $audio, ?string $requestId, ?string $diagnostic, string $billing): void
{
    $db->beginTransaction();
    try {
        $query = $db->prepare("UPDATE voiceover_generations SET status=?, provider_request_id=?, diagnostic=?,
            audio_file=?, audio_bytes=?, duration_seconds=? WHERE id=? AND status='pending'");
        $query->execute([$audio ? 'ready' : 'failed', $requestId, $diagnostic, $audio['audio_file'] ?? null,
            $audio['audio_bytes'] ?? null, $audio['duration_seconds'] ?? null, $id]);
        if ($query->rowCount() !== 1) throw new RuntimeException('Voiceover is no longer pending.');
        $db->prepare("UPDATE api_usage_logs SET status=?, cost_inr=CASE WHEN ?='failed' THEN 0 ELSE cost_inr END WHERE id=?")
            ->execute([$billing, $billing, $usageId]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
