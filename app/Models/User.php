<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Billable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, Billable;

    public const ROLE_USER = 'user';
    public const ROLE_ADMIN = 'admin';

    /** Files to remove from storage once this user is deleted (filled in the deleting event). */
    protected array $filesToDelete = [];

    protected static function booted(): void
    {
        // The database rows (resumes, interviews...) are removed by cascadeOnDelete,
        // but files on disk are not. Collect their paths BEFORE the rows disappear...
        static::deleting(function (User $user) {
            $user->filesToDelete = $user->storedFilePaths();
        });

        // ...and delete the files only AFTER the user was really deleted.
        static::deleted(function (User $user) {
            if ($user->filesToDelete === []) {
                return;
            }

            try {
                Storage::disk(config('filesystems.default'))->delete($user->filesToDelete);
            } catch (\Throwable $e) {
                // A missing/locked file must not break the account deletion.
                Log::warning("Could not delete files of deleted user #{$user->id}", [
                    'files' => $user->filesToDelete,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * How the AI must address this user. Arabic grammar changes with gender ("قدّمتَ" / "قدّمتِ"),
     * so the AI is told, never left to guess it from the name.
     */
    public function genderForAi(): string
    {
        return match ($this->gender) {
            'female' => 'The candidate is a woman: in Arabic, always address her with feminine forms.',
            'male' => 'The candidate is a man: in Arabic, always address him with masculine forms.',
            default => 'The candidate\'s gender is unknown: in Arabic, use neutral phrasing and never guess it from the name.',
        };
    }

    /** Paths of every file this user uploaded (CV files + interview recordings). */
    public function storedFilePaths(): array
    {
        $resumeFiles = $this->resumes()->whereNotNull('file_path')->pluck('file_path');

        $recordings = InterviewRecording::whereHas('interview', fn ($query) => $query->where('user_id', $this->id))
            ->whereNotNull('storage_key')
            ->pluck('storage_key');

        return $resumeFiles->merge($recordings)->filter()->unique()->values()->all();
    }

    protected $fillable = [
        'name',
        'gender',
        'email',
        'password',
        'locale',
        'github_url',
        'video_analysis_consent_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'video_analysis_consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    // 'role' and 'is_active' are intentionally NOT in $fillable,
    // so nobody can make themselves admin through the register form.
    // Set them with forceFill() or direct assignment.

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function scopeAdmins($query)
    {
        return $query->where('role', self::ROLE_ADMIN);
    }

    // A user can upload several CVs (see the allow_multiple_resumes migration).
    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function resumes(): HasMany
    {
        return $this->hasMany(Resume::class);
    }

    // The most recently uploaded CV.
    public function resume(): HasOne
    {
        return $this->hasOne(Resume::class)->latestOfMany();
    }

    public function resumeVersions(): HasMany
    {
        return $this->hasMany(ResumeVersion::class);
    }

    public function resumeAnalyses(): HasMany
    {
        return $this->hasMany(ResumeAnalysis::class);
    }

    public function jobPosts(): HasMany
    {
        return $this->hasMany(JobPost::class);
    }

    public function jobFitAnalyses(): HasMany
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

    public function githubScans(): HasMany
    {
        return $this->hasMany(GithubScan::class);
    }

    public function githubSkillFindings(): HasMany
    {
        return $this->hasMany(GithubSkillFinding::class);
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }

    // Login sessions (sessions table). Used to log the user out from the admin panel.
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }
}
