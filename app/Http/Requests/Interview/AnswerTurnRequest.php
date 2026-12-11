<?php

namespace App\Http\Requests\Interview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /api/interviews/{interview}/turns/{turn}/answer
 * { "transcript": "...", "skipped": false, "client": { "answer_ms": 54000 } }
 */
class AnswerTurnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked in the controller (InterviewPolicy)
    }

    public function rules(): array
    {
        return [
            'transcript' => ['nullable', 'string', 'max:20000'],
            'skipped' => ['sometimes', 'boolean'],

            // Numbers measured in the browser during this answer (never video or images)
            'client' => ['nullable', 'array'],
            'client.answer_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],

            // Face (MediaPipe in the browser)
            'client.face' => ['nullable', 'array'],
            'client.face.samples' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'client.face.present_pct' => ['nullable', 'numeric', 'between:0,100'],
            'client.face.eye_contact_pct' => ['nullable', 'numeric', 'between:0,100'],
            'client.face.smile_pct' => ['nullable', 'numeric', 'between:0,100'],
            'client.face.head_movement' => ['nullable', 'numeric', 'between:0,1000'],
            'client.face.look_away_count' => ['nullable', 'integer', 'min:0', 'max:100000'],

            // Voice (our AudioWorklet)
            'client.voice' => ['nullable', 'array'],
            'client.voice.speaking_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
            'client.voice.first_word_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
            'client.voice.longest_pause_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
            'client.voice.volume_mean' => ['nullable', 'numeric', 'between:0,1'],
            'client.voice.volume_cv' => ['nullable', 'numeric', 'between:0,100'],
            'client.voice.pitch_mean_hz' => ['nullable', 'numeric', 'between:0,2000'],
            'client.voice.pitch_cv' => ['nullable', 'numeric', 'between:0,100'],
        ];
    }

    /** An empty answer is only allowed when the candidate pressed "Skip". */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->boolean('skipped') && blank($this->input('transcript'))) {
                    $validator->errors()->add('transcript', 'Please answer the question, or skip it.');
                }
            },
        ];
    }
}