<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GrowthPlanResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status, // active, completed, archived
            'generation_status' => $this->generation_status, // the AI writing the plan: pending, processing, ready, failed
            'hours_per_week' => $this->hours_per_week,
            'summary' => $this->summary,
            'error_message' => $this->error_message,
            'target_date' => $this->dateOnly($this->target_date),
            'created_at' => $this->dateTime($this->created_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'job_post' => new JobPostSummaryResource($this->whenLoaded('jobPost')),
            'items_count' => $this->whenCounted('items'),
            'completed_items_count' => $this->whenCounted('completed_items'),
            'progress_pct' => $this->when(
                isset($this->items_count, $this->completed_items_count),
                fn () => $this->items_count > 0 ? (int) round($this->completed_items_count / $this->items_count * 100) : 0
            ),

            // Details page only
            'items' => GrowthPlanItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
