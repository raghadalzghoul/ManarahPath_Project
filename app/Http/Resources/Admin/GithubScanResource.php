<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GithubScanResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'github_url' => $this->github_url,
            'github_username' => $this->github_username,
            'status' => $this->status, // pending, processing, ready, failed
            'repos_scanned' => $this->repos_scanned,
            'error_message' => $this->error_message,
            'created_at' => $this->dateTime($this->created_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'findings_count' => $this->whenCounted('findings'),

            // Details page only
            'repos' => $this->when($request->routeIs('admin.github-scans.show'), $this->repos),
            'tips' => $this->when($request->routeIs('admin.github-scans.show'), $this->tips),
            'findings' => $this->whenLoaded('findings', fn () => $this->findings->map(fn ($finding) => [
                'id' => $finding->id,
                'skill_name' => $finding->skill_name,
                'category' => $finding->category, // language, framework, tool, database
                'repo_name' => $finding->repo_name,
                'evidence_url' => $finding->evidence_url,
                'evidence_summary' => $finding->evidence_summary,
                'found_in_resume' => $finding->found_in_resume,
                'status' => $finding->status,     // pending, confirmed, dismissed
            ])),
        ];
    }
}
