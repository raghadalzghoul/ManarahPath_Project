<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One job in the candidate's application tracker. */
class JobApplication extends Model
{
    public const STATUSES = ['saved', 'applied', 'interview', 'offer', 'rejected'];

    protected $fillable = [
        'user_id',
        'job_post_id',
        'job_fit_analysis_id',
        'resume_id',
        'resume_version_id',
        'company',
        'title',
        'job_url',
        'location',
        'status',
        'position',
        'applied_at',
        'interview_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'applied_at' => 'date',
            'interview_at' => 'datetime',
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

    public function jobFitAnalysis(): BelongsTo
    {
        return $this->belongsTo(JobFitAnalysis::class);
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
