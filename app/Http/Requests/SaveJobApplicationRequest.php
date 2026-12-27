<?php

namespace App\Http\Requests;

use App\Models\JobApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or edit (PATCH) an application. On POST, company + title are required
 * unless it comes from a Job-Fit analysis (they are copied from its job).
 */
class SaveJobApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked by the policy (PATCH) and the exists rules below
    }

    public function rules(): array
    {
        $userId = $this->user()->id;
        $creating = $this->isMethod('post');
        $fromFit = $creating && $this->filled('job_fit_analysis_id');
        $required = $creating && ! $fromFit ? 'required' : 'sometimes';

        return [
            'job_fit_analysis_id' => ['nullable', 'integer', Rule::exists('job_fit_analyses', 'id')->where('user_id', $userId)],
            'resume_id' => ['nullable', 'integer', Rule::exists('resumes', 'id')->where('user_id', $userId)],
            'resume_version_id' => ['nullable', 'integer', Rule::exists('resume_versions', 'id')->where('user_id', $userId)],
            'company' => [$required, 'string', 'min:1', 'max:150'],
            'title' => [$required, 'string', 'min:2', 'max:150'],
            'job_url' => ['nullable', 'url:http,https', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(JobApplication::STATUSES)],
            'position' => ['sometimes', 'integer', 'min:0'],
            'applied_at' => ['nullable', 'date', 'before_or_equal:today'],
            'interview_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return [
            'job_url.url' => 'Please paste the full link of the job post (starting with https://).',
            'applied_at.before_or_equal' => 'The application date can\'t be in the future.',
        ];
    }
}
