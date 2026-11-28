<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query parameters for GET /api/admin/users
 * e.g. ?search=ali&role=user&status=active&sort=newest&per_page=15&page=2
 */
class IndexUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // access is already checked by the `admin` middleware
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:user,admin'],
            'status' => ['nullable', 'in:active,suspended'],
            'sort' => ['nullable', 'in:newest,oldest,name,last_login'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ];
    }
}
