<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Resume extends Model
{
    public const STATUS_PENDING = 'pending';     // uploaded, the text is being read

    public const STATUS_READY = 'ready';         // the text is ready to use

    public const STATUS_FAILED = 'failed';       // the file couldn't be read (an image PDF...)

    public const STATUS_REJECTED = 'rejected';   // not a CV, or not an IT CV

    protected $fillable = [
        'user_id',
        'title',
        'original_filename',
        'file_path',
        'extracted_text',
        'status',
        'error_message',
        'scope',
    ];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(ResumeAnalysis::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ResumeVersion::class);
    }

    /** The newest review of this CV (any status: the list shows "analyzing…" too). */
    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(ResumeAnalysis::class)->latestOfMany();
    }

    /** The newest AI-improved version of this CV (saved in "My CV versions"). */
    public function latestImproved(): HasOne
    {
        return $this->hasOne(ResumeVersion::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('type', ResumeVersion::TYPE_ENHANCED));
    }
}
