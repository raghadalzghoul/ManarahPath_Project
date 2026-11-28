<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FiltersAdminLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminListRequest;
use App\Http\Resources\Admin\InterviewResource;
use App\Models\Interview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InterviewController extends Controller
{
    use FiltersAdminLists;

    /**
     * GET /api/admin/interviews
     * ?user_id=&status=&type=technical|behavioral|mixed&language=ar|en&search=(job title, user)&from=&to=&sort=
     */
    public function index(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $interviews = Interview::query()
            ->with(['user:id,name,email', 'report:id,interview_id,overall_score'])
            ->withCount('turns')
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('interview_type', $type))
            ->when($filters['language'] ?? null, fn (Builder $q, $language) => $q->where('language', $language))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('job_snapshot->title', 'like', "%{$search}%");
                    $this->orWhereUserMatches($q, $search);
                });
            })
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return InterviewResource::collection($interviews);
    }

    /** GET /api/admin/interviews/{interview}  ->  report + every question/answer with its analysis */
    public function show(Interview $interview): InterviewResource
    {
        $interview->load([
            'user:id,name,email',
            'jobPost:id,title,company_name,level',
            'report',
            'recording',
            'turns' => fn ($query) => $query->orderBy('position')->with('analysis'),
        ])->loadCount('turns');

        return new InterviewResource($interview);
    }
}
