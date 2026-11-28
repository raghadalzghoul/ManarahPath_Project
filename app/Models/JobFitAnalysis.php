<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobFitAnalysis extends Model
{
    protected $fillable = [
        'user_id',
        'job_post_id',
        'resume_id',
        'resume_version_id',
        'status',
        'match_score',
        'matched_requirements',
        'missing_requirements',
        'recommendations',
        'ai_meta',
    ];

    protected function casts(): array
    {
        return [
            'matched_requirements' => 'array',
            'missing_requirements' => 'array',
            'recommendations' => 'array',
            'ai_meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function resumeVersion(): BelongsTo
    {
        return $this->belongsTo(ResumeVersion::class);
    }

    public function skillGaps(): HasMany
    {
        return $this->hasMany(SkillGap::class);
    }
}
