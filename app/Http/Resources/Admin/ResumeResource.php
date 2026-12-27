<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResumeResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'has_extracted_text' => filled($this->extracted_text),
            'error_message' => $this->error_message,           // why a CV failed / was refused
            'scope' => $this->scope,                           // the IT check (is_it, years_experience, field...)
            'created_at' => $this->dateTime($this->created_at),
            'updated_at' => $this->dateTime($this->updated_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'analyses_count' => $this->whenCounted('analyses'),
            'versions_count' => $this->whenCounted('versions'),

            // Details page only
            'extracted_text' => $this->when($request->routeIs('admin.resumes.show'), $this->extracted_text),
            'analyses' => ResumeAnalysisResource::collection($this->whenLoaded('analyses')),
            'versions' => ResumeVersionResource::collection($this->whenLoaded('versions')),
        ];
    }
}
