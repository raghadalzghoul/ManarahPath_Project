<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SkillGap */
class SkillGapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'skill_name' => $this->skill_name,
            'importance' => $this->importance,
            'reason' => $this->reason,
            'status' => $this->status,
            'job_post_id' => $this->job_post_id,
        ];
    }
}
