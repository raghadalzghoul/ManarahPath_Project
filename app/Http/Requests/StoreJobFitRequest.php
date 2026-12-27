<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A Job-Fit analysis: a job (new, or one analyzed before) + ONE CV (an uploaded CV or a CV version). */
class StoreJobFitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->user()->id;
        $min = (int) config('manarah.job_fit.min_description_chars');
        $max = (int) config('manarah.job_fit.max_description_chars');

        return [
            'job_post_id' => ['nullable', 'integer', Rule::exists('job_posts', 'id')->where('user_id', $userId)],
            'job' => ['required_without:job_post_id', 'array'],
            'job.title' => ['required_without:job_post_id', 'string', 'min:2', 'max:150'],
            'job.company_name' => ['nullable', 'string', 'max:120'],
            'job.description' => ['required_without:job_post_id', 'string', "min:{$min}", "max:{$max}"],

            'resume_id' => ['nullable', 'required_without:resume_version_id', 'prohibits:resume_version_id', 'integer',
                Rule::exists('resumes', 'id')->where('user_id', $userId)],
            'resume_version_id' => ['nullable', 'required_without:resume_id', 'integer',
                Rule::exists('resume_versions', 'id')->where('user_id', $userId)],
        ];
    }

    public function messages(): array
    {
        return [
            'job.description.min' => 'Please paste the full job post (responsibilities and requirements).',
            'resume_id.required_without' => 'Please choose the CV to compare with this job.',
            'resume_version_id.required_without' => 'Please choose the CV to compare with this job.',
        ];
    }
}
