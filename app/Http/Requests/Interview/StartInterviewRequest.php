<?php

namespace App\Http\Requests\Interview;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/interviews/{interview}/start
 * { "camera_consent": true }  — there is no interview without the camera.
 */
class StartInterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked in the controller (InterviewPolicy)
    }

    public function rules(): array
    {
        return [
            'camera_consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'camera_consent.accepted' => 'Please agree to the camera analysis to start the interview.',
        ];
    }
}
