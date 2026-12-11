<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ResumeAnalysis extends Model
{
    protected $fillable = [
        'user_id',
        'resume_id',
        'resume_version_id',
        'status',
        'overall_score',
        'summary',
        'parsing_issues',
        'strengths',
        'weaknesses',
        'section_feedback',
        'recommendations',
        'ai_meta',
    ];

    protected function casts(): array
    {
        return [
            'parsing_issues' => 'array',
            'strengths' => 'array',
            'weaknesses' => 'array',
            'section_feedback' => 'array',
            'recommendations' => 'array',
            'ai_meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function resumeVersion(): BelongsTo
    {
        return $this->belongsTo(ResumeVersion::class);
    }
}
