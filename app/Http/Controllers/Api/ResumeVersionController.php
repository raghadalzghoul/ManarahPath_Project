<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ResumeAnalysisResource;
use App\Http\Resources\ResumeVersionResource;
use App\Jobs\AnalyzeResumeJob;
use App\Jobs\EnhanceResumeJob;
use App\Services\Billing\UsageLimits;
use App\Models\ResumeVersion;
use App\Services\Resume\ResumeContent;
use App\Services\Resume\ResumePdf;
use App\Services\Resume\ResumeSummaryWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** The candidate's CV versions (improved by the AI, built in the editor, tailored to a job). */
class ResumeVersionController extends Controller
{
    /** GET /api/resume-versions  →  my ready versions, last edited first */
    public function index(Request $request): AnonymousResourceCollection
    {
        $versions = $request->user()->resumeVersions()
            ->where('status', ResumeVersion::STATUS_READY)
            ->with('latestAnalysis')
            ->latest('updated_at')
            ->get();

        return ResumeVersionResource::collection($versions);
    }

    /** POST /api/resume-versions  →  a new CV built from scratch (starts with the account's name and email) */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['title' => ['nullable', 'string', 'max:120']]);
        $user = $request->user();

        $version = $user->resumeVersions()->create([
            'title' => trim($data['title'] ?? '') ?: 'My CV',
            'type' => ResumeVersion::TYPE_CREATED,
            'status' => ResumeVersion::STATUS_READY,
            'language' => 'en',
            'content' => ResumeContent::blank((string) $user->name, (string) $user->email),
        ]);

        return (new ResumeVersionResource($version))->response()->setStatusCode(201);
    }

    /** GET /api/resume-versions/{version} */
    public function show(ResumeVersion $version): ResumeVersionResource
    {
        Gate::authorize('view', $version);

        return new ResumeVersionResource($version);
    }

    /** PATCH /api/resume-versions/{version}  →  save the editor (title and/or content) */
    public function update(Request $request, ResumeVersion $version): ResumeVersionResource
    {
        Gate::authorize('update', $version);

        abort_unless($version->status === ResumeVersion::STATUS_READY, 409, 'This version isn\'t ready yet.');

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:120'],
            'content' => ['sometimes', 'array'],
        ]);

        if (array_key_exists('title', $data)) {
            $version->title = trim($data['title']) ?: $version->title;
        }
        if (array_key_exists('content', $data)) {
            $version->content = ResumeContent::normalize($data['content']);
        }

        $version->save();

        return new ResumeVersionResource($version);
    }

    /** DELETE /api/resume-versions/{version} */
    public function destroy(ResumeVersion $version): Response
    {
        Gate::authorize('delete', $version);

        $version->delete();

        return response()->noContent();
    }

    /**
     * POST /api/resume-versions/{version}/summary  { background, work, goal }
     * The AI writes a 2-3 line summary from the candidate's three short answers (nothing else).
     * It is only returned: the editor puts it in the summary box, where the candidate can change it.
     */
    public function summary(Request $request, ResumeVersion $version, ResumeSummaryWriter $writer): JsonResponse
    {
        Gate::authorize('update', $version);

        $data = $request->validate([
            'background' => ['required', 'string', 'min:3', 'max:300'],
            'work' => ['required', 'string', 'min:3', 'max:300'],
            'goal' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        return response()->json(['data' => ['summary' => $writer->write($data)]]);
    }

    /** POST /api/resume-versions/{version}/analyze  →  review a CV built or improved on the platform */
    public function analyze(Request $request, ResumeVersion $version, UsageLimits $limits): JsonResponse
    {
        Gate::authorize('view', $version);
        $limits->ensureCan($request->user(), 'cv_review');
        $this->ensureEnoughContent($version);

        $analysis = $version->analyses()->create([
            'user_id' => $request->user()->id,
            'resume_id' => null,
            'status' => 'pending',
        ]);

        AnalyzeResumeJob::dispatch($analysis);

        return (new ResumeAnalysisResource($analysis))->response()->setStatusCode(201);
    }

    /** GET /api/resume-versions/{version}/analysis  →  its latest review (data: null if none yet) */
    public function analysis(ResumeVersion $version): JsonResponse
    {
        Gate::authorize('view', $version);

        $analysis = $version->analyses()->latest('id')->first();

        return response()->json(['data' => $analysis ? new ResumeAnalysisResource($analysis) : null]);
    }

    /** POST /api/resume-versions/{version}/enhance  →  a new improved copy (the original stays as it is) */
    public function enhance(Request $request, ResumeVersion $version, UsageLimits $limits): JsonResponse
    {
        Gate::authorize('view', $version);
        $limits->ensureCan($request->user(), 'cv_improve');
        $this->ensureEnoughContent($version);

        // A version the AI already improved: improving it again only reshuffles the same words.
        abort_if($version->type === ResumeVersion::TYPE_ENHANCED, 422, 'This CV was already improved by AI. Edit it yourself, or improve the original instead.');

        // Improving the same content twice gives nothing new: only after the CV was edited.
        $last = $version->latestImproved();
        abort_if(
            $last && $last->status !== ResumeVersion::STATUS_FAILED && $version->updated_at <= $last->created_at,
            409,
            'This CV is already improved. Edit it first if you want a new improvement.'
        );

        $improved = $request->user()->resumeVersions()->create([
            'resume_id' => null, // linked to its source version (ai_meta), not to the uploaded file
            'title' => Str::limit(preg_replace('/ \(improved\)$/', '', $version->title).' (improved)', 250, ''),
            'type' => ResumeVersion::TYPE_ENHANCED,
            'status' => ResumeVersion::STATUS_PENDING,
            'language' => 'en',
            'ai_meta' => ['source_version_id' => $version->id],
        ]);

        EnhanceResumeJob::dispatch($improved);

        return (new ResumeVersionResource($improved))->response()->setStatusCode(201);
    }

    /** GET /api/resume-versions/{version}/enhanced  →  the latest improved copy of it (data: null if none yet) */
    public function enhanced(ResumeVersion $version): JsonResponse
    {
        Gate::authorize('view', $version);

        $improved = $version->latestImproved();

        return response()->json(['data' => $improved ? new ResumeVersionResource($improved) : null]);
    }

    /** The AI needs something to work with: not an almost-empty CV. */
    private function ensureEnoughContent(ResumeVersion $version): void
    {
        abort_unless($version->status === ResumeVersion::STATUS_READY, 409, 'This version isn\'t ready yet.');

        $words = str_word_count(ResumeContent::toText((array) $version->content));
        abort_if($words < 60, 422, 'Add more to this CV first: a summary, your skills and at least one project or job.');
    }

    /** GET /api/resume-versions/{version}/pdf  →  download the version as an ATS-friendly PDF */
    public function pdf(ResumeVersion $version, ResumePdf $pdf): Response
    {
        Gate::authorize('view', $version);

        abort_unless(
            $version->status === ResumeVersion::STATUS_READY && $version->content,
            409,
            'This version isn\'t ready yet.'
        );

        // Not before the essentials are filled in (a CV with only a name helps nobody).
        $missing = ResumeContent::missingForPdf($version->content);
        abort_if($missing !== [], 422, 'Finish your CV first: '.implode(', ', $missing).'.');

        $content = ResumeContent::normalize($version->content); // the fixed section order, clean links
        $name = Str::slug($content['header']['name'] ?? '', '_') ?: 'My';
        $filename = "{$name}_CV.pdf";

        return response($pdf->render($content), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
