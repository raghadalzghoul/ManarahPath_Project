<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResumeVersionResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,          // enhanced, created, tailored
            'language' => $this->language,  // ar, en
            'template' => $this->template,
            'job_post_id' => $this->job_post_id,
            'created_at' => $this->dateTime($this->created_at),
        ];
    }
}
