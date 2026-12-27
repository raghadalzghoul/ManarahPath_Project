<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

/** The logged-in user's own profile: details, password, and deleting the account. */
class ProfileController extends Controller
{
    /** PATCH /api/profile  →  returns the updated user (same shape as GET /api/user) */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->profileData());

        return response()->json($user);
    }

    /** PATCH /api/profile/password  { current_password, password, password_confirmation } */
    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.different' => 'The new password must be different from the current one.',
        ]);

        $request->user()->forceFill(['password' => $data['password']])->save(); // hashed by the model cast

        return response()->json(['message' => 'Your password was changed.']);
    }

    /**
     * DELETE /api/profile  { password }
     * Deletes the account and EVERYTHING in it: CVs (and their files), analyses, plans, interviews and recordings.
     */
    public function destroy(Request $request): Response
    {
        $request->validate(['password' => ['required', 'current_password:web']], [
            'password.current_password' => 'The password is not correct.',
        ]);

        $user = $request->user();
        abort_if($user->isAdmin(), 403, 'Admin accounts can\'t be deleted from here.');

        $files = $user->storedFilePaths();

        // The rows go together (every table cascades from users); the files only after that worked.
        DB::transaction(fn () => $user->delete());
        Storage::disk('local')->delete($files);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
