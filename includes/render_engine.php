<?php
require_once __DIR__ . '/render_jobs.php';

function render_ffmpeg(array $settings, array $args, ?string $work, float $deadline, ?callable $tick = null): string
{
    $threads = (string) $settings['render_threads'];
    return render_process(array_merge([$settings['render_ffmpeg'], '-hide_banner', '-loglevel', 'error', '-nostdin', '-y',
        '-filter_threads', $threads, '-filter_complex_threads', $threads, '-progress', 'pipe:1'], $args), $work, $deadline, $tick);
}

function render_video_encode(array $settings): array
{
    return ['-an', '-c:v', $settings['render_video_codec'], '-preset', $settings['render_preset'],
        '-crf', $settings['render_crf'], '-threads', $settings['render_threads'], '-pix_fmt', 'yuv420p',
        '-r', (string) $settings['render_fps'],
        '-video_track_timescale', '90000', '-map_metadata', '-1', '-map_chapters', '-1'];
}

function render_ass_time(float $seconds): string
{
    $ticks = (int) ceil($seconds * 100 - 0.00001);
    return sprintf('%d:%02d:%02d.%02d', intdiv($ticks, 360000), intdiv($ticks, 6000) % 60, intdiv($ticks, 100) % 60, $ticks % 100);
}

function render_ass_text(string $text): string
{
    $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text));
    return strtr($text, ["\\" => "\\\u{2060}", '{' => '\\{', '}' => '\\}', "\n" => '\\N']);
}

