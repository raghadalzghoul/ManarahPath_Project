<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared query parameters for the admin list endpoints (resumes, interviews, ...).
 * e.g. ?user_id=3&status=ready&search=laravel&from=2026-11-01&to=2026-11-30&sort=newest&per_page=15&page=2
 * Each controller uses only the filters that make sense for it.
 */
class AdminListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // access is already checked by the `admin` middleware
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', 'max:20'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', 'in:newest,oldest,score_high,score_low'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],

            // Section-specific filters
            'min_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'type' => ['nullable', 'string', 'max:20'],
            'language' => ['nullable', 'in:ar,en'],
            'importance' => ['nullable', 'in:high,medium,low'],
        ];
    }
}
