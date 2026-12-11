<?php

namespace App\Services\Interview;

use App\Models\Interview;
use App\Models\InterviewTurn;
use App\Services\AI\AiException;
use App\Services\AI\ElevenLabsClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The interviewer's voice: turns questions into audio files (private disk).
 */
class QuestionAudio
{
    public function __construct(private ElevenLabsClient $tts)
    {
    }

    /** Where a planned question's audio is saved. */
    public static function planPath(Interview $interview, int $index): string
    {
        return "interviews/{$interview->id}/plan-{$index}.mp3";
    }

    /**
     * Generate the audio of every planned question, in order (question 1 first).
     * One failure does not stop the rest: a missing file is generated live later.
     *
     * @return int how many questions have audio
     */
    public function generatePlan(Interview $interview): int
    {
        $disk = Storage::disk('local');
        $done = 0;

        foreach ($interview->question_plan ?? [] as $index => $question) {
            $path = self::planPath($interview, $index);

            if ($disk->exists($path)) { // retry-safe: don't pay twice
                $done++;
                continue;
            }

            try {
                $disk->put($path, $this->tts->speak($question['text'], $interview->language, 'planned')['audio']);
                $done++;
            } catch (AiException $e) {
                Log::warning("Interview #{$interview->id}: audio for question {$index} failed.", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $done;
    }

    /**
     * A fixed sentence ("filler" or "closing"): generated once per language, then reused by every interview.
     *
     * @return string the file path (private disk)
     *
     * @throws AiException
     */
    public function clip(string $name, string $language): string
    {
        $text = config("interview.{$name}.{$language}") ?? config("interview.{$name}.en");
        $voice = config("interview.tts.{$language}") ?? config('interview.tts.en');

        // The fingerprint changes if the text, the voice or the model changes → a new file is made automatically.
        $hash = substr(md5($text.$voice['voice'].$voice['planned_model']), 0, 8);
        $path = "clips/{$language}/{$name}-{$hash}.mp3";

        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            $disk->put($path, $this->tts->speak($text, $language, 'planned')['audio']);
        }

        return $path;
    }

    /** @throws AiException */
    public function clipResponse(string $name, string $language): BinaryFileResponse
    {
        return response()->file(Storage::disk('local')->path($this->clip($name, $language)), [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** Where a live-generated question's audio is saved (follow-ups, or a plan file that wasn't ready). */
    public static function turnPath(InterviewTurn $turn): string
    {
        return "interviews/{$turn->interview_id}/turn-{$turn->id}.mp3";
    }

    /**
     * The question's voice for the browser:
     * ① saved before → the file  ② planned + file ready → the file  ③ otherwise → live stream (saved for next time)
     *
     * @throws AiException  if live generation fails (nothing was sent yet)
     */
    public function response(Interview $interview, InterviewTurn $turn): SymfonyResponse
    {
        $disk = Storage::disk('local');
        $path = $turn->question_audio_path;

        if (! $path && $turn->plan_index !== null && $disk->exists(self::planPath($interview, $turn->plan_index))) {
            $path = self::planPath($interview, $turn->plan_index);
            $turn->forceFill(['question_audio_path' => $path])->save();
        }

        if ($path && $disk->exists($path)) {
            // file() supports "Range" requests (needed by Safari to play audio).
            return response()->file($disk->path($path), [
                'Content-Type' => 'audio/mpeg',
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        return $this->streamLive($interview, $turn);
    }

    /** Send each chunk to the browser as soon as ElevenLabs sends it, and keep a copy. */
    private function streamLive(Interview $interview, InterviewTurn $turn): StreamedResponse
    {
        // Called BEFORE the response starts: if it fails, the controller can still return 503.
        $body = $this->tts->stream($turn->question_text, $interview->language, 'live');

        return response()->stream(function () use ($body, $turn) {
            $audio = '';

            while (! $body->eof()) {
                $chunk = $body->read(8192);
                $audio .= $chunk;

                echo $chunk;

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }

            // Reached only if the whole audio arrived (a disconnect stops the script before this).
            if ($audio !== '') {
                $path = self::turnPath($turn);
                Storage::disk('local')->put($path, $audio);
                $turn->forceFill(['question_audio_path' => $path])->save();
            }
        }, 200, [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'no-store',
            'X-Accel-Buffering' => 'no', // tells Nginx not to hold the chunks (production)
        ]);
    }
}
