<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InterviewReport extends Model
{
    protected $fillable = [
        'interview_id',
        'status',
        'overall_score',
        'content_score',
        'language_score',
        'voice_score',
        'facial_score',
        'summary',
        'strengths',
        'improvement_areas',
        'practice_actions',
        'ai_meta',
    ];

    protected function casts(): array
    {
        return [
            'strengths' => 'array',
            'improvement_areas' => 'array',
            'practice_actions' => 'array',
            'ai_meta' => 'array',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }
}