function render_write_subtitles(array $snapshot, array $scene, string $file): void
{
    $settings = $snapshot['encoding'];
    $prefs = $snapshot['preferences'];
    [$width, $height, $fps] = [$snapshot['width'], $snapshot['height'], $snapshot['fps']];
    $side = min($width, $height);
    $fontSize = max(8, (int) round($side * $settings['render_subtitle_size'] / 100));
    $font = $settings['render_font'];
    $color = static fn ($hex) => '&H00' . substr($hex, 5, 2) . substr($hex, 3, 2) . substr($hex, 1, 2);
    $foreground = $color($settings['render_subtitle_color']);
    $background = $color($settings['render_subtitle_background']);
    [$primary, $secondary] = array_map($color, $snapshot['brand_colors']);
    $horizontal = (int) round($width * 0.10);
    $bottom = (int) round($height * 0.18);
    $top = (int) round($height * 0.09);
    $border = $prefs['subtitle'] === 'pill_highlight' ? 3 : 1;
    $bold = $prefs['subtitle'] === 'minimal' ? 0 : -1;
    $stroke = max(1, (int) round($fontSize * ($border === 3 ? 0.16 : 0.065)));
    $brandSize = max(8, (int) round($side * .037));
    $ctaAlignment = $prefs['cta_position'] === 'bottom' ? 2 : 8;
    $ctaMargin = $ctaAlignment === 2 ? (int) round($height * 0.07) : $top + $brandSize * 2;
    $ass = "[Script Info]\nScriptType: v4.00+\nPlayResX: $width\nPlayResY: $height\nWrapStyle: 0\nScaledBorderAndShadow: yes\n"
        . "\n[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\n"
        . "Style: Subtitle,$font,$fontSize,$foreground,$foreground,$background,$background,$bold,0,0,0,100,100,0,0,$border,$stroke,0,2,$horizontal,$horizontal,$bottom,1\n"
        . "Style: CTA,$font,$brandSize,&H00FFFFFF,&H00FFFFFF,$primary,$primary,-1,0,0,0,100,100,0,0,3,$stroke,0,$ctaAlignment,$horizontal,$horizontal,$ctaMargin,1\n"
        . "Style: Brand,$font,$brandSize,&H00FFFFFF,&H00FFFFFF,$secondary,$secondary,0,0,0,0,100,100,0,0,3,$stroke,0,8,$horizontal,$horizontal,$top,1\n"
        . "\n[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n";
    $duration = $scene['frames'] / $fps;
    $event = static function (string $style, string $text, float $from, float $to) use (&$ass, $font): void {
        if ($to <= $from || $text === '') return;
        // Select the bundled Latin family explicitly when Fontconfig has no system fallback.
        // Keep Devanagari marks and join controls in the same shaping run.
        $runs = preg_split('/([\p{Devanagari}\x{200C}\x{200D}\x{1CD0}-\x{1CFF}]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $caption = '';
        foreach ($runs as $index => $run) {
            if ($run === '') continue;
            $family = $index % 2 === 0 ? 'Noto Sans' : $font;
            $caption .= '{\\fn' . $family . '}' . render_ass_text($run);
        }
        $ass .= 'Dialogue: 0,' . render_ass_time($from) . ',' . render_ass_time($to) . ',' . $style
            . ',,0,0,0,,' . $caption . "\n";
    };
    if ($prefs['subtitle'] !== 'none') {
        // Use phrases within the scene's timing. Preserve combining marks when splitting a long word.
        $limit = max(24, min(110, (int) floor(($width - 2 * $horizontal) / $fontSize * 3)));
        $chunks = [];
        foreach (preg_split('/\R/u', $scene['subtitle']) as $line) {
            $line = trim($line);
            while (preg_match('/\A(?:\X){' . $limit . '}(?=.)/us', $line, $span)) {
                $piece = $span[0];
                $space = strrpos($piece, ' ');
                if ($space !== false && $space > strlen($piece) / 2) $piece = substr($piece, 0, $space);
                $chunks[] = $piece;
                $line = ltrim(substr($line, strlen($piece)));
            }
            if ($line !== '') $chunks[] = $line;
        }
        foreach ($chunks as $index => $chunk) {
            $event('Subtitle', $chunk, $duration * $index / count($chunks), $duration * ($index + 1) / count($chunks));
        }
    }
    if ($prefs['branding']) {
        $until = $prefs['brand_seconds'] ? min($duration, $prefs['brand_seconds'] - $scene['start_frame'] / $fps) : $duration;
        $event('CTA', $prefs['cta'], 0, $until);
        $lines = [$prefs['business'], $prefs['website_visible'] ? $prefs['website'] : ''];
        $event('Brand', implode("\n", array_filter($lines, static fn ($value) => $value !== '')), 0, $until);
    }
    if (file_put_contents($file, $ass, LOCK_EX) === false) throw new InvalidArgumentException('The private working folder could not store subtitle data.');
}

function render_ass_filter(): string
{
    // Fonts are copied into each private work directory with fixed names before FFmpeg starts.
    return 'ass=captions.ass:fontsdir=fonts:shaping=complex';
}

function render_stage_video(array $snapshot, string $work, float $deadline, callable $progress): array
{
    $settings = $snapshot['encoding'];
    $prefs = $snapshot['preferences'];
    [$width, $height, $fps] = [$snapshot['width'], $snapshot['height'], $snapshot['fps']];
    $total = count($snapshot['scenes']);
    $filters = render_process([$settings['render_ffmpeg'], '-hide_banner', '-filters'], null, $deadline);
    $transition = $prefs['transition'];
    $fallback = $total > 1 && $transition !== 'cut' && !preg_match('/\bxfade\s+VV->V\b/', $filters);
    if ($fallback) $transition = 'cut';
    $multiPass = $total > 1 && $transition !== 'cut';
    $needAss = $prefs['subtitle'] !== 'none' || ($prefs['branding'] && ($prefs['cta'] !== '' || $prefs['business'] !== ''
        || ($prefs['website_visible'] && $prefs['website'] !== '')));
    if ($needAss && !preg_match('/\bass\s+V->V\b/', $filters)) {
        throw new InvalidArgumentException('Install an FFmpeg build with libass to render subtitles and text overlays.');
    }

    $logo = $qr = null;
    if ($prefs['branding'] && $snapshot['logo']) {
        $logo = render_checked_asset('media', $snapshot['logo'], 'Restore the logo file or render a new video without it.');
        if (!render_asset_format($snapshot['logo'], render_probe($settings['render_ffprobe'], $logo, min($deadline, microtime(true) + 8)))) {
            throw new InvalidArgumentException('Choose a supported logo image in Step 5.');
        }
    }
    if ($prefs['branding'] && $prefs['qr']) {
        [$image, $qrSize] = render_qr_image($settings['render_qrencode'], $prefs['website'], min($width, $height), $deadline);
        $qr = $work . '/website-qr.png';
        if (file_put_contents($qr, $image, LOCK_EX) !== strlen($image)) throw new InvalidArgumentException('The working folder could not save the QR code.');

    }

    $movies = [];
    foreach ($snapshot['scenes'] as $i => $scene) {
        $number = $i + 1;
        $progress('rendering', "Preparing scene $number of $total", null);
        $asset = $scene['asset'];
        $file = render_checked_asset('media', $asset, "Restore the private media file for scene $number or review a new render.");
        $metadata = render_probe($settings['render_ffprobe'], $file, min($deadline, microtime(true) + 8));
        if (!render_asset_format($asset, $metadata)) throw new InvalidArgumentException("Scene $number contains an unsupported media file.");
        $sceneSeconds = $scene['frames'] / $fps;
        $video = $asset['kind'] === 'video';
        if ($video) {
            $stream = array_values(array_filter($metadata['streams'], static fn ($entry) => $entry['codec_type'] === 'video'))[0];
            $available = (float) ($stream['duration'] ?? $metadata['format']['duration'] ?? 0);
            if ($scene['trim_end'] > $available + .05 || $scene['trim_end'] - $scene['trim_start'] < 1 / $fps) {
                throw new InvalidArgumentException("Review scene $number because its saved trim is outside the usable source video.");
            }
        }

        $frameFit = $scene['fit'] === 'crop'
            ? "scale=$width:$height:force_original_aspect_ratio=increase:force_divisible_by=2,crop=$width:$height"
            : "scale=$width:$height:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=$width:$height:(ow-iw)/2:(oh-ih)/2:color="
              . '0x' . substr($settings['render_fit_color'], 1);
        $geometry = "scale='max(2,min(4096,trunc(iw*sar/2)*2))':ih,setsar=1,$frameFit";
        $baseFilter = 'setpts=PTS-STARTPTS,' . $geometry;
        if (!$video && $prefs['motion'] === 'zoom') {
            $baseFilter .= ",zoompan=z='min(1+on*0.0008,1.10)':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d={$scene['frames']}:s=${width}x${height}:fps=$fps";
        } else {
            if ($video) $baseFilter .= ',trim=duration=' . sprintf('%.6F', $scene['trim_end'] - $scene['trim_start']);
            $baseFilter .= ",fps=$fps,tpad=stop_mode=clone:stop_duration=" . sprintf('%.6F', $sceneSeconds);
        }
        $baseFilter .= ",setsar=1,format=yuv420p,trim=end_frame={$scene['frames']},setpts=N/($fps*TB)";
        $inputs = render_input($file, $video ? ['-ss', (string) $scene['trim_start']] : [], (int) $settings['render_threads']);
        $previous = 'base-' . ($i - 1) . '.mp4';
        $base = "base-$i.mp4";
        $movie = "scene-$i.mp4";
        $graph = '[0:v]' . $baseFilter . '[frame]';
        if ($multiPass) {
            $measure = static fn ($s) => $progress('rendering', "Rendering scene $number of $total", 5 + 84 * ($scene['start_frame'] + min($scene['frames'], $s * $fps) / 2) / $snapshot['frames']);
            render_ffmpeg($settings, array_merge($inputs, ['-filter_complex', $graph, '-map', '[frame]'], render_video_encode($settings), [$base]), $work, $deadline, $measure);
            $inputs = render_input($base);
            $graph = '[0:v]setpts=PTS-STARTPTS[frame]';
        }
        $inputCount = 1;
        $current = '[frame]';
        $stage = "Applying branding and subtitles · scene $number of $total";
        if ($multiPass && $i > 0 && $scene['frames'] >= 4) {
            $prior = $snapshot['scenes'][$i - 1]['frames'];
            $transitionSeconds = sprintf('%.6F', min(.4, ($scene['frames'] - 1) / $fps, $prior / $fps));
            $tail = max(0, ($prior - 1) / $fps - .000001);
            $inputs = array_merge($inputs, render_input($previous, ['-ss', sprintf('%.6F', $tail)]));
            $inputCount++;
            $type = $transition === 'slide' ? 'slideup' : 'fade';
            $graph = "[0:v]format=yuv420p,setsar=1,settb=1/$fps,setpts=PTS-STARTPTS,fps={$fps}[incoming];"
                . "[1:v]setpts=PTS-STARTPTS,trim=end_frame=1,tpad=stop_mode=clone:stop_duration=$transitionSeconds,format=yuv420p,setsar=1,settb=1/$fps,setpts=PTS-STARTPTS,fps={$fps}[outgoing];"
                . "[outgoing][incoming]xfade=transition=$type:duration=$transitionSeconds:offset=0[frame]";
            $stage = "Processing transition and overlays · scene $number of $total";
        }

        $brandUntil = $prefs['brand_seconds'] ? min($sceneSeconds, $prefs['brand_seconds'] - $scene['start_frame'] / $fps) : $sceneSeconds;
        if ($brandUntil > 0) {
            foreach (['logo' => $logo, 'qr' => $qr] as $type => $overlay) {
                if (!$overlay) continue;
                $index = $inputCount++;
                $inputs = array_merge($inputs, render_input($overlay));
                $size = $type === 'qr' ? $qrSize : (int) (min($width, $height) * $prefs['logo_size'] / 100);
                $position = $type === 'qr' ? 'W-w-W*0.08:H-h-H*0.11' : ($prefs['logo_position'] === 'top_right' ? 'W-w-W*0.06:H*0.07' : 'W*0.06:H*0.07');
                $graph .= ";[$index:v]scale=$size:$size:force_original_aspect_ratio=decrease:flags=neighbor,format=rgba[$type];"
                    . "{$current}[$type]overlay=$position:enable='lt(t,$brandUntil)'[with_$type]";
                $current = "[with_$type]";
            }
        }
        if ($needAss) {
            render_write_subtitles($snapshot, $scene, $work . '/captions.ass');
            $graph .= ';' . $current . render_ass_filter() . '[captioned]';
            $current = '[captioned]';
        }
        $progress('rendering', $stage, null);
        $percent = static fn ($s) => $progress('rendering', $stage, 5 + 84
            * ($scene['start_frame'] + ($multiPass ? $scene['frames'] / 2 : 0)
                + min($scene['frames'], max(0, $s) * $fps) / ($multiPass ? 2 : 1)) / $snapshot['frames']);
        render_ffmpeg($settings, array_merge($inputs, ['-filter_complex', $graph, '-map', $current, '-frames:v', (string) $scene['frames']],
            render_video_encode($settings), [$movie]), $work, $deadline, $percent);
        $movies[] = $movie;
        if ($multiPass && $i > 0) unlink($work . '/' . $previous);
    }
    if ($multiPass) unlink($work . '/' . $base);
    return [$movies, $fallback];
}

function render_compose(array $snapshot, string $work, float $deadline, callable $progress): array
{
    $settings = $snapshot['encoding'];
    $preferences = $snapshot['preferences'];
    $duration = $snapshot['duration'];
    render_copy_fonts($work);

    $voice = render_checked_asset('voiceovers', $snapshot['voice'], 'Restore the selected narration file or review a new render.');
    $voiceSeconds = render_audio_duration($settings['render_ffprobe'], $voice, min($deadline, microtime(true) + 8));
    if (abs($voiceSeconds - $snapshot['voice']['seconds']) > .001 || $voiceSeconds > $duration + .001) {
        throw new InvalidArgumentException('The private narration duration changed. Review the current campaign and render another version.');
    }
    [$movies, $fallback] = render_stage_video($snapshot, $work, $deadline, $progress);
    $playlist = implode("\n", array_map(static fn ($movie) => 'file ' . $movie, $movies)) . "\n";
    if (file_put_contents($work . '/timeline.txt', $playlist, LOCK_EX) === false) throw new InvalidArgumentException('The working folder could not save the scene list.');
    $inputs = array_merge(['-protocol_whitelist', 'file', '-f', 'concat', '-safe', '1', '-i', 'timeline.txt'], render_input($voice));
    $mix = '[1:a]aformat=sample_rates=48000:channel_layouts=stereo,volume=' . ($preferences['voice_volume'] / 100)
        . ",apad,atrim=duration={$duration}[voice]";
    $map = '[voice]';
    if ($snapshot['music'] && $preferences['music_volume'] > 0) {
        $music = render_checked_asset('music', $snapshot['music'], 'Restore the selected music file or review a new render.');
        $inputs = array_merge($inputs, render_input($music, ['-stream_loop', '-1']));
        $fade = min(.5, $duration / 4);
        $fadeOut = $duration - $fade;
        $volume = $preferences['music_volume'] / 100;
        $mix .= ";[2:a]aformat=sample_rates=48000:channel_layouts=stereo,volume=$volume,atrim=duration=$duration,"
            . "afade=t=in:d=$fade,afade=t=out:st=$fadeOut:d={$fade}[music];[voice][music]amix=inputs=2:duration=first:normalize=0[mix]";
        $map = '[mix]';
    }
    $mix .= ';' . $map . 'alimiter=limit=0.90:level=0:latency=1[audio]';
    $progress('finalizing', 'Mixing audio and assembling MP4', 89);
    render_ffmpeg($settings, array_merge($inputs, ['-filter_complex', $mix, '-map', '0:v:0', '-map', '[audio]',
        '-c:v', 'copy', '-c:a', $settings['render_audio_codec'], '-b:a', $settings['render_audio_kbps'] . 'k',
        '-t', (string) $duration, '-movflags', '+faststart', '-map_metadata', '-1', 'video.mp4']), $work, $deadline,
        static fn ($s) => $progress('finalizing', 'Mixing audio and assembling MP4', 89 + min(8, 8 * $s / $duration)));

    $progress('finalizing', 'Verifying MP4 and generating thumbnail', 97);
    $file = $work . '/video.mp4';
    $output = render_probe($settings['render_ffprobe'], $file, $deadline);
    $streams = array_column($output['streams'] ?? [], null, 'codec_type');
    $seconds = (float) ($output['format']['duration'] ?? 0);
    $tolerance = max(.08, 2 / $snapshot['fps']);
    [$rate, $denominator] = array_pad(explode('/', $streams['video']['avg_frame_rate'] ?? '0/1'), 2, 1);

    if (($streams['video']['codec_name'] ?? '') !== 'h264' || ($streams['audio']['codec_name'] ?? '') !== 'aac'
        || ($streams['video']['pix_fmt'] ?? '') !== 'yuv420p' || (int) ($streams['video']['nb_frames'] ?? 0) !== $snapshot['frames']
        || !(int) $denominator || abs((float) $rate / (int) $denominator - $snapshot['fps']) > .01
        || ($streams['video']['width'] ?? 0) !== $snapshot['width'] || ($streams['video']['height'] ?? 0) !== $snapshot['height']
        || abs($seconds - $duration) > $tolerance || abs((float) ($streams['video']['duration'] ?? 0) - $duration) > $tolerance
        || abs((float) ($streams['audio']['duration'] ?? 0) - $duration) > $tolerance || !is_readable($file) || filesize($file) <= 0) {
        throw new InvalidArgumentException('The final MP4 failed video, audio or duration validation. Check the inputs and rendering environment.');
    }
    render_ffmpeg($settings, array_merge(render_input($file, ['-ss', (string) min($duration / 2, 1.0)]),
        ['-map', '0:v:0', '-frames:v', '1', '-vf', 'scale=360:360:force_original_aspect_ratio=decrease:force_divisible_by=2',
            '-threads', '1', '-update', '1', 'thumbnail.jpg']), $work, $deadline);
    if (!is_file($work . '/thumbnail.jpg') || !filesize($work . '/thumbnail.jpg')) throw new InvalidArgumentException('A thumbnail could not be generated.');
    return ['seconds' => $seconds, 'bytes' => filesize($file), 'thumbnail_bytes' => filesize($work . '/thumbnail.jpg'), 'cut_fallback' => $fallback];
}

function render_copy_fonts(string $work): void
{
    $source = dirname(__DIR__) . '/assets/fonts/render';
    $files = [
        'NotoSansDevanagari-Regular.ttf', 'NotoSansDevanagari-Bold.ttf',
        'NotoSans-Regular.ttf', 'NotoSans-Bold.ttf',
        'NotoSerifDevanagari-Regular.ttf', 'NotoSerifDevanagari-Bold.ttf',
    ];
    if (!@mkdir($work . '/fonts', 0700)) throw new InvalidArgumentException('PHP could not create a private folder for the render fonts.');
    foreach ($files as $name) {
        $font = $source . '/' . $name;
        if (!is_file($font) || !is_readable($font) || !@filesize($font) || !@copy($font, $work . '/fonts/' . $name)) {
            throw new InvalidArgumentException('Restore the readable bundled font ' . $name . ' under assets/fonts/render, then test again.');
        }
    }
}

function render_test_environment(array $settings): array
{
    $results = [];
    $record = static function (string $label, string $status, string $detail) use (&$results): void {
        $results[] = compact('label', 'status', 'detail');
    };
    $check = static function (string $label, callable $test, string $failure = 'Test failed') use ($record): bool {
        try {
            $record($label, 'Available', $test());
            return true;
        } catch (InvalidArgumentException $error) {
            $record($label, $failure, $error->getMessage());
            return false;
        }
    };

    $process = $check('PHP process execution', static function (): string {
        foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close'] as $function) {
            if (!function_exists($function)) throw new InvalidArgumentException('Ask the host to enable ' . $function . ' for web PHP and PHP CLI.');
        }
        return 'PHP ' . PHP_VERSION . ' (' . PHP_SAPI . '). Executable checks below exercise these functions.';
    }, 'Missing');
    $deadline = microtime(true) + 15;
    $binaries = [];
    foreach (['ffmpeg' => 'FFmpeg', 'ffprobe' => 'FFprobe', 'qrencode' => 'QRencode'] as $name => $label) {
        $configured = $settings['render_' . $name];
        if ($name === 'qrencode' && $configured === '') {
            $record($label, 'Optional', 'Set a QRencode path to enable website QR overlays. Ordinary video renders can proceed.');
            continue;
        }
        try {
            $binaries[$name] = render_binary($name, $configured);
        } catch (InvalidArgumentException $error) {
            $record($label, 'Configuration required', $error->getMessage());
            continue;
        }
        if (!$process) {
            $record($label, 'Configuration required', 'Enable PHP process execution to test this executable.');
            continue;
        }
        $check($label, static function () use ($binaries, $name, $deadline): string {
            $output = render_process([$binaries[$name], $name === 'qrencode' ? '--version' : '-version'],
                null, min($deadline, microtime(true) + 3));
            if (!preg_match('/\b' . $name . ' version ([a-zA-Z0-9.+_:~-]+)/i', $output, $match)) {
                throw new InvalidArgumentException('The executable did not report a recognized version.');
            }
            return 'Version ' . $match[1] . ' responded to the version check.';
        });
    }

    $output = $root = $work = $outputCheck = null;
    $key = 'test-' . bin2hex(random_bytes(16));
    try {
        $check('Private asset storage', static function (): string {
            $directory = private_asset_directory('', true);
            if (!is_readable($directory)) throw new InvalidArgumentException('Give PHP read and write access to the private asset folder.');
            return 'The private asset folder is readable and writable.';
        }, 'Configuration required');
        foreach (['output' => 'Final video folder', 'work' => 'Temporary working folder'] as $type => $label) {
            $check($label, static function () use ($settings, $type, $key, &$output, &$root, &$work, &$outputCheck): string {
                $folder = render_folder($settings['render_' . $type . '_folder'], true);
                if ($type === 'output') $output = $folder;
                else $root = $folder;
                if ($root === $output) throw new InvalidArgumentException('Choose separate folders for final videos and working files.');
                $trial = $folder . '/' . $key;
                if (!@mkdir($trial, 0700)) throw new InvalidArgumentException('Give PHP permission to create a directory in this folder.');
                if ($type === 'output') $outputCheck = $trial;
                else $work = $trial;
                if (@file_put_contents($trial . '/write-check', 'ok') !== 2 || @file_get_contents($trial . '/write-check') !== 'ok') {
                    throw new InvalidArgumentException('PHP could not write and read a temporary file here.');
                }
                return 'Created an isolated directory and verified a temporary file.';
            }, 'Configuration required');
        }
        foreach (['Final video disk space' => $output, 'Working disk space' => $root] as $label => $folder) {
            if ($folder === null) continue;
            $check($label, static function () use ($folder, $settings): string {
                $bytes = @disk_free_space($folder);
                if ($bytes === false) throw new InvalidArgumentException('PHP could not read the filesystem’s available space.');
                $space = number_format($bytes / 1048576, 0) . ' MiB free on the filesystem.';
                if ($bytes < (int) $settings['render_free_mb'] * 1048576) {
                    throw new InvalidArgumentException($space . ' This is below the reserve set in Render Settings.');
                }
                return $space . ' Confirm the separate cPanel account quota before scheduling large renders.';
            });
        }

        $fonts = $check('Bundled Noto fonts', static function () use ($work): string {
            if ($work === null) throw new InvalidArgumentException('Configure the working folder so PHP can load the bundled fonts.');
            render_copy_fonts($work);
            return 'Verified all six static Devanagari and Latin font files by copying them into the diagnostic folder.';
        }, $work === null ? 'Configuration required' : 'Missing');

        if ($process && isset($binaries['ffmpeg'])) {
            $check('FFmpeg subtitle and overlay filters', static function () use ($binaries, $deadline): string {
                $filters = render_process([$binaries['ffmpeg'], '-hide_banner', '-filters'], null, min($deadline, microtime(true) + 3));
                $missing = array_filter(['ass', 'overlay'], static fn ($filter) => !preg_match('/^\s*[.A-Z]+\s+' . $filter . '\s+/m', $filters));
                if ($missing) throw new InvalidArgumentException('Ask the host for an FFmpeg build with these filters enabled: ' . implode(', ', $missing) . '.');
                return 'ASS (libass) and overlay are listed. ' . (preg_match('/\bxfade\s+VV->V\b/', $filters)
                    ? 'Crossfade is available.' : 'Crossfade is optional. Renders can use hard cuts.');
            }, 'Missing');
        }
        if ($process && $fonts && isset($binaries['ffmpeg'], $binaries['ffprobe'])) {
            $check('H.264, AAC and video composition', static function () use ($work, $settings, $binaries, $deadline): string {
                $settings['render_ffmpeg'] = $binaries['ffmpeg'];
                $fps = (int) $settings['render_fps'];
                $snapshot = ['width' => 320, 'height' => 180, 'fps' => $fps, 'encoding' => $settings,
                    'brand_colors' => ['#3B414F','#454B5A'], 'preferences' => [
                        'subtitle' => 'modern_bold', 'branding' => false, 'cta_position' => 'top',
                    ]];
                render_write_subtitles($snapshot, ['frames' => $fps, 'subtitle' => 'हिन्दी • English • आज का offer'], $work . '/captions.ass');
                render_ffmpeg($settings, ['-f', 'lavfi', '-i', 'color=c=blue:s=320x180:r=' . $fps,
                    '-f', 'lavfi', '-i', 'color=c=yellow:s=32x32:r=' . $fps,
                    '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo',
                    '-filter_complex', '[0:v][1:v]overlay=8:8,' . render_ass_filter() . '[video]', '-map', '[video]', '-map', '2:a',
                    '-t', '1', '-c:v', $settings['render_video_codec'], '-pix_fmt', 'yuv420p', '-preset', $settings['render_preset'],
                    '-threads', $settings['render_threads'], '-c:a', $settings['render_audio_codec'], 'sample.mp4'], $work, $deadline);
                $probe = render_probe($binaries['ffprobe'], $work . '/sample.mp4', $deadline);
                $types = array_column($probe['streams'] ?? [], 'codec_name', 'codec_type');
                if (($types['video'] ?? '') !== 'h264' || ($types['audio'] ?? '') !== 'aac') {
                    throw new InvalidArgumentException('The sample lacked H.264 video or AAC audio.');
                }
                return 'FFmpeg created a one-second MP4 using ASS subtitles and an overlay. FFprobe confirmed both codecs.';
            });
        } else {
            $record('H.264, AAC and video composition', 'Configuration required', 'Resolve the executable, working folder or font checks before testing the sample video.');
        }

        if ($process && $work !== null && isset($binaries['qrencode'])) {
            $check('QR PNG generation', static function () use ($binaries, $work, $deadline): string {
                [$png] = render_qr_image($binaries['qrencode'], 'https://example.com/', 1080, min($deadline, microtime(true) + 3));
                if (@file_put_contents($work . '/sample-qr.png', $png) !== strlen($png)) {
                    throw new InvalidArgumentException('PHP could not save the generated QR image into the working folder.');
                }
                return 'QRencode generated a valid PNG and PHP saved it privately.';
            });
        }
    } finally {
        if ($work !== null) {
            foreach (glob($work . '/fonts/*.ttf') as $font) @unlink($font);
            @rmdir($work . '/fonts');
            foreach (['write-check', 'captions.ass', 'sample.mp4', 'sample-qr.png'] as $file) @unlink($work . '/' . $file);
            @rmdir($work);
        }
        if ($outputCheck !== null) {
            @unlink($outputCheck . '/write-check');
            @rmdir($outputCheck);
        }
    }
    return $results;
}
