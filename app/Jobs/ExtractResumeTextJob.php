<?php

namespace App\Jobs;

use App\Models\Resume;
use App\Services\Resume\ResumeScopeGuard;
use App\Services\Resume\ResumeTextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Right after an upload: read the CV's text, then check it is an English IT CV.
 *   ready    → every feature can use it
 *   failed   → the file can't be read (an image / scanned PDF...)
 *   rejected → not a CV, not IT, or not in English
 */
class ExtractResumeTextJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 60;

    public function __construct(public Resume $resume)
    {
    }

    public function handle(ResumeTextExtractor $extractor, ResumeScopeGuard $guard): void
    {
        if ($this->resume->status !== Resume::STATUS_PENDING) {
            return;
        }

        $path = Storage::disk('local')->path($this->resume->file_path);
        $extension = pathinfo($this->resume->file_path, PATHINFO_EXTENSION);

        try {
            $text = $extractor->extract($path, $extension);
        } catch (Throwable $e) {
            report($e);
            $this->markFailed('We couldn\'t read this file. Please upload it again, or save it as a new PDF or DOCX.');

            return;
        }

        // Almost no text = the PDF is a picture (a scanned or photographed CV).
        if (mb_strlen($text) < (int) config('manarah.resume.min_text_chars')) {
            $this->markFailed('This file looks like an image, so its text can\'t be read (job websites can\'t read it either). '
                .'Export your CV from Word or Google Docs as a PDF, or upload the DOCX file.');

            return;
        }

        $scope = $guard->check($text);

        $error = match (true) {
            ! $scope['is_resume'] => 'This file doesn\'t look like a CV. Please upload your CV.',
            ! $scope['is_it'] => 'ManaraPath is made for technology (IT) graduates, and this CV is outside the IT field.',
            ! $scope['english'] => 'Please upload the English version of your CV.',
            default => null,
        };

        $this->resume->forceFill([
            'extracted_text' => $text,
            'scope' => $scope,
            'status' => $error ? Resume::STATUS_REJECTED : Resume::STATUS_READY,
            'error_message' => $error,
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed('Something went wrong while reading your CV. Please try uploading it again.');
    }

    private function markFailed(string $message): void
    {
        $this->resume->forceFill([
            'status' => Resume::STATUS_FAILED,
            'error_message' => $message,
        ])->save();
    }
}
