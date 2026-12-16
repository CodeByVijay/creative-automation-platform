<?php
require_once __DIR__ . '/render_config.php';
require_once __DIR__ . '/scene_media.php';

class RenderReadinessError extends InvalidArgumentException
{
    public function __construct(string $message, public readonly int $step)
    {
        parent::__construct($message);
    }
}

function render_preferences(PDO $db, ?int $draft, array $settings, array $brand, array $campaign = [], ?int $admin = null): array
{
    $query = $db->prepare('SELECT preferences FROM campaign_render_preferences WHERE draft_id=?');
    $query->execute([$draft]);
    $preferences = json_decode($query->fetchColumn() ?: '{}', true) ?: [];
    $defaultLogo = ((int) ($settings['render_brand_logo'] ?? 0)) ?: null;
    if ($defaultLogo && $admin !== null && !$preferences) {
        $query = $db->prepare("SELECT id FROM media_assets WHERE id=? AND admin_id=? AND kind='image' AND active=1");
        $query->execute([$defaultLogo, $admin]);
        $defaultLogo = (int) $query->fetchColumn() ?: null;
    }
    return $preferences + [
        'subtitle' => $brand['subtitle_style'] ?: 'modern_bold', 'transition' => $settings['render_transition'],
        'cta' => $campaign['call_to_action'] ?? $brand['cta'] ?? '', 'website' => $brand['website_url'] ?? '', 'business' => $brand['business_name'] ?? '',
        'music_id' => null, 'logo_id' => $defaultLogo, 'voice_volume' => (int) $settings['render_voice_volume'],
        'music_volume' => (int) $settings['render_music_volume'], 'logo_position' => 'top_left', 'logo_size' => 16,
        'cta_position' => 'top', 'brand_seconds' => 0, 'sub_source' => 'subtitle', 'motion' => 'still',
        'website_visible' => 1, 'qr' => 0, 'branding' => 1,
    ];
}

