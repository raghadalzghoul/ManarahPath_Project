<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InterviewRecording extends Model
{
    protected $fillable = [
        'interview_id',
        'storage_key',
        'status',
        'duration_seconds',
        'size_bytes',
        'expires_at',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }
}
