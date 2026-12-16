<?php
require_once __DIR__ . '/media_library.php';
require_once __DIR__ . '/script_drafts.php';

function media_plan(PDO $db, int $draftId): ?array
{
    $query = $db->prepare('SELECT * FROM campaign_media_plans WHERE draft_id=?');
    $query->execute([$draftId]);
    $plan = $query->fetch(PDO::FETCH_ASSOC);
    if (!$plan) return null;
    $query = $db->prepare('SELECT s.*,m.title,m.kind,m.source,m.width,m.height,m.duration AS media_duration,m.active,
        m.approved AS library_approved FROM campaign_media_scenes s LEFT JOIN media_assets m ON m.id=s.media_id
        WHERE s.draft_id=? ORDER BY s.position');
    $query->execute([$draftId]);
    $plan['scenes'] = $query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($plan['scenes'] as &$scene) {
        $scene['products'] = json_decode($scene['products'], true);
        $scene['duration'] = round((float) $scene['ends_at'] - (float) $scene['starts_at'], 3);
    }
    return $plan;
}

function media_product_ids($ids): array
{
    if (!is_array($ids) || count($ids) > 5) throw new InvalidArgumentException('Choose up to five related products.');
    foreach ($ids as $id) {
        if (!is_string($id) || $id === '' || strlen($id) > 120 || !mb_check_encoding($id, 'UTF-8')) {
            throw new InvalidArgumentException('One of the selected product references is invalid.');
        }
    }
    return array_values(array_unique($ids));
}

function media_scene_text(array $scene, string $field, int $max): string
{
    $text = $scene[$field] ?? '';
    if (!is_string($text) || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > $max
        || str_contains($text, "\0")) throw new InvalidArgumentException('Check the length and text of each scene field.');
    return trim($text);
}

function media_scene_number($value, string $field, float $min, float $max): float
{
    if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < $min || (float) $value > $max) {
        throw new InvalidArgumentException('Enter a valid ' . $field . ' for each scene.');
    }
    return round((float) $value, 3);
}