function render_save_preferences(PDO $db, int $admin, int $draft): void
{
    $values = [
        'subtitle' => setting_choice('subtitle', 'subtitle style', subtitle_styles() + ['none' => 'None']),
        'transition' => setting_choice('transition', 'transition', ['cut' => 1, 'crossfade' => 1, 'slide' => 1]),
        'cta' => setting_text('cta', 'Call to action', 100, false),
        'website' => setting_text('website', 'Website', 255, false),
        'business' => setting_text('business', 'Business name', 120, false),
        'music_id' => setting_integer('music_id', 'Music', 1, 4294967295, true),
        'logo_id' => setting_integer('logo_id', 'Logo', 1, 4294967295, true),
        'voice_volume' => setting_integer('voice_volume', 'Voiceover volume', 1, 100),
        'music_volume' => setting_integer('music_volume', 'Music volume', 0, 100),
        'logo_position' => setting_choice('logo_position', 'logo position', ['top_left' => 1, 'top_right' => 1]),
        'logo_size' => setting_integer('logo_size', 'Logo size', 8, 25),
        'cta_position' => setting_choice('cta_position', 'CTA position', ['top' => 1, 'bottom' => 1]),
        'brand_seconds' => setting_integer('brand_seconds', 'Branding duration', 0, 180),
        'sub_source' => setting_choice('sub_source', 'subtitle source', ['subtitle' => 1, 'narration' => 1]),
        'motion' => setting_choice('motion', 'image motion', ['still' => 1, 'zoom' => 1]),
        'branding' => checked_setting('branding'), 'website_visible' => checked_setting('website_visible'), 'qr' => checked_setting('qr'),
    ];
    if ($values['website'] !== '') public_https_url($values['website'], 'Website');
    if ($values['qr'] && !$values['website']) throw new InvalidArgumentException('Enter a website URL to show a QR code.');
    foreach (['logo_id' => "SELECT id FROM media_assets WHERE id=? AND admin_id=? AND kind='image' AND active=1",
        'music_id' => 'SELECT id FROM render_music WHERE id=? AND admin_id=?'] as $key => $sql) {
        if (!$values[$key]) continue;
        $query = $db->prepare($sql);
        $query->execute([$values[$key], $admin]);
        if (!$query->fetchColumn()) throw new InvalidArgumentException('Choose an available private logo or music track.');
    }
    $db->prepare('INSERT INTO campaign_render_preferences (draft_id,preferences) VALUES (?,?)
        ON DUPLICATE KEY UPDATE preferences=?')->execute([$draft, json_encode($values, JSON_THROW_ON_ERROR), json_encode($values, JSON_THROW_ON_ERROR)]);
    audit_change($db, $admin, 'updated', 'campaign_render', $draft, array_keys($values));
}

function render_lock_campaign(PDO $db, int $admin, int $draft): array
{
    $query = $db->prepare('SELECT title,approved FROM script_drafts WHERE id=? AND admin_id=? FOR UPDATE');
    $query->execute([$draft, $admin]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RenderReadinessError('Save this campaign before reviewing its render.', 1);
    return $row;
}

function render_snapshot(PDO $db, int $admin, int $draft, array $campaign, int $version, int $revision, string $timing): array
{
    $settings = render_configuration($db);
    $query = $db->prepare('SELECT id,content FROM script_versions WHERE draft_id=? ORDER BY id DESC LIMIT 1');
    $query->execute([$draft]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    $content = json_decode($row['content'] ?? '{}', true);
    $fields = $content['fields'] ?? [];
    if (trim($campaign['title']) === '' || $campaign['title'] === 'Untitled campaign' || trim((string) ($fields['campaign_objective'] ?? '')) === '') {
        throw new RenderReadinessError('Enter a campaign name and objective in Step 1, then save an approved script.', 1);
    }
    if (!$row || (int) $row['id'] !== $version || !$campaign['approved'] || !($content['approved'] ?? $campaign['approved'])
        || trim((string) ($content['script'] ?? '')) === '') {
        throw new RenderReadinessError('Review and approve the latest saved script in Step 2.', 2);
    }

    $query = $db->prepare("SELECT id,script_version_id,audio_file AS file_name,audio_bytes AS bytes,narration,usage_id FROM voiceover_generations
        WHERE draft_id=? AND admin_id=? AND selected=1 AND status='ready' AND kind='voiceover' ORDER BY id DESC LIMIT 2");
    $query->execute([$draft, $admin]);
    $clips = $query->fetchAll(PDO::FETCH_ASSOC);
    if (count($clips) !== 1) throw new RenderReadinessError('Select one ready voiceover in Step 3.', 3);
    $voice = $clips[0];
    $normalize = static fn ($text) => trim(str_replace(["\r\n", "\r"], "\n", $text));
    if ($normalize($voice['narration']) !== $normalize($content['script'])) {
        throw new RenderReadinessError('The selected voiceover narrates a different script. Select the matching recording in Step 3.', 3);
    }

    $plan = media_plan($db, $draft);
    if (!$plan || !$plan['scenes'] || (int) $plan['revision'] !== $revision || (int) $plan['script_version_id'] !== $version
        || (int) $plan['voiceover_id'] !== (int) $voice['id']) {
        throw new RenderReadinessError('Review and save the media plan against this approved script and selected voiceover in Step 4.', 4);
    }
    $aspect = $plan['aspect_ratio'];
    $target = (int) $plan['target_seconds'];
    if (!isset(aspect_ratios()[$aspect]) || $target < 15 || $target > 90
        || (isset($fields['aspect_ratio']) && $fields['aspect_ratio'] !== $aspect)
        || (isset($fields['duration']) && (int) $fields['duration'] !== $target)) {
        throw new RenderReadinessError('The saved format or target duration changed. Save and approve the current campaign and timeline.', 4);
    }
    [$width, $height] = media_output_size($settings, $aspect);
    [$ratioWidth, $ratioHeight] = array_map('intval', explode(':', $aspect));
    if ($width < 144 || $height < 144 || $width % 2 || $height % 2 || max($width, $height) > 1920
        || $width * $ratioHeight !== $height * $ratioWidth) {
        throw new RenderReadinessError('Choose matching even dimensions from 144 to 1920 pixels in General Settings.', 6);
    }

    $brandQuery = $db->prepare('SELECT * FROM brand_settings WHERE id=1');
    $brandQuery->execute();
    $brand = $brandQuery->fetch(PDO::FETCH_ASSOC);
    $preferences = render_preferences($db, $draft, $settings, $brand, $fields, $admin);
    $brandColors = [$brand['primary_color'], $brand['secondary_color']];
    foreach ($brandColors as $color) {
        if (!preg_match('/\A#[a-fA-F0-9]{6}\z/', $color)) throw new RenderReadinessError('Save valid brand colors in Brand Settings.', 5);
    }

    $encoding = [];
    try {
        $encoding = array_intersect_key($settings, render_fields());
        foreach (render_fields() as $key => [$label, $type]) {
            if (is_array($type) && isset($encoding[$key]) && is_numeric($encoding[$key])) {
                $encoding[$key] = (int) $encoding[$key];
            }
        }
        $encoding['render_ffmpeg'] = render_binary('ffmpeg', $settings['render_ffmpeg']);
        $encoding['render_ffprobe'] = render_binary('ffprobe', $settings['render_ffprobe']);
        $encoding['render_qrencode'] = $preferences['branding'] && $preferences['qr']
            ? render_binary('qrencode', $settings['render_qrencode']) : '';
        $folders = [render_folder($settings['render_output_folder'], true), render_folder($settings['render_work_folder'], true)];
        if ($folders[0] === $folders[1]) throw new InvalidArgumentException('Choose different private output and working folders.');
        render_space($db, $settings, $folders);
        $filters = render_process([$encoding['render_ffmpeg'], '-hide_banner', '-filters'], null, microtime(true) + 3);
        if (($preferences['subtitle'] !== 'none' || ($preferences['branding'] && ($preferences['cta'] || $preferences['business']
            || ($preferences['website_visible'] && $preferences['website'])))) && !preg_match('/\bass\s+V->V\b/', $filters)) {
            throw new InvalidArgumentException('The server needs an FFmpeg build with libass to render subtitles or text overlays.');
        }
        $encoders = render_process([$encoding['render_ffmpeg'], '-hide_banner', '-encoders'], null, microtime(true) + 3);
        if (!preg_match('/\blibx264\s/', $encoders) || !preg_match('/\baac\s/', $encoders)) {
            throw new InvalidArgumentException('Run the environment test and install an FFmpeg build with H.264 and AAC encoding.');
        }
    } catch (InvalidArgumentException $error) {
        throw new RenderReadinessError($error->getMessage(), 6);
    }
    try {
        $voicePath = render_checked_asset('voiceovers', $voice, 'The selected voiceover file is missing. Verify the private audio migration or select a different clip.');
        $voiceSeconds = render_audio_duration($encoding['render_ffprobe'], $voicePath, microtime(true) + 5);
    } catch (InvalidArgumentException $error) {
        throw new RenderReadinessError($error->getMessage(), 3);
    }

    $lastScene = $plan['scenes'][count($plan['scenes']) - 1];
    $timeline = (float) $lastScene['ends_at'];
    $fps = (int) $encoding['render_fps'];
    $frames = match ($timing) {
        'match' => (int) ceil($voiceSeconds * $fps),
        'pad' => (int) round($target * $fps),
        default => max((int) ceil($voiceSeconds * $fps), (int) round($timeline * $fps)),
    };
    $duration = $frames / $fps;
    if ($duration > (int) $settings['render_max_seconds'] || $frames < 1) {
        throw new RenderReadinessError('The video exceeds the maximum length in Render Settings. Shorten the timeline or select shorter narration.', 4);
    }
    try {
        // Reserve headroom for the encoded scenes, the final MP4 and one transition source.
        $estimate = (int) ceil($width * $height * $frames * .018 * 3) + 16 * 1048576;
        render_space($db, $settings, $folders, 0, $estimate);
    } catch (InvalidArgumentException $error) {
        throw new RenderReadinessError($error->getMessage(), 6);
    }
    if (($timing === 'exact' && abs($voiceSeconds - $timeline) > 1 / $fps)
        || ($timing === 'pad' && (abs($timeline - $target) > 1 / $fps || $voiceSeconds > $duration + 0.0001))) {
        throw new RenderReadinessError(sprintf('Narration is %.2fs, the timeline is %.2fs and the target is %ds. Choose Match narration, approve padding for a matching target timeline, or edit the timeline.',
            $voiceSeconds, $timeline, $target), 4);
    }

    $assetQuery = $db->prepare('SELECT id,file_name,kind,mime,bytes,width,height,duration,active FROM media_assets WHERE id=? AND admin_id=? LOCK IN SHARE MODE');
    $scenes = [];
    $probed = [];
    $probeDeadline = microtime(true) + 10;
    $previousFrame = 0;
    $cursor = 0.0;
    foreach ($plan['scenes'] as $index => $scene) {
        $number = $index + 1;
        $length = (float) $scene['duration'];
        $endFrame = (int) round((float) $scene['ends_at'] / $timeline * $frames);
        if ($number !== (int) $scene['position'] || abs((float) $scene['starts_at'] - $cursor) > 0.001
            || $length < 0.1 || $length > 90 || $endFrame <= $previousFrame || !in_array($scene['fit'], ['fit', 'crop'], true)) {
            throw new RenderReadinessError('Review the timing and frame fit for scene ' . $number . '.', 4);
        }
        $cursor = (float) $scene['ends_at'];
        $assetQuery->execute([$scene['media_id'], $admin]);
        $asset = $assetQuery->fetch(PDO::FETCH_ASSOC);
        if (!$asset || !$scene['approved']) throw new RenderReadinessError('Select and approve media for scene ' . $number . '.', 4);
        try {
            $file = render_checked_asset('media', $asset, 'The private file for scene ' . $number . ' is missing. Replace or restore it in Step 4.');
            if (!isset($probed[$asset['id']])) {
                $probed[$asset['id']] = render_probe($encoding['render_ffprobe'], $file, min($probeDeadline, microtime(true) + 2));
            }
            if (!render_asset_format($asset, $probed[$asset['id']])) {
                throw new InvalidArgumentException('Scene ' . $number . ' has unsupported media. Choose a validated image or an H.264 MP4.');
            }
        } catch (InvalidArgumentException $error) {
            throw new RenderReadinessError($error->getMessage(), 4);
        }
        $start = (float) $scene['trim_start'];
        $end = (float) $scene['trim_end'];
        if ($asset['kind'] === 'video' && ($start < 0 || $end - $start < 1 / $fps
            || $end > min((float) $asset['duration'] + 0.001, (float) ($probed[$asset['id']]['format']['duration'] ?? 0) + 0.05)
            || ($encoding['render_short_video'] === 'reject' && ($end - $start) + 1 / $fps < ($endFrame - $previousFrame) / $fps))) {
            throw new RenderReadinessError('Choose a valid trim or a longer video for scene ' . $number . '.', 4);
        }
        $subtitle = $scene['subtitle'];
        if ($subtitle === '' && $preferences['sub_source'] === 'narration') $subtitle = $scene['narration'];
        if ($preferences['subtitle'] !== 'none' && trim($subtitle) === '') {
            throw new RenderReadinessError('Enter subtitle text in scene ' . $number . ' or choose narration fallback or Disabled in Step 5.', 4);
        }
        $scenes[] = ['asset' => $asset, 'start_frame' => $previousFrame, 'frames' => $endFrame - $previousFrame,
            'trim_start' => $start, 'trim_end' => $end, 'fit' => $scene['fit'], 'subtitle' => $subtitle, 'scene_key' => $scene['scene_key']];
        $previousFrame = $endFrame;
    }
    $logo = $music = null;
    try {
        if ($preferences['branding'] && $preferences['logo_id']) {
            $assetQuery->execute([$preferences['logo_id'], $admin]);
            $logo = $assetQuery->fetch(PDO::FETCH_ASSOC);
            if (!$logo || $logo['kind'] !== 'image' || !$logo['active']) throw new InvalidArgumentException('Choose an active logo image in Step 5.');
            $file = render_checked_asset('media', $logo, 'Restore the private logo file or choose another image in Step 5.');
            if (!render_asset_format($logo, render_probe($encoding['render_ffprobe'], $file, microtime(true) + 2))) {
                throw new InvalidArgumentException('Choose a validated private logo image in Step 5.');
            }
        }
        if ($preferences['music_id']) {
            $query = $db->prepare('SELECT id,file_name,bytes,duration FROM render_music WHERE id=? AND admin_id=?');
            $query->execute([$preferences['music_id'], $admin]);
            $music = $query->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$music) throw new InvalidArgumentException('Choose an available music track in Step 5.');
            $file = render_checked_asset('music', $music, 'Restore the music file or select a different track in Step 5.');
            render_audio_duration($encoding['render_ffprobe'], $file, microtime(true) + 3);
        }
        if ($preferences['branding'] && $preferences['qr']) {
            if (!$preferences['website']) throw new InvalidArgumentException('Enter a website URL in Step 5 to generate a QR code.');
            render_qr_image($encoding['render_qrencode'], $preferences['website'], min($width, $height), microtime(true) + 3);
        }
    } catch (InvalidArgumentException $error) {
        throw new RenderReadinessError($error->getMessage(), 5);
    }

    unset($voice['narration']);
    $voice['seconds'] = $voiceSeconds;
    return [
        'schema' => 1, 'draft_id' => $draft, 'script_version' => $version, 'campaign_name' => $campaign['title'],
        'campaign' => $fields, 'script' => $content['script'], 'voice' => $voice, 'scene_revision' => $revision,
        'scenes' => $scenes, 'aspect' => $aspect, 'target' => $target, 'width' => $width, 'height' => $height,
        'frames' => $frames, 'fps' => $fps, 'duration' => $duration, 'timing' => $timing, 'preferences' => $preferences,
        'brand_colors' => $brandColors, 'logo' => $logo, 'music' => $music, 'encoding' => $encoding,
    ];
}

function render_schedule(array $settings, string $mode, string $value, ?DateTimeImmutable $reference = null): array
{
    $zone = new DateTimeZone($settings['timezone']);
    $now = ($reference ?? new DateTimeImmutable())->setTimezone($zone);
    $end = null;
    if ($mode === 'custom') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone);
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date <= $now) {
            throw new InvalidArgumentException('Choose a valid future date and time in ' . $zone->getName() . '.');
        }
        // Reject ambiguous local clock times at the fall transition.
        foreach ($zone->getTransitions($date->getTimestamp() - 10800, $date->getTimestamp() + 10800) ?: [] as $transition) {
            $other = $date->modify('@' . ($date->getTimestamp() + $date->getOffset() - $transition['offset']))->setTimezone($zone);
            if ($other->getTimestamp() !== $date->getTimestamp() && $other->format('Y-m-d\TH:i') === $value) {
                throw new InvalidArgumentException('This clock time occurs twice due to daylight saving. Choose a different time.');
            }
        }
    } elseif ($mode === 'overnight') {
        $start = $settings['render_start'];
        $finish = $settings['render_end'];
        if (!preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $start) || !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $finish)
            || $start === $finish) throw new InvalidArgumentException('Set an overnight start and end time in General Settings.');
        foreach ([-1, 0, 1] as $offset) {
            $day = $now->modify(sprintf('%+d days', $offset))->format('Y-m-d');
            $date = new DateTimeImmutable($day . ' ' . $start, $zone);
            $end = new DateTimeImmutable($day . ' ' . $finish, $zone);
            if ($finish < $start) $end = $end->modify('+1 day');
            if ($end > $now) {
                $date = max($date, $now);
                break;
            }
        }
    } else {
        $date = $now;
    }
    $utc = new DateTimeZone('UTC');
    return [
        'at' => $date->setTimezone($utc)->format('Y-m-d H:i:s'),
        'until' => $end?->setTimezone($utc)->format('Y-m-d H:i:s'), 'mode' => $mode,
        'local' => $date->format('D, j M Y · H:i T'),
        'window' => array_intersect_key($settings, array_flip(['timezone', 'render_start', 'render_end'])),
    ];
}

