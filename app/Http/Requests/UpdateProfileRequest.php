<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** PATCH /api/profile  { "name"?: "...", "gender"?: "male" | "female" } */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a user only edits their own profile
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'gender' => ['sometimes', 'in:male,female'],
        ];
    }
}
