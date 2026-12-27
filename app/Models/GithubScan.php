<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GithubScan extends Model
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'github_url',
        'github_username',
        'status',
        'repos_scanned',
        'repos',
        'tips',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'repos' => 'array',
            'tips' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(GithubSkillFinding::class);
    }
}
