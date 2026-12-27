<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GrowthPlanItemResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'type' => $this->type,     // course, project, practice, reading
            'title' => $this->title,
            'description' => $this->description,
            'search_keywords' => $this->search_keywords,
            'estimated_hours' => $this->estimated_hours,
            'week' => $this->week,
            'proof' => $this->proof,
            'status' => $this->status, // todo, doing, done
            'due_date' => $this->dateOnly($this->due_date),
            'completed_at' => $this->dateTime($this->completed_at),
            'skill_gap' => $this->whenLoaded('skillGap', fn () => $this->skillGap ? [
                'id' => $this->skillGap->id,
                'skill_name' => $this->skillGap->skill_name,
                'importance' => $this->skillGap->importance,
            ] : null),
        ];
    }
}
