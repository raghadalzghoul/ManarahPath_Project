<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FiltersAdminLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminListRequest;
use App\Http\Resources\Admin\SubscriptionResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Laravel\Cashier\Subscription;

class SubscriptionController extends Controller
{
    use FiltersAdminLists;

    /**
     * GET /api/admin/subscriptions
     * ?user_id=&status=(stripe status: active, trialing, past_due, canceled...)&search=(user)&from=&to=&sort=
     */
    public function index(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $subscriptions = Subscription::query()
            ->with('user:id,name,email')
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $q) => $this->orWhereUserMatches($q, $search)
            ))
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters, statusColumn: 'stripe_status'))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return SubscriptionResource::collection($subscriptions);
    }

    /** GET /api/admin/subscriptions/{subscription} */
    public function show(Subscription $subscription): SubscriptionResource
    {
        return new SubscriptionResource($subscription->load('user:id,name,email'));
    }
}
