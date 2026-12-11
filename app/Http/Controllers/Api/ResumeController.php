<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Resume\StoreResumeRequest;
use App\Http\Resources\ResumeAnalysisResource;
use App\Http\Resources\ResumeResource;
use App\Jobs\AnalyzeResumeJob;
use App\Jobs\ExtractResumeTextJob;
use App\Models\Resume;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The candidate's uploaded CVs. */
class ResumeController extends Controller
{
    /** GET /api/resumes  →  my CVs, newest first */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ResumeResource::collection($request->user()->resumes()->latest()->get());
    }

    /** POST /api/resumes  →  save the file, then read it in the background */
    public function store(StoreResumeRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $user = $request->user();

        // Private disk (storage/app/private): CVs are personal, never public URLs.
        $path = $file->storeAs(
            "resumes/{$user->id}",
            Str::uuid().'.'.strtolower($file->getClientOriginalExtension()),
            'local'
        );

        $resume = $user->resumes()->create([
            'title' => $request->validated('title'),
            'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
            'file_path' => $path,
            'status' => Resume::STATUS_PENDING,
        ]);

        ExtractResumeTextJob::dispatch($resume);

        // 201 = created. React asks GET /api/resumes/{id} until the status is no longer "pending".
        return (new ResumeResource($resume))->response()->setStatusCode(201);
    }

    /** GET /api/resumes/{resume} */
    public function show(Resume $resume): ResumeResource
    {
        Gate::authorize('view', $resume);

        return new ResumeResource($resume);
    }

    /** GET /api/resumes/{resume}/file  →  download the original file */
    public function file(Resume $resume): BinaryFileResponse
    {
        Gate::authorize('view', $resume);

        // e.g. the demo CVs from the seeder have no real file.
        abort_unless(Storage::disk('local')->exists($resume->file_path), 404, 'This file is no longer available.');

        return response()->download(Storage::disk('local')->path($resume->file_path), $resume->original_filename);
    }

    /** POST /api/resumes/{resume}/analyze  →  a new review, prepared in the background */
    public function analyze(Request $request, Resume $resume): JsonResponse
    {
        Gate::authorize('view', $resume);

        abort_unless($resume->status === Resume::STATUS_READY, 409, 'This CV can\'t be analyzed: it wasn\'t read successfully.');

        $analysis = $resume->analyses()->create([
            'user_id' => $request->user()->id, // kept for usage limits, even if the CV is deleted later
            'status' => 'pending',
        ]);

        AnalyzeResumeJob::dispatch($analysis);

        return (new ResumeAnalysisResource($analysis))->response()->setStatusCode(201);
    }

    /** GET /api/resumes/{resume}/analysis  →  the latest review (data: null if there is none yet) */
    public function analysis(Resume $resume): JsonResponse
    {
        Gate::authorize('view', $resume);

        $analysis = $resume->analyses()->latest('id')->first();

        return response()->json(['data' => $analysis ? new ResumeAnalysisResource($analysis) : null]);
    }

    /** DELETE /api/resumes/{resume}  →  the row and the file */
    public function destroy(Resume $resume): Response
    {
        Gate::authorize('delete', $resume);

        Storage::disk('local')->delete($resume->file_path);
        $resume->delete();

        return response()->noContent();
    }
}
