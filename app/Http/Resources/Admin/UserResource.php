<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The shape of a user in admin API responses.
 * Only these fields are sent to React (no password, stripe ids, etc.).
 * The *_count fields appear only when the controller loaded them with withCount().
 */
class UserResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'locale' => $this->locale,
            'github_url' => $this->github_url,
            'email_verified' => $this->email_verified_at !== null,
            'last_login_at' => $this->dateTime($this->last_login_at),
            'created_at' => $this->dateTime($this->created_at),

            // Activity counts (only when loaded)
            'resumes_count' => $this->whenCounted('resumes'),
            'resume_analyses_count' => $this->whenCounted('resumeAnalyses'),
            'job_fit_analyses_count' => $this->whenCounted('jobFitAnalyses'),
            'interviews_count' => $this->whenCounted('interviews'),
            'growth_plans_count' => $this->whenCounted('growthPlans'),
            'github_scans_count' => $this->whenCounted('githubScans'),
        ];
    }
}
