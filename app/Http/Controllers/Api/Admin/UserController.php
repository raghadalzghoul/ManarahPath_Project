<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexUsersRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    /** Relations counted for the list + details pages. */
    private const ACTIVITY_COUNTS = [
        'resumes',
        'resumeAnalyses',
        'jobFitAnalyses',
        'interviews',
        'growthPlans',
        'githubScans',
    ];

    /**
     * GET /api/admin/users
     * ?search=&role=user|admin&status=active|suspended&sort=newest|oldest|name|last_login&per_page=15&page=1
     */
    public function index(IndexUsersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $users = User::query()
            ->withCount(['resumes', 'interviews'])
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->tap(fn ($query) => match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->oldest(),
                'name' => $query->orderBy('name'),
                'last_login' => $query->orderByDesc('last_login_at'),
                default => $query->latest(),
            })
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return UserResource::collection($users);
    }

    /**
     * GET /api/admin/users/{user}
     * One user + activity counts + latest subscription.
     */
    public function show(User $user): JsonResponse
    {
        $user->loadCount(self::ACTIVITY_COUNTS);

        $subscription = $user->subscriptions()->latest()->first();

        return response()->json([
            'data' => (new UserResource($user))->resolve(),
            'subscription' => $subscription ? (new SubscriptionResource($subscription))->resolve() : null,
        ]);
    }

    /**
     * PATCH /api/admin/users/{user}/status   body: { "is_active": false }
     * Suspend or activate. Suspending also logs the user out everywhere.
     */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): JsonResponse
    {
        $isActive = $request->boolean('is_active');

        if (! $isActive) {
            if ($error = $this->protectAdminChange($request, $user, 'suspend')) {
                return $error;
            }
        }

        $user->forceFill(['is_active' => $isActive])->save();

        if (! $isActive) {
            $this->logoutEverywhere($user);
        }

        return response()->json([
            'message' => $isActive ? 'User activated.' : 'User suspended and logged out.',
            'data' => new UserResource($user),
        ]);
    }

    /**
     * PATCH /api/admin/users/{user}/role   body: { "role": "admin" }
     */
    public function updateRole(UpdateUserRoleRequest $request, User $user): JsonResponse
    {
        $role = $request->validated('role');

        if ($role === User::ROLE_USER && $user->isAdmin()) {
            if ($error = $this->protectAdminChange($request, $user, 'demote')) {
                return $error;
            }
        }

        $user->forceFill(['role' => $role])->save();

        return response()->json([
            'message' => "Role changed to {$role}.",
            'data' => new UserResource($user),
        ]);
    }

    /**
     * DELETE /api/admin/users/{user}
     * Deletes the user. Their resumes, interviews, analyses, plans... are removed
     * by the cascadeOnDelete foreign keys in the migrations.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($error = $this->protectAdminChange($request, $user, 'delete')) {
            return $error;
        }

        if ($user->subscriptions()->active()->exists()) {
            return response()->json([
                'message' => 'This user has an active subscription. Cancel it before deleting the account.',
            ], 422);
        }

        $this->logoutEverywhere($user);

        // Files on disk (CVs, recordings) are removed by the User model's deleted event.

        // Cashier's subscriptions table has no cascade, so remove old (inactive) ones here.
        $user->subscriptions()->each(function ($subscription) {
            $subscription->items()->delete();
            $subscription->delete();
        });

        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }

    /**
     * Stops an admin from locking themselves out, and keeps at least one active admin.
     * Returns a 422 response if the action is not allowed, otherwise null.
     */
    private function protectAdminChange(Request $request, User $target, string $action): ?JsonResponse
    {
        if ($request->user()->is($target)) {
            return response()->json(['message' => "You can't {$action} your own account."], 422);
        }

        $isLastActiveAdmin = $target->isAdmin()
            && $target->is_active
            && User::admins()->where('is_active', true)->count() <= 1;

        if ($isLastActiveAdmin) {
            return response()->json(['message' => "You can't {$action} the last active admin."], 422);
        }

        return null;
    }

    /** Deletes the user's login sessions (and any API tokens) so they are logged out now. */
    private function logoutEverywhere(User $user): void
    {
        $user->sessions()->delete();
        $user->tokens()->delete();
    }
}
