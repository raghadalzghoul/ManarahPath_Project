<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SkillGap extends Model
{
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const CLOSED = 'closed';

    /** The job post that holds the skills a candidate adds by hand (not from Job-Fit). */
    public const OWN_GOALS_TITLE = 'My own learning goals';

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
