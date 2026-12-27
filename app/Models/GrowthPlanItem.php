<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a learning plan: learn, practice, or build a project that proves the skill. */
class GrowthPlanItem extends Model
{
    public const TODO = 'todo';

    public const DOING = 'doing';

    public const DONE = 'done';

    protected $fillable = [
        'growth_plan_id',
        'skill_gap_id',
        'type',
        'title',
        'description',
        'search_keywords',
        'estimated_hours',
        'week',
        'proof',
        'cv_project',
        'position',
        'status',
        'due_date',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'search_keywords' => 'array',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function growthPlan(): BelongsTo
    {
        return $this->belongsTo(GrowthPlan::class);
    }

    public function skillGap(): BelongsTo
    {
        return $this->belongsTo(SkillGap::class);
    }
}
