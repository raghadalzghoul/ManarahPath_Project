<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobPost extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'company_name',
        'level',
        'description',
        'requirements',
        'scope',
    ];

    protected function casts(): array
    {
        return ['scope' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fitAnalyses(): HasMany
    {
        return $this->hasMany(JobFitAnalysis::class);
    }

    public function skillGaps(): HasMany
    {
        return $this->hasMany(SkillGap::class);
    }

    public function growthPlans(): HasMany
    {
        return $this->hasMany(GrowthPlan::class);
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }
}
