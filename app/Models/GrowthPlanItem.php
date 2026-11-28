<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GrowthPlanItem extends Model
{
    protected $fillable = [
        'growth_plan_id',
        'skill_gap_id',
        'type',
        'title',
        'description',
        'search_keywords',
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
