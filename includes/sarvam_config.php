<?php
require_once __DIR__ . '/settings.php';

const SARVAM_TEXT_LIMIT = 2500;
const SARVAM_SAMPLE_RATES = [8000, 16000, 22050, 24000, 32000, 44100, 48000];
const SARVAM_AUDIO_FORMATS = ['wav' => 'WAV', 'mp3' => 'MP3'];
const SARVAM_MODELS = ['bulbul:v4-flash' => 'Bulbul v4 Flash', 'bulbul:v3' => 'Bulbul v3'];

function sarvam_languages(): array
{
    return [
        'hi-IN' => 'Hindi', 'en-IN' => 'English', 'hinglish' => 'Hinglish',
        'bn-IN' => 'Bengali', 'ta-IN' => 'Tamil', 'te-IN' => 'Telugu', 'gu-IN' => 'Gujarati',
        'kn-IN' => 'Kannada', 'ml-IN' => 'Malayalam', 'mr-IN' => 'Marathi', 'pa-IN' => 'Punjabi', 'od-IN' => 'Odia',
    ];
}

function sarvam_voice_presets(): array
{
    return [
        ['name' => 'Shubh · Hinglish Ads', 'voice_code' => 'shubh_enhi_ads', 'language' => 'hinglish', 'gender' => 'male'],
        ['name' => 'Simran · Hinglish Customer Care', 'voice_code' => 'simran_enhi_customer', 'language' => 'hinglish', 'gender' => 'female'],
        ['name' => 'Ritu · Hindi Customer Care', 'voice_code' => 'ritu_hi_customer', 'language' => 'hi-IN', 'gender' => 'female'],
        ['name' => 'Simran · English Sales', 'voice_code' => 'simran_en_sales', 'language' => 'en-IN', 'gender' => 'female'],
    ];
}

function validate_sarvam_voice(array $voice): void
{
    $model = $voice['model_code'];
    $speaker = $voice['voice_code'];
    if (!isset(SARVAM_MODELS[$model]) || !isset(sarvam_languages()[$voice['language']])) {
        throw new InvalidArgumentException('Choose a supported Sarvam model and language.');
    }
    $pattern = $model === 'bulbul:v4-flash' ? '/\A[a-z0-9]+_[a-z]+_[a-z0-9_]+\z/' : '/\A[a-z]+\z/';
    if (!preg_match($pattern, $speaker)) {
        throw new InvalidArgumentException('Enter a speaker ID for the selected Sarvam model. Check the Sarvam voice catalog.');
    }
    if ($model === 'bulbul:v4-flash' && $voice['language'] === 'hinglish' && !str_contains($speaker, '_enhi_')) {
        throw new InvalidArgumentException('Choose an English–Hindi code-mixed speaker for Hinglish on Bulbul v4 Flash.');
    }
    if (!in_array((int) $voice['sample_rate'], SARVAM_SAMPLE_RATES, true) || !isset(SARVAM_AUDIO_FORMATS[$voice['output_format']])) {
        throw new InvalidArgumentException('Choose a supported Sarvam sample rate and WAV or MP3 output.');
    }
}

function sarvam_preview_sample(string $language): string
{
    return [
        'hi-IN' => 'नमस्ते! यह आपकी आवाज़ का एक छोटा सा नमूना है।',
        'en-IN' => 'Hello! Here is a short sample of your selected voice.',
        'hinglish' => 'नमस्ते! यह आपकी selected voice का एक छोटा सा sample है।',
    ][$language] ?? '';
}
