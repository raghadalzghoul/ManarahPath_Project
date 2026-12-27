<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveJobApplicationRequest;
use App\Http\Resources\JobApplicationResource;
use App\Models\JobApplication;
use App\Models\JobFitAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Application tracker: the jobs a candidate saved or applied to, by status (a board). Free for everyone. */
class JobApplicationController extends Controller
{
    private const RELATIONS = ['jobFitAnalysis:id,match_score,status', 'resume:id,title,original_filename', 'resumeVersion:id,title'];

    /** GET /api/applications  →  every application, by status then position */
    public function index(Request $request): AnonymousResourceCollection
    {
        $applications = $request->user()->jobApplications()
            ->with(self::RELATIONS)
            ->orderBy('position')
            ->latest('updated_at')
            ->get();

        return JobApplicationResource::collection($applications);
    }

    /** POST /api/applications  →  a new card (from a Job-Fit analysis, or typed by hand) */
    public function store(SaveJobApplicationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        if (! empty($data['job_fit_analysis_id'])) {
            $fit = JobFitAnalysis::with('jobPost')->find($data['job_fit_analysis_id']);

            // Already on the board? Return that one instead of a duplicate.
            if ($existing = $user->jobApplications()->where('job_fit_analysis_id', $fit->id)->first()) {
                return (new JobApplicationResource($existing->load(self::RELATIONS)))->response()->setStatusCode(200);
            }

            $data += [
                'job_post_id' => $fit->job_post_id,
                'title' => $fit->jobPost?->title ?? 'Job',
                'company' => $fit->jobPost?->company_name ?: 'Company',
                'resume_id' => $fit->resume_id,
                'resume_version_id' => $fit->resume_version_id,
            ];
        }

        $status = $data['status'] ?? 'saved';
        $data['status'] = $status;
        $data['position'] = 0;
        if ($status !== 'saved' && empty($data['applied_at'])) {
            $data['applied_at'] = now()->toDateString();
        }

        // A new card goes on top of its column.
        $application = DB::transaction(function () use ($user, $status, $data) {
            $user->jobApplications()->where('status', $status)->increment('position');

            return $user->jobApplications()->create($data);
        });

        return (new JobApplicationResource($application->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /**
     * PATCH /api/applications/{application}  →  edit, or move (status + position).
     * Moving to "applied" (or further) for the first time fills applied_at with today.
     */
    public function update(SaveJobApplicationRequest $request, JobApplication $application): JobApplicationResource
    {
        Gate::authorize('update', $application);

        $data = $request->validated();
        unset($data['job_fit_analysis_id']); // the link to the analysis doesn't change

        $moving = isset($data['status']) && $data['status'] !== $application->status;
        if ($moving && $data['status'] !== 'saved' && ! $application->applied_at && ! array_key_exists('applied_at', $data)) {
            $data['applied_at'] = now()->toDateString();
        }

        DB::transaction(function () use ($request, $application, $data) {
            if (array_key_exists('position', $data) || isset($data['status'])) {
                $status = $data['status'] ?? $application->status;
                $position = $data['position'] ?? 0;

                // Make room in the target column, at the new position.
                $request->user()->jobApplications()
                    ->where('status', $status)
                    ->whereKeyNot($application->id)
                    ->where('position', '>=', $position)
                    ->increment('position');

                $data['position'] = $position;
            }

            $application->update($data);
        });

        return new JobApplicationResource($application->fresh(self::RELATIONS));
    }

    /** DELETE /api/applications/{application} */
    public function destroy(JobApplication $application): Response
    {
        Gate::authorize('delete', $application);

        $application->delete();

        return response()->noContent();
    }
}
