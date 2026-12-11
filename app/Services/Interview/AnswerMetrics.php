<?php

namespace App\Services\Interview;

use App\Models\InterviewTurn;

/**
 * The numbers of one answer (no AI): how they spoke and how they looked.
 * Raw numbers come from the browser (meta.client); here they become 0-100 scores.
 */
class AnswerMetrics
{
    private const ENGLISH_FILLERS = ['uh', 'um', 'umm', 'uhm', 'er', 'erm', 'ah', 'hmm', 'mm', 'like'];

    // Arabic words made only of these letters can be hesitation sounds ("آآآ", "اممم", "آه")…
    private const ARABIC_SOUND = '/^[آاإأمهـ]+$/u';

    // …except these real words.
    private const ARABIC_WORDS = ['أما', 'اما', 'أمام', 'امام', 'أمه', 'امه', 'مهم', 'هام', 'ماما', 'أمم', 'امم'];

    /** @return array<string, mixed> columns of turn_analyses */
    public function forTurn(InterviewTurn $turn): array
    {
        $client = $turn->meta['client'] ?? [];
        $voice = $client['voice'] ?? [];
        $face = $client['face'] ?? [];

        [$words, $fillers] = $this->countWords((string) $turn->answer_text);

        $speakingMinutes = ($voice['speaking_ms'] ?? 0) / 60000;
        $wpm = $speakingMinutes > 0.05 ? (int) round($words / $speakingMinutes) : null;
        $fillersPerMinute = $speakingMinutes > 0.05 ? round($fillers / $speakingMinutes, 1) : null;

        $rules = config('interview.analysis');

        // ---- Voice
        $paceScore = $this->range($wpm, $rules['pace_wpm']);
        $fillerScore = $this->range($fillersPerMinute, $rules['fillers_per_minute']);
        $pitchScore = $this->range($voice['pitch_cv'] ?? null, $rules['pitch_cv']);
        $volumeScore = $this->range($voice['volume_cv'] ?? null, $rules['volume_cv']);

        $voiceScore = $this->weighted([
            [$paceScore, 0.3],
            [$fillerScore, 0.3],
            [$pitchScore, 0.2],
            [$volumeScore, 0.2],
        ]);

        // ---- Face (eye contact only counts while the face was in the picture)
        $present = $face['present_pct'] ?? null;
        $eyeContact = isset($face['eye_contact_pct'], $present)
            ? (int) round($face['eye_contact_pct'] * $present / 100)
            : null;

        $eyeScore = $this->range($eyeContact, $rules['eye_contact_pct']);
        $headScore = $this->range($face['head_movement'] ?? null, $rules['head_movement']);
        // Not smiling during a technical answer is fine: a smile only adds a little.
        $smileScore = isset($face['smile_pct']) ? (int) min(100, 70 + $face['smile_pct'] * 3) : null;

        $facialScore = $this->weighted([
            [$eyeScore, 0.6],
            [$headScore, 0.25],
            [$smileScore, 0.15],
        ]);

        return [
            // Too short to judge how someone speaks or looks.
            'is_reliable' => ($client['answer_ms'] ?? 0) >= (int) config('interview.min_reliable_answer_seconds') * 1000,

            'speech_pace_wpm' => $wpm,
            'filler_word_count' => $fillers,
            'longest_pause_ms' => $voice['longest_pause_ms'] ?? null,
            'pitch_variation_score' => $pitchScore,
            'volume_steadiness_score' => $volumeScore,
            'voice_score' => $voiceScore,
            'voice_feedback' => [
                'words' => $words,
                'fillers_per_minute' => $fillersPerMinute,
                'first_word_ms' => $voice['first_word_ms'] ?? null,
                'pace_score' => $paceScore,
                'filler_score' => $fillerScore,
            ],

            'eye_contact_pct' => $eyeContact,
            'smile_pct' => isset($face['smile_pct']) ? (int) round($face['smile_pct']) : null,
            'head_movement_score' => $headScore,
            'facial_score' => $facialScore,
            'facial_feedback' => [
                'present_pct' => $present,
                'look_away_count' => $face['look_away_count'] ?? null,
                'eye_score' => $eyeScore,
            ],
        ];
    }

    /**
     * [real words, filler sounds] in a transcript.
     *
     * @return array{0: int, 1: int}
     */
    public function countWords(string $text): array
    {
        $words = 0;
        $fillers = 0;

        foreach (preg_split('/\s+/u', trim($text)) as $token) {
            // Strip punctuation around the word (Unicode-safe: also "،" and "؟").
            $token = mb_strtolower(preg_replace('/^[\p{P}\p{S}]+|[\p{P}\p{S}]+$/u', '', $token));

            if ($token === '') {
                continue;
            }

            $isFiller = in_array($token, self::ENGLISH_FILLERS, true)
                || $token === 'يعني'
                || (preg_match(self::ARABIC_SOUND, $token) && ! in_array($token, self::ARABIC_WORDS, true)
                    && (mb_strlen($token) >= 3 || in_array($token, ['آه', 'اه', 'إه', 'أه', 'مم'], true)));

            $isFiller ? $fillers++ : $words++;
        }

        return [$words, $fillers];
    }

    /** A value → 0-100 with [bad, good from, good until, bad again] (see config). */
    public function range(int|float|null $value, array $range): ?int
    {
        if ($value === null) {
            return null;
        }

        [$lowBad, $lowGood, $highGood, $highBad] = $range;

        $score = match (true) {
            $value >= $lowGood && $value <= $highGood => 100,
            $value < $lowGood => $lowGood == $lowBad ? 100 : 30 + 70 * max(0, ($value - $lowBad) / ($lowGood - $lowBad)),
            default => $highBad == $highGood ? 100 : 30 + 70 * max(0, ($highBad - $value) / ($highBad - $highGood)),
        };

        return (int) round(max(30, min(100, $score)));
    }

    /**
     * A weighted average that ignores missing parts.
     *
     * @param  array<int, array{0: ?int, 1: float}>  $parts
     */
    public function weighted(array $parts): ?int
    {
        $parts = array_filter($parts, fn ($part) => $part[0] !== null);
        $weights = array_sum(array_column($parts, 1));

        if ($weights == 0) {
            return null;
        }

        return (int) round(array_sum(array_map(fn ($part) => $part[0] * $part[1], $parts)) / $weights);
    }
}
