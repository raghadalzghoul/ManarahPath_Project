<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/** Body for PATCH /api/admin/users/{user}/role  ->  { "role": "admin" } */
class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'role' => ['required', 'in:'.User::ROLE_USER.','.User::ROLE_ADMIN],
        ];
    }
}
