<?php

namespace App\Http\Requests\Interview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/interviews
 * The job comes from an existing job post of THIS user, or is typed in the form.
 */
class StoreInterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // any logged-in user can create their own interview
    }

    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            // Either a saved job post (must belong to this user)...
            'job_post_id' => ['nullable', 'integer', Rule::exists('job_posts', 'id')->where('user_id', $userId)],

            // ...or a job typed in the form.
            'job' => ['required_without:job_post_id', 'array'],
            'job.title' => ['required_with:job', 'string', 'max:150'],
            'job.company_name' => ['nullable', 'string', 'max:150'],
            'job.level' => ['nullable', 'string', 'max:30'],
            'job.description' => ['nullable', 'string', 'max:5000'],
            'job.requirements' => ['nullable', 'string', 'max:5000'],

            // Optional: practice for a job analyzed in Job-Fit (its job, its CV, its strengths and gaps).
            'job_fit_analysis_id' => ['nullable', 'integer', Rule::exists('job_fit_analyses', 'id')->where('user_id', $userId)],

            // Optional CV (must belong to this user)
            'resume_id' => ['nullable', 'integer', Rule::exists('resumes', 'id')->where('user_id', $userId)],
            'resume_version_id' => ['nullable', 'integer', Rule::exists('resume_versions', 'id')->where('user_id', $userId)],

            'language' => ['required', 'in:ar,en'],
            'interview_type' => ['required', 'in:technical,behavioral,mixed'],

            // Optional: helps the AI choose the difficulty (especially without a CV).
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:40'],
        ];
    }
}