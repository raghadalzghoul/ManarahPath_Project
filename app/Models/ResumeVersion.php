<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A CV written in the structured shape (content = JSON), used by Enhance, the Builder and the PDF.
 *   enhanced = the AI improved an uploaded CV · created = built in the Builder · tailored = for one job
 */
class ResumeVersion extends Model
{
    public const TYPE_ENHANCED = 'enhanced';

    public const TYPE_CREATED = 'created';

    public const TYPE_TAILORED = 'tailored';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'resume_id',
        'job_post_id',
        'title',
        'type',
        'status',
        'language',
        'content',
        'changes',
        'to_do',
        'error_message',
        'ai_meta',
        'template',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'changes' => 'array',
            'to_do' => 'array',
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

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(ResumeAnalysis::class);
    }

    /** The newest review of this version (any status). */
    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(ResumeAnalysis::class)->latestOfMany();
    }

    /** The newest AI-improved version made from this one. */
    public function latestImproved(): ?self
    {
        return self::where('user_id', $this->user_id)
            ->where('type', self::TYPE_ENHANCED)
            ->where('ai_meta->source_version_id', $this->id)
            ->latest('id')
            ->first();
    }
}
