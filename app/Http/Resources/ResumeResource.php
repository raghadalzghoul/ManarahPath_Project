<?php

namespace App\Http\Resources;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use App\Models\Resume;
use App\Models\ResumeVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** An uploaded CV, as its owner sees it. */
class ResumeResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title ?: pathinfo($this->original_filename, PATHINFO_FILENAME),
            'original_filename' => $this->original_filename,
            'status' => $this->status, // pending, ready, failed, rejected
            'error_message' => $this->error_message,
            'field' => $this->scope['field'] ?? null,
            'years_experience' => $this->scope['years_experience'] ?? null,
            'word_count' => $this->extracted_text ? str_word_count($this->extracted_text) : null,
            // A short preview, so the user can check we read the right file.
            'preview' => $this->status === Resume::STATUS_READY ? Str::limit($this->extracted_text, 400) : null,
            'file_url' => route('resumes.file', $this->id),
            // The latest review and the latest improved version, so the CV list can link straight to them.
            'analysis' => $this->whenLoaded('latestAnalysis', fn () => $this->latestAnalysis ? [
                'id' => $this->latestAnalysis->id,
                'status' => $this->latestAnalysis->status,
                'score' => $this->latestAnalysis->overall_score,
            ] : null),
            'improved' => $this->whenLoaded('latestImproved', fn () => $this->latestImproved ? [
                'id' => $this->latestImproved->id,
                'status' => $this->latestImproved->status,
            ] : null),
            'created_at' => $this->dateTime($this->created_at),
        ];
    }
}
