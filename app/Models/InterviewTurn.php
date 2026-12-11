<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InterviewTurn extends Model
{
       protected $fillable = [
        'interview_id',
        'position',
        'plan_index',
        'follow_up_to_id',
        'question_text',
        'question_audio_path',
        'answer_text',
        'answer_audio_path',
        'asked_at',
        'answered_at',
        'video_start_ms',
        'video_end_ms',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'plan_index' => 'integer',
            'asked_at' => 'datetime',
            'answered_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    public function followUpTo(): BelongsTo
    {
        return $this->belongsTo(InterviewTurn::class, 'follow_up_to_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(InterviewTurn::class, 'follow_up_to_id');
    }

    public function analysis(): HasOne
    {
        return $this->hasOne(TurnAnalysis::class);
    }


    /** A follow-up asks deeper about a main question (it is not part of the plan). */
    public function isFollowUp(): bool
    {
        return $this->follow_up_to_id !== null;
    }

    /** The candidate didn't understand: the same question, explained more simply. */
    public function isClarification(): bool
    {
        return ($this->meta['source'] ?? null) === 'clarify';
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null;
    }
}
