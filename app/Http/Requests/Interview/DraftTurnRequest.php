<?php

namespace App\Http\Requests\Interview;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/interviews/{interview}/turns/{turn}/draft
 * Sent automatically when the candidate goes silent: { "transcript": "what they said so far" }
 */
class DraftTurnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked in the controller (InterviewPolicy)
    }

    public function rules(): array
    {
        return [
            'transcript' => ['required', 'string', 'max:20000'],
        ];
    }
}