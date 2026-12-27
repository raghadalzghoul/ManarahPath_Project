<?php

namespace App\Jobs;

use App\Models\ResumeVersion;
use App\Services\Resume\ResumeContent;
use App\Services\Resume\ResumeEnhancer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Prepares the "enhanced" version of an uploaded CV in the background. */
class EnhanceResumeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 200;

    public function __construct(public ResumeVersion $version)
    {
    }

    public function handle(ResumeEnhancer $enhancer): void
    {
        $version = $this->version;

        if ($version->status === ResumeVersion::STATUS_READY) {
            return;
        }

        $version->forceFill(['status' => ResumeVersion::STATUS_PROCESSING])->save();

        // The source: another CV version (built in the editor…) or the uploaded file.
        $source = ResumeVersion::find($version->ai_meta['source_version_id'] ?? null);

        if ($source) {
            $text = ResumeContent::toText((array) $source->content);
            $review = $source->analyses()->where('status', 'ready')->latest('id')->first();
        } else {
            $text = (string) $version->resume?->extracted_text;
            $review = $version->resume?->analyses()->where('status', 'ready')->latest('id')->first();
        }

        $result = $enhancer->enhance($text, $review?->recommendations ?? []);

        $version->forceFill([
            'status' => ResumeVersion::STATUS_READY,
            'content' => $result['data']['cv'],
            'changes' => $result['data']['changes'],
            'to_do' => $result['data']['to_do'],
            'error_message' => null,
            'ai_meta' => array_merge($version->ai_meta ?? [], $result['meta']),
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->version->forceFill([
            'status' => ResumeVersion::STATUS_FAILED,
            'error_message' => 'The improvement didn\'t finish. Please try again.',
        ])->save();
    }
}
