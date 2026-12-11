<?php

namespace App\Http\Requests\Resume;

use Illuminate\Foundation\Http\FormRequest;

/** POST /api/resumes  (multipart)  file: PDF or DOCX, title?: "My CV" */
class StoreResumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf,docx', 'max:'.config('manarah.resume.max_kb')],
            'title' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Please upload a PDF or DOCX file.',
            'file.max' => 'The file must be 5 MB or smaller.',
        ];
    }
}
