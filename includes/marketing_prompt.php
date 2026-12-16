<?php
require_once __DIR__ . '/settings.php';

function recommended_marketing_prompt(): string
{
    return <<<'PROMPT'
Write as an experienced Indian advertising copywriter. Match the audience's register and the brief's tone. Use concrete, everyday situations and short lines that sound natural when read aloud. Proofread for grammar, idiom and flow in the selected language. Avoid literal translations, stock AI phrases, filler and repeated sentences or selling points.

For a full ad, open with a specific hook that earns attention in the first few seconds. Show a relatable customer problem, introduce the product or service clearly, and connect supported benefits to what the customer can actually do, feel or enjoy. Make the emotional payoff believable. Close with one clear, compelling action the audience can take. Combine beats naturally in short ads. For a scene revision, keep the existing scene's role in the ad and revise only that scene.

Use the brief, brand and selected catalog entries as the source of facts. Keep names accurate. Omit unsupported prices, offers, comparisons, guarantees, testimonials, performance and health claims. If details are missing, work with what is supplied. Keep the intent of the requested call to action and phrase it naturally in the selected language.

Use the selected language for the full script, each scene's narration and every subtitle. Hindi uses natural Hindi in Devanagari. Hinglish uses natural conversational Hindi in Devanagari with familiar English words in Latin script where people would use them in speech. English uses natural English suited to the audience. Tamil, Telugu and Marathi use their own writing systems. Keep necessary names and spelling exceptions brief.

Fit the full narration to the supplied spoken-word target and leave room for pauses. Keep each scene's line short enough to speak within its own time. The full script must match the scene narration in order, with each spoken line appearing once. Use normal sentence punctuation for text-to-speech. Omit emojis, decorative symbols, production cues, phonetic spellings and raw URLs from spoken copy. Write numbers and abbreviations the way they should be spoken where needed.

Use on_screen_text for short, readable subtitles that match each scene's narration. Keep subtitle text empty for silent scenes. Give each scene a distinct, practical visual that supports the message. Describe actual product shots when the product needs to be identifiable. Supply short English stock search phrases in keywords, describing visible subjects, actions and settings.
PROMPT;
}

function marketing_prompt_template(PDO $db, array $defaults, bool $lock = false): ?array
{
    $id = (int) ($defaults['marketing_prompt_template_id'] ?? 0);
    if (!$id) {
        return null;
    }
    $query = $db->prepare("SELECT id, instructions FROM prompt_templates WHERE id=? AND campaign_type='default_marketing'"
        . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$id]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function script_default_voice(array $voices, int $id): ?array
{
    foreach ($voices as $voice) {
        if ((int) $voice['id'] === $id) {
            return $voice;
        }
    }
    return null;
}

function script_narration_profiles(?array $voice): array
{
    $profiles = [
        'en' => ['script' => 'Latin', 'min_wpm' => 112, 'max_wpm' => 137],
        'hi' => ['script' => 'Devanagari', 'min_wpm' => 112, 'max_wpm' => 135],
        'hinglish' => ['script' => 'Devanagari', 'min_wpm' => 112, 'max_wpm' => 137],
        'ta' => ['script' => 'Tamil', 'min_wpm' => 105, 'max_wpm' => 128],
        'te' => ['script' => 'Telugu', 'min_wpm' => 105, 'max_wpm' => 128],
        'mr' => ['script' => 'Devanagari', 'min_wpm' => 110, 'max_wpm' => 135],
    ];
    $voiceLanguage = explode('-', (string) ($voice['language'] ?? ''))[0];
    foreach ($profiles as $code => &$profile) {
        $matchesVoice = $voiceLanguage === $code
            || (in_array($code, ['hi', 'hinglish'], true) && in_array($voiceLanguage, ['hi', 'hinglish'], true));
        $profile['pace'] = $matchesVoice ? max(0.5, min(2, (float) ($voice['speed'] ?: 1))) : 1;
        $profile['max_chars'] = $matchesVoice ? (int) $voice['max_chars'] : 0;
    }
    unset($profile);
    return $profiles;
}