function save_media_plan(PDO $db, int $admin): array
{
    $draftId = setting_integer('draft_id', 'Campaign', 1, 4294967295, true);
    $version = setting_integer('version', 'Script version', 1, 4294967295, true);
    $voiceId = setting_integer('voiceover_id', 'Voiceover', 1, 4294967295, true);
    $revision = setting_integer('revision', 'Media revision', 0, 4294967294);
    $target = setting_integer('target', 'Target duration', 15, 90);
    $aspect = setting_choice('aspect', 'aspect ratio', aspect_ratios());
    $raw = post_value('scenes');
    $scenes = strlen($raw) <= 500000 ? json_decode($raw, true, 12) : null;
    if (!is_array($scenes) || !array_is_list($scenes) || count($scenes) < 1 || count($scenes) > 24) {
        throw new InvalidArgumentException('Save between 1 and 24 scenes.');
    }
    $db->beginTransaction();
    if ($draftId === null) {
        $draftRaw = post_value('draft_content');
        $content = strlen($draftRaw) <= 100000 ? json_decode($draftRaw, true, 12) : null;
        if (!is_array($content['fields'] ?? null) || !is_array($content['scenes'] ?? null) || !is_string($content['script'] ?? null)) {
            throw new InvalidArgumentException('The campaign draft could not be read.');
        }
        $title = setting_text('title', 'Campaign name', 120, false) ?: 'Untitled campaign';
        $content['approved'] = 0;
        $draftId = insert_script_draft($db, $admin, $title, 0);
        $version = insert_script_version($db, $draftId, $content);
    } else {
        $lock = $db->prepare('SELECT id FROM script_drafts WHERE id=? AND admin_id=? FOR UPDATE');
        $lock->execute([$draftId, $admin]);
        if (!$lock->fetchColumn()) throw new InvalidArgumentException('Campaign could not be found.');
        $query = $db->prepare('SELECT id FROM script_versions WHERE draft_id=? AND (? IS NULL OR id=?) ORDER BY id DESC LIMIT 1');
        $query->execute([$draftId, $version, $version]);
        $version = (int) $query->fetchColumn();
        if (!$version) throw new InvalidArgumentException('The script version could not be found in this campaign.');
    }
    $query = $db->prepare("SELECT id FROM voiceover_generations WHERE draft_id=? AND admin_id=? AND selected=1 AND status='ready' AND kind='voiceover'");
    $query->execute([$draftId, $admin]);
    $selected = (int) $query->fetchColumn() ?: null;
    if ($selected !== $voiceId) {
        throw new InvalidArgumentException('The selected voiceover changed. Reload this campaign to review timing before saving.');
    }
    $old = media_plan($db, $draftId);
    if (($old ? (int) $old['revision'] : 0) !== $revision) {
        throw new InvalidArgumentException('A newer media plan was saved for this campaign. Reload it before saving changes.');
    }
    if ($old && ((int) $old['script_version_id'] !== $version || ((int) $old['voiceover_id'] ?: null) !== $selected
        || (int) $old['target_seconds'] !== $target || $old['aspect_ratio'] !== $aspect) && !checked_setting('review')) {
        throw new InvalidArgumentException('Review the scene timing and selections against the updated campaign before saving.');
    }
    $previous = $old ? array_column($old['scenes'], null, 'scene_key') : [];
    $assetQuery = $db->prepare('SELECT id,provider_id,kind,duration,active FROM media_assets WHERE id=? AND admin_id=? LOCK IN SHARE MODE');
    $usedQuery = $db->prepare('SELECT 1 FROM campaign_media_scenes WHERE media_id=? LIMIT 1');
    $assigned = [];
    $new = [];
    $cursor = 0.0;
    foreach ($scenes as $position => $scene) {
        if (!is_array($scene) || !is_string($scene['scene_key'] ?? null)
            || !preg_match('/\A[a-f0-9]{32}\z/', $scene['scene_key']) || isset($new[$scene['scene_key']])) {
            throw new InvalidArgumentException('A scene reference is invalid or duplicated.');
        }
        $key = $scene['scene_key'];
        $duration = media_scene_number($scene['duration'] ?? null, 'duration from 0.1 to 90 seconds', 0.1, 90);
        $end = round($cursor + $duration, 3);
        $fit = $scene['fit'] ?? 'fit';
        if (!in_array($fit, ['fit', 'crop'], true)) throw new InvalidArgumentException('Choose Fit or Crop for each scene.');
        $asset = null;
        $trimStart = $trimEnd = null;
        $mediaId = null;
        if (!empty($scene['media_id'])) {
            $mediaId = filter_var($scene['media_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
            if (!$mediaId) throw new InvalidArgumentException('Invalid selected media.');
            $assetQuery->execute([$mediaId, $admin]);
            $asset = $assetQuery->fetch(PDO::FETCH_ASSOC);
            $retained = (int) ($previous[$key]['media_id'] ?? 0) === $mediaId;
            if (!$asset || (!$asset['active'] && !$retained)) throw new InvalidArgumentException('One of the selected media assets is unavailable.');
            if ($asset['kind'] === 'video') {
                $trimStart = media_scene_number($scene['trim_start'] ?? null, 'video trim start', 0, (float) $asset['duration']);
                $trimEnd = media_scene_number($scene['trim_end'] ?? null, 'video trim end', 0, (float) $asset['duration']);
                if ($trimEnd <= $trimStart) throw new InvalidArgumentException('Video trim end must be after the trim start.');
            }
            if (!$retained) {
                $usedQuery->execute([$mediaId]);
                if (isset($assigned[$mediaId]) || $usedQuery->fetchColumn()) {
                    media_usage($db, $admin, $asset['provider_id'] === null ? null : (int) $asset['provider_id'], 'reuse', 'success');
                }
            }
            $assigned[$mediaId] = true;
        }
        $new[$key] = [$draftId, $key, $position + 1, $cursor, $end, media_scene_text($scene, 'narration', 1600),
            media_scene_text($scene, 'subtitle', 400), media_scene_text($scene, 'visual', 1200), media_scene_text($scene, 'keywords', 255),
            json_encode(media_product_ids($scene['products'] ?? []), JSON_THROW_ON_ERROR), $mediaId,
            $trimStart, $trimEnd, $fit, $asset && !empty($scene['approved']) ? 1 : 0];
        $cursor = $end;
    }
    if ($old) {
        $db->prepare('UPDATE campaign_media_plans SET script_version_id=?,voiceover_id=?,revision=?,target_seconds=?,aspect_ratio=? WHERE draft_id=?')
            ->execute([$version, $selected, $revision + 1, $target, $aspect, $draftId]);
        $db->prepare('DELETE FROM campaign_media_scenes WHERE draft_id=?')->execute([$draftId]);
    } else {
        $db->prepare('INSERT INTO campaign_media_plans (draft_id,script_version_id,voiceover_id,revision,target_seconds,aspect_ratio) VALUES (?,?,?,?,?,?)')
            ->execute([$draftId, $version, $selected, 1, $target, $aspect]);
    }
    $insert = $db->prepare('INSERT INTO campaign_media_scenes (draft_id,scene_key,position,starts_at,ends_at,narration,subtitle,visual,
        keywords,products,media_id,trim_start,trim_end,fit,approved) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($new as $row) $insert->execute($row);
    $db->commit();
    return media_plan($db, $draftId);
}
