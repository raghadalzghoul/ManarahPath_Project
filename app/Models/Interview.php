<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Interview extends Model
{
    protected $fillable = [
        'user_id',
        'job_post_id',
        'resume_id',
        'resume_version_id',
        'job_snapshot',
        'language',
        'interview_type',
        'status',
        'time_limit_seconds',
        'started_at',
        'ended_at',
        'duration_seconds',
        'ended_reason',
    ];

    protected function casts(): array
    {
        return [
            'job_snapshot' => 'array',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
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

    public function recording(): HasOne
    {
        return $this->hasOne(InterviewRecording::class);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(InterviewTurn::class);
    }

    public function report(): HasOne
    {
        return $this->hasOne(InterviewReport::class);
    }

    /** Server-side deadline: started_at + time_limit_seconds. */
    public function deadline(): ?\Illuminate\Support\Carbon
    {
        return $this->started_at?->copy()->addSeconds($this->time_limit_seconds);
    }
}