function render_job_state(PDO $db, int $admin, int $draft, int $id = 0): ?array
{
    $query = $db->prepare('SELECT id,draft_id,status,stage,progress,attempts,scheduled_at,schedule_mode,finished_at,error_message,
        output_dir,run_key,output_bytes,thumbnail_bytes,JSON_UNQUOTE(JSON_EXTRACT(snapshot,\'$.encoding.render_output_folder\')) AS folder,
        JSON_UNQUOTE(JSON_EXTRACT(snapshot,\'$.encoding.render_attempts\')) AS max_attempts
        FROM render_jobs WHERE admin_id=? AND draft_id=? AND (?=0 OR id=?) ORDER BY id DESC LIMIT 1');
    $query->execute([$admin, $draft, $id, $id]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function render_output_file(array $job, bool $thumbnail = false): ?string
{
    $key = $job['output_dir'] ?? '';
    if ($job['status'] !== 'completed' || !preg_match('/\Ajob-\d+-[a-f0-9]{32}\z/', $key)) return null;
    try {
        $folder = render_folder($job['folder']);
    } catch (InvalidArgumentException $error) {
        return null;
    }
    $directory = $folder . '/' . $key;
    $path = $directory . ($thumbnail ? '/thumbnail.jpg' : '/video.mp4');
    $bytes = (int) ($job[$thumbnail ? 'thumbnail_bytes' : 'output_bytes'] ?? 0);
    return $bytes > 0 && is_file($path) && is_readable($path) && realpath($path) === $path && filesize($path) === $bytes ? $path : null;
}

function render_public_job(?array $job, string $timezone, int $defaultAttempts = 3): ?array
{
    if (!$job) return null;
    $result = array_intersect_key($job, array_flip(['id','draft_id','status','stage','progress','attempts','error_message']));
    $result['max_attempts'] = max(1, (int) (($job['max_attempts'] ?? 0) ?: $defaultAttempts));
    $result['scheduled'] = (new DateTimeImmutable($job['scheduled_at'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone($timezone))->format('D, j M Y · H:i T');
    if ($job['status'] === 'failed' && render_read_diagnostic((int) $job['id']) !== null) {
        $result['diagnostic_url'] = app_url('videos/render_diagnostic.php?id=' . (int) $job['id']);
    }
    if (render_output_file($job)) {
        $url = app_url('videos/render_file.php?id=' . $job['id']);
        $result += ['playback' => $url, 'download' => $url . '&download=1'];
        if (render_output_file($job, true)) $result['thumbnail'] = $url . '&thumbnail=1';
    }
    return $result;
}
