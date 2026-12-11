<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TurnAnalysis extends Model
{
    protected $fillable = [
        'interview_turn_id',
        'status',
        'is_reliable',
        'content_score',
        'content_feedback',
        'language_score',
        'language_feedback',
        'speech_pace_wpm',
        'filler_word_count',
        'longest_pause_ms',
        'pitch_variation_score',
        'volume_steadiness_score',
        'voice_score',
        'voice_feedback',
        'eye_contact_pct',
        'smile_pct',
        'head_movement_score',
        'facial_score',
        'facial_feedback',
        'timeline',
        'overall_score',
        'ai_meta',
    ];

    protected function casts(): array
    {
        return [
            'content_feedback' => 'array',
            'language_feedback' => 'array',
            'voice_feedback' => 'array',
            'facial_feedback' => 'array',
            'timeline' => 'array',
            'ai_meta' => 'array',
            'is_reliable' => 'boolean',
        ];
    }

    public function interviewTurn(): BelongsTo
    {
        return $this->belongsTo(InterviewTurn::class);
    }
}
