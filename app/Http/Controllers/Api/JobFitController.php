<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\UsageLimits;
use App\Http\Requests\StoreJobFitRequest;
use App\Http\Resources\JobFitAnalysisResource;
use App\Http\Resources\ResumeVersionResource;
use App\Jobs\AnalyzeJobFitJob;
use App\Jobs\TailorResumeJob;
use App\Models\JobFitAnalysis;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\ResumeVersion;
use App\Services\Scope\JobScopeGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Job-Fit: how well one of my CVs matches a job post, requirement by requirement. */
class JobFitController extends Controller
{
    /** GET /api/job-fit  →  my analyses, newest first */
    public function index(Request $request): AnonymousResourceCollection
    {
        $analyses = $request->user()->jobFitAnalyses()
            ->with(['jobPost', 'resume', 'resumeVersion'])
            ->latest('id')
            ->limit(30)
            ->get();

        return JobFitAnalysisResource::collection($analyses);
    }

    /** POST /api/job-fit  →  check the job is IT, save it, and analyze in the background */
    public function store(StoreJobFitRequest $request, JobScopeGuard $guard, UsageLimits $limits): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $limits->ensureCan($user, 'job_fit'); // free plan: a few a month

        // The CV must have been read (an uploaded file) or be ready (a version).
        if (! empty($data['resume_id'])) {
            $resume = Resume::find($data['resume_id']);
            abort_unless($resume->status === Resume::STATUS_READY, 409, 'This CV can\'t be used: it wasn\'t read successfully.');
        } else {
            $version = ResumeVersion::find($data['resume_version_id']);
            abort_unless($version->status === ResumeVersion::STATUS_READY && $version->content, 409, 'This CV version isn\'t ready yet.');
        }

        // An existing job (analyze again) or a new one.
        $jobPost = ! empty($data['job_post_id']) ? JobPost::find($data['job_post_id']) : null;

        if (! $jobPost) {
            $job = [
                'title' => trim($data['job']['title']),
                'company_name' => trim($data['job']['company_name'] ?? '') ?: null,
                'description' => trim($data['job']['description']),
            ];

            // ManaraPath is only for IT jobs for fresh graduates.
            $scope = $guard->check($job);

            if (in_array($scope['status'], [JobScopeGuard::NOT_IT, JobScopeGuard::INVALID], true)) {
                throw ValidationException::withMessages(['job.title' => JobScopeGuard::refusal($scope['status'])]);
            }

            $jobPost = $user->jobPosts()->create($job + [
                'level' => in_array($scope['level'] ?? null, ['intern', 'junior', 'mid', 'senior'], true) ? $scope['level'] : null,
                'scope' => $scope,
            ]);
        }

        $analysis = $user->jobFitAnalyses()->create([
            'job_post_id' => $jobPost->id,
            'resume_id' => $data['resume_id'] ?? null,
            'resume_version_id' => $data['resume_version_id'] ?? null,
            'status' => JobFitAnalysis::STATUS_PENDING,
        ]);

        AnalyzeJobFitJob::dispatch($analysis);

        return (new JobFitAnalysisResource($analysis->load(['jobPost', 'resume', 'resumeVersion'])))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/job-fit/{analysis} */
    public function show(JobFitAnalysis $analysis): JobFitAnalysisResource
    {
        Gate::authorize('view', $analysis);

        return new JobFitAnalysisResource($analysis->load(['jobPost', 'resume', 'resumeVersion'])->loadCount('skillGaps'));
    }

    /** POST /api/job-fit/{analysis}/tailor  →  a new CV version tailored to this job (prepared in the background) */
    public function tailor(Request $request, JobFitAnalysis $analysis, UsageLimits $limits): JsonResponse
    {
        Gate::authorize('view', $analysis);
        $limits->ensureCan($request->user(), 'cv_tailor');

        abort_unless($analysis->status === JobFitAnalysis::STATUS_READY, 409, 'Wait until the analysis is ready.');
        abort_unless($analysis->jobPost && ($analysis->resumeVersion || $analysis->resume), 409, 'The job or the CV of this analysis was deleted.');

        $cvTitle = $analysis->resumeVersion?->title
            ?? ($analysis->resume->title ?: pathinfo((string) $analysis->resume->original_filename, PATHINFO_FILENAME));

        $version = $request->user()->resumeVersions()->create([
            'resume_id' => $analysis->resume_id ?? $analysis->resumeVersion?->resume_id,
            'job_post_id' => $analysis->job_post_id,
            'title' => Str::limit("{$cvTitle} - {$analysis->jobPost->title}", 115, ''),
            'type' => ResumeVersion::TYPE_TAILORED,
            'status' => ResumeVersion::STATUS_PENDING,
            'language' => 'en',
            'ai_meta' => ['job_fit_analysis_id' => $analysis->id],
        ]);

        TailorResumeJob::dispatch($version);

        return (new ResumeVersionResource($version))->response()->setStatusCode(201);
    }

    /** GET /api/job-fit/{analysis}/tailored  →  the latest CV tailored to this job (data: null if none) */
    public function tailored(Request $request, JobFitAnalysis $analysis): JsonResponse
    {
        Gate::authorize('view', $analysis);

        $version = $request->user()->resumeVersions()
            ->where('type', ResumeVersion::TYPE_TAILORED)
            ->where('job_post_id', $analysis->job_post_id)
            ->latest('id')
            ->first();

        return response()->json(['data' => $version ? new ResumeVersionResource($version) : null]);
    }

    /** DELETE /api/job-fit/{analysis}  →  the analysis (the job and its skill gaps stay for Skill Development) */
    public function destroy(JobFitAnalysis $analysis): Response
    {
        Gate::authorize('delete', $analysis);

        $analysis->delete();

        return response()->noContent();
    }
}
