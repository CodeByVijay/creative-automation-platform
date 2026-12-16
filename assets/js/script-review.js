(function () {
    'use strict';

    function spokenWords(text) {
        return text.match(/[\p{L}\p{M}\p{N}]+(?:[-'’\u200c\u200d][\p{L}\p{M}\p{N}]+)*/gu) || [];
    }

    window.reviewScriptQuality = function (text, scenes, profile, language, duration) {
        const nativeScript = new RegExp('\\p{Script=' + profile.script + '}', 'u');
        const minimumRate = profile.min_wpm * profile.pace;
        const maximumRate = profile.max_wpm * profile.pace;
        const scriptWords = spokenWords(text);
        const words = scriptWords.length;
        const minimum = Math.max(1, Math.round(duration * minimumRate / 60));
        const maximum = Math.max(minimum, Math.round(duration * maximumRate / 60));
        const warnings = [];

        function usesExpectedScript(copy) {
            const letterWords = spokenWords(copy).filter(word => /\p{L}/u.test(word));
            const nativeWords = letterWords.filter(word => nativeScript.test(word)).length;
            const share = language === 'Hinglish' ? 0.5 : 0.75;
            return nativeWords >= Math.ceil(letterWords.length * share);
        }

        if (text.trim()) {
            if (!usesExpectedScript(text)) {
                warnings.push(language === 'Hinglish'
                    ? 'Write the Hindi portions in Devanagari and keep familiar English words in Latin script.'
                    : 'Check the narration. Write ' + language + ' in ' + profile.script + ' script.');
            } else if (language === 'Hinglish' && words >= 6 && !/\p{Script=Latin}/u.test(text)) {
                warnings.push('Check that the Hinglish sounds conversational. Use familiar English words where they fit naturally.');
            }
            if (duration > 0 && words > maximum) {
                warnings.push('The narration may run long. Trim it to about ' + maximum + ' spoken words and leave room for pauses.');
            } else if (duration > 0 && words < minimum) {
                warnings.push('The narration is below the suggested range. Preview its pace and check whether the remaining time suits the visuals.');
            }
            if (profile.max_chars > 0 && Array.from(text.trim()).length > profile.max_chars) {
                warnings.push('Shorten the narration to ' + profile.max_chars + ' characters to fit the configured voice.');
            }
            if (/\p{Extended_Pictographic}|\b(?:https?:\/\/|www\.)|[!?]{2,}/iu.test(text)) {
                warnings.push('Remove emojis, web addresses and repeated punctuation that can interrupt text-to-speech.');
            }
        }

        const subtitlesToReview = [];
        const missingSubtitles = [];
        const keywordsToReview = [];
        const timingToReview = [];
        scenes.forEach((scene, index) => {
            const sceneNumber = index + 1;
            const seconds = Number(scene.duration_seconds);
            const subtitle = (scene.on_screen_text || '').trim();
            const narration = (scene.narration || '').trim();
            const keywords = (scene.keywords || '').trim();
            if ((subtitle && !usesExpectedScript(subtitle)) || (narration && !usesExpectedScript(narration))) {
                subtitlesToReview.push(sceneNumber);
            }
            if (narration && !subtitle) {
                missingSubtitles.push(sceneNumber);
            }
            if (keywords && (!/\p{Script=Latin}/u.test(keywords) || /(?!\p{Script=Latin})\p{L}/u.test(keywords))) {
                keywordsToReview.push(sceneNumber);
            }
            if (seconds > 0 && spokenWords(narration).length > Math.max(1, Math.round(seconds * maximumRate / 60))) {
                timingToReview.push(sceneNumber);
            }
        });
        if (subtitlesToReview.length) {
            warnings.push('Check the narration and subtitles for scene ' + subtitlesToReview.join(', ') + ' for ' + language + ' formatting.');
        }
        if (missingSubtitles.length) {
            warnings.push('Add subtitles for the spoken lines in scene ' + missingSubtitles.join(', ') + '.');
        }
        if (keywordsToReview.length) {
            warnings.push('Use English stock search phrases for scene ' + keywordsToReview.join(', ') + '.');
        }
        if (timingToReview.length) {
            warnings.push('Check the narration length against the time available for scene ' + timingToReview.join(', ') + '.');
        }
        const sceneNarration = spokenWords(scenes.map(scene => scene.narration).join(' '));
        if (words && sceneNarration.length && sceneNarration.join(' ').toLowerCase() !== scriptWords.join(' ').toLowerCase()) {
            warnings.push('Check that the full voiceover script matches the storyboard narration in scene order.');
        }

        return {words, minimum, maximum, seconds: Math.ceil(words * 120 / (minimumRate + maximumRate)), warnings};
    };
})();
