<?php

namespace App\Http\Requests;

use App\Services\Github\GithubClient;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH /api/profile  { name?, gender? ("male" | "female"), github_url? (username or link, or empty) } */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a user only edits their own profile
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:100'],
            'gender' => ['sometimes', 'in:male,female'],
            'github_url' => ['sometimes', 'nullable', 'string', 'max:200', function ($attribute, $value, $fail) {
                if ($value !== null && trim($value) !== '' && ! GithubClient::username($value)) {
                    $fail('Please write your GitHub username or profile link, e.g. https://github.com/your-name');
                }
            }],
        ];
    }

    /** The data to save: the name trimmed, and the GitHub link always as https://github.com/username. */
    public function profileData(): array
    {
        $data = $this->validated();

        if (array_key_exists('name', $data)) {
            $data['name'] = trim($data['name']);
        }
        if (array_key_exists('github_url', $data)) {
            $username = $data['github_url'] ? GithubClient::username($data['github_url']) : null;
            $data['github_url'] = $username ? "https://github.com/{$username}" : null;
        }

        return $data;
    }
}
