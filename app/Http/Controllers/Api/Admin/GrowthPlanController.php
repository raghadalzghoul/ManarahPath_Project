<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FiltersAdminLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminListRequest;
use App\Http\Resources\Admin\GrowthPlanResource;
use App\Models\GrowthPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GrowthPlanController extends Controller
{
    use FiltersAdminLists;

    /** items_count + completed_items_count (used for the progress %). */
    private function itemCounts(): array
    {
        return [
            'items',
            'items as completed_items_count' => fn (Builder $q) => $q->where('status', 'done'),
        ];
    }

    /**
     * GET /api/admin/growth-plans
     * ?user_id=&status=active|completed|archived&search=(plan title, user)&from=&to=&sort=
     */
    public function index(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $plans = GrowthPlan::query()
            ->with(['user:id,name,email', 'jobPost:id,title,company_name,level'])
            ->withCount($this->itemCounts())
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('title', 'like', "%{$search}%");
                    $this->orWhereUserMatches($q, $search);
                });
            })
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return GrowthPlanResource::collection($plans);
    }

    /** GET /api/admin/growth-plans/{growthPlan}  ->  plan + its steps in order */
    public function show(GrowthPlan $growthPlan): GrowthPlanResource
    {
        $growthPlan->load([
            'user:id,name,email',
            'jobPost:id,title,company_name,level',
            'items' => fn ($query) => $query->orderBy('position')->with('skillGap:id,skill_name,importance'),
        ])->loadCount($this->itemCounts());

        return new GrowthPlanResource($growthPlan);
    }
}
