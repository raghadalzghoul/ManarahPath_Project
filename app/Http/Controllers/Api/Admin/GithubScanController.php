<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FiltersAdminLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminListRequest;
use App\Http\Resources\Admin\GithubScanResource;
use App\Models\GithubScan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GithubScanController extends Controller
{
    use FiltersAdminLists;

    /**
     * GET /api/admin/github-scans
     * ?user_id=&status=pending|processing|ready|failed&search=(github username, user)&from=&to=&sort=
     */
    public function index(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $scans = GithubScan::query()
            ->with('user:id,name,email')
            ->withCount('findings')
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('github_username', 'like', "%{$search}%");
                    $this->orWhereUserMatches($q, $search);
                });
            })
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return GithubScanResource::collection($scans);
    }

    /** GET /api/admin/github-scans/{githubScan}  ->  scan + every skill found with evidence */
    public function show(GithubScan $githubScan): GithubScanResource
    {
        $githubScan->load([
            'user:id,name,email',
            'findings' => fn ($query) => $query->orderBy('category')->orderBy('skill_name'),
        ])->loadCount('findings');

        return new GithubScanResource($githubScan);
    }
}
