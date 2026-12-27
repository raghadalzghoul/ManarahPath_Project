<?php

namespace App\Http\Resources;

use App\Services\Resume\ResumeContent;
use App\Services\Resume\ResumeEnhancer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ResumeVersion */
class ResumeVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'resume_id' => $this->resume_id,
            'title' => $this->title,
            'type' => $this->type,
            'job_post_id' => $this->job_post_id,
            'status' => $this->status,
            'template' => $this->template,
            'content' => $this->content,
            'changes' => $this->changes ?? [],
            'to_do' => $this->to_do ?? [],
            // How many places wait for a real number from the candidate.
            'placeholders' => $this->content
                ? substr_count(json_encode($this->content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ResumeEnhancer::PLACEHOLDER)
                : 0,
            // What is still needed before the PDF can be downloaded (empty = ready).
            'missing' => $this->content ? ResumeContent::missingForPdf($this->content) : [],
            'error_message' => $this->error_message,
            // The latest review and the latest improved version of this CV (for the CV list).
            'analysis' => $this->whenLoaded('latestAnalysis', fn () => $this->latestAnalysis ? [
                'id' => $this->latestAnalysis->id,
                'status' => $this->latestAnalysis->status,
                'score' => $this->latestAnalysis->overall_score,
                'outdated' => $this->updated_at > $this->latestAnalysis->created_at,
            ] : null),
            'improved' => $this->when($request->routeIs('resume-versions.index'), function () {
                $improved = $this->resource->latestImproved();

                return $improved ? ['id' => $improved->id, 'status' => $improved->status] : null;
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
