<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\JsonResponse;

/** The logged-in user's own profile. */
class ProfileController extends Controller
{
    /** PATCH /api/profile  →  returns the updated user (same shape as GET /api/user) */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        return response()->json($user);
    }
}
