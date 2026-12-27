<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A learning plan for the skill gaps of one job (Skill Development). */
class GrowthPlan extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ARCHIVED = 'archived';

    public const GENERATION_PENDING = 'pending';

    public const GENERATION_PROCESSING = 'processing';

    public const GENERATION_READY = 'ready';

    public const GENERATION_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'job_post_id',
        'title',
        'hours_per_week',
        'summary',
        'status',
        'generation_status',
        'target_date',
        'error_message',
        'ai_meta',
    ];

    protected function casts(): array
    {
        return [
            'target_date' => 'date',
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

    public function items(): HasMany
    {
        return $this->hasMany(GrowthPlanItem::class);
    }
}
