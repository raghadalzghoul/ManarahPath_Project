<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Interview extends Model

{


    public const STATUS_PREPARING = 'preparing';     
    public const STATUS_READY = 'ready';            
    public const STATUS_IN_PROGRESS = 'in_progress'; 
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id',
        'job_post_id',
        'resume_id',
        'resume_version_id',
        'job_snapshot',
        'language',
        'interview_type',
        'experience_years',
        'question_plan',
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
            'question_plan' => 'array',
            'experience_years' => 'integer',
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


    /** Seconds left before the time limit (0 when time is up, null before start). */
    public function secondsLeft(): ?int
    {
        $deadline = $this->deadline();

        if (! $deadline) {
            return null;
        }

        return max(0, (int) now()->diffInSeconds($deadline, false));
    }

    /** Seconds since the interview started (0 before start). */
    public function elapsedSeconds(): int
    {
        return $this->started_at ? (int) $this->started_at->diffInSeconds(now()) : 0;
    }

    /**
     * Words the live speech-to-text should recognize well ("REST", "Laravel"...):
     * the job title, its requirements and the topics of the planned questions.
     */
    public function sttKeyterms(): array
    {
        $job = $this->job_snapshot ?? [];

        return collect(preg_split('/[,،;\n•|\/]+/u', (string) ($job['requirements'] ?? '')))
            ->prepend($job['title'] ?? null)
            ->merge(collect($this->question_plan ?? [])->pluck('focus'))
            ->map(fn ($term) => trim((string) $term, " \t-*.()"))
            ->filter(fn ($term) => mb_strlen($term) >= 2 && mb_strlen($term) <= 40)
            ->unique(fn ($term) => mb_strtolower($term))
            ->take(20)
            ->values()
            ->all();
    }
}
