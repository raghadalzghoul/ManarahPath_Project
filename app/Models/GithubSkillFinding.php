<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GithubSkillFinding extends Model
{
    protected $fillable = [
        'github_scan_id',
        'user_id',
        'skill_name',
        'category',
        'repo_name',
        'evidence_url',
        'evidence_summary',
        'found_in_resume',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'found_in_resume' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function githubScan(): BelongsTo
    {
        return $this->belongsTo(GithubScan::class);
    }
}
