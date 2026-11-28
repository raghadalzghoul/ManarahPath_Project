<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SkillGap extends Model
{
    protected $fillable = [
        'user_id',
        'job_post_id',
        'job_fit_analysis_id',
        'skill_name',
        'importance',
        'reason',
        'status',
    ];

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

    public function planItems(): HasMany
    {
        return $this->hasMany(GrowthPlanItem::class);
    }
}
