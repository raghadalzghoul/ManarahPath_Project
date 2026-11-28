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
        'follow_up_to_id',
        'question_text',
        'answer_text',
        'asked_at',
        'answered_at',
        'video_start_ms',
        'video_end_ms',
    ];

    protected function casts(): array
    {
        return [
            'asked_at' => 'datetime',
            'answered_at' => 'datetime',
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
}
