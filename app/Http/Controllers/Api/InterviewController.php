<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\UsageLimits;
use App\Http\Requests\Interview\AnswerTurnRequest;
use App\Http\Requests\Interview\DraftTurnRequest;
use App\Http\Requests\Interview\StartInterviewRequest;
use App\Http\Requests\Interview\StoreInterviewRequest;
use App\Http\Resources\InterviewReportResource;
use App\Http\Resources\InterviewResource;
use App\Http\Resources\InterviewTurnResource;
use App\Jobs\PrepareInterviewJob;
use App\Models\Interview;
use App\Models\InterviewTurn;
use App\Models\JobFitAnalysis;
use App\Models\JobPost;
use App\Services\AI\AiException;
use App\Services\AI\ElevenLabsClient;
use App\Services\Interview\InterviewFlow;
use App\Services\Interview\InterviewFlowException;
use App\Services\Interview\QuestionAudio;
use App\Services\Interview\VoiceStatus;
use App\Services\Scope\JobScopeGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The candidate's interview API. It only receives, checks and answers:
 * the real work is done by InterviewFlow.
 */
class InterviewController extends Controller
{
    public function __construct(private InterviewFlow $flow)
    {
    }

    /** GET /api/interviews  →  my interviews, newest first */
    public function index(Request $request): AnonymousResourceCollection
    {
        $interviews = $request->user()
            ->interviews()
            ->withCount('turns')
            ->latest()
            ->paginate(10);

        return InterviewResource::collection($interviews);
    }

    /** POST /api/interviews  →  create it, and prepare the plan in the background */
    public function store(StoreInterviewRequest $request, JobScopeGuard $guard, UsageLimits $limits, VoiceStatus $voice): JsonResponse
    {
        $limits->ensureCan($request->user(), 'interviews'); // free plan: a few a month

        // No voice = no interview: don't create one (it would count toward the candidate's limit).
        self::ensureVoice($voice);

        $data = $request->validated();

        // Practice for a job analyzed in Job-Fit: its job and its CV, plus what the CV shows and lacks for it.
        $fit = null;
        if (! empty($data['job_fit_analysis_id'])) {
            $analysis = JobFitAnalysis::with('resumeVersion')->find($data['job_fit_analysis_id']);
            abort_unless($analysis->status === JobFitAnalysis::STATUS_READY && $analysis->job_post_id, 409, 'This Job-Fit analysis isn\'t ready.');

            $data['job_post_id'] = $analysis->job_post_id;
            if (empty($data['resume_id']) && empty($data['resume_version_id'])) {
                $data['resume_id'] = $analysis->resume_id;
                $data['resume_version_id'] = $analysis->resumeVersion ? $analysis->resume_version_id : null;
            }
            $fit = self::fitSummary($analysis);
        }

        $jobPost = isset($data['job_post_id']) ? JobPost::find($data['job_post_id']) : null;

        // A copy of the job: the interview still makes sense if the job post is edited or deleted.
        $job = $jobPost
            ? $jobPost->only(['title', 'company_name', 'level', 'description', 'requirements'])
            : $data['job'];

        // ManaraPath is only for IT jobs for fresh graduates (a job saved by Job-Fit was already checked).
        $scope = $jobPost?->scope ?: $guard->check($job);

        if (in_array($scope['status'], [JobScopeGuard::NOT_IT, JobScopeGuard::INVALID], true)) {
            throw ValidationException::withMessages([
                'job.title' => JobScopeGuard::refusal($scope['status']),
            ]);
        }

        $interview = $request->user()->interviews()->create([
            'job_post_id' => $jobPost?->id,
            'resume_id' => $data['resume_id'] ?? null,
            'resume_version_id' => $data['resume_version_id'] ?? null,
            'job_snapshot' => $job + ['scope' => $scope] + ($fit ? ['fit' => $fit] : []),
            'language' => $data['language'],
            'interview_type' => $data['interview_type'],
            'experience_years' => $data['experience_years'] ?? null,
            'status' => Interview::STATUS_PREPARING,
            'time_limit_seconds' => (int) config('interview.max_seconds'),
        ]);

        PrepareInterviewJob::dispatch($interview);

        // 201 = created. React now asks GET /api/interviews/{id} until status = "ready".
        return (new InterviewResource($interview))->response()->setStatusCode(201);
    }

    /** GET /api/interviews/voice-status  →  { available, message }: the setup page disables "Start" when false */
    public function voiceStatus(VoiceStatus $voice): JsonResponse
    {
        $status = $voice->check();

        return response()->json(['available' => $status['available'], 'message' => $status['message']]);
    }

    /** 503 with a clear message when the voice service can't be used. */
    private static function ensureVoice(VoiceStatus $voice): void
    {
        $status = $voice->check();

        abort_unless($status['available'], 503, $status['message'] ?? VoiceStatus::MESSAGE);
    }

    /**
     * POST /api/interviews/{interview}/voice-failed  →  the voice stopped in the middle of the interview.
     *
     * We test ElevenLabs ourselves (we don't just trust the browser):
     *  - really down → the interview is marked "failed" (voice_unavailable) and does NOT count toward the limit
     *  - working     → it was the candidate's connection: the interview ends normally with the answers so far
     */
    public function voiceFailed(Interview $interview, VoiceStatus $voice): JsonResponse
    {
        Gate::authorize('update', $interview);

        $running = in_array($interview->status, [Interview::STATUS_READY, Interview::STATUS_IN_PROGRESS], true);

        if ($running && ! $voice->check(fresh: true)['available']) {
            $interview->forceFill([
                'status' => Interview::STATUS_FAILED,
                'ended_at' => now(),
                'duration_seconds' => $interview->started_at ? min($interview->time_limit_seconds, $interview->elapsedSeconds()) : 0,
                'ended_reason' => 'voice_unavailable',
            ])->save();
        } elseif ($running) {
            $this->flow->finish($interview, 'disconnected'); // does nothing if it never started
        }

        $interview->refresh();
        $refunded = $interview->status === Interview::STATUS_FAILED && $interview->ended_reason === 'voice_unavailable';

        return response()->json([
            'refunded' => $refunded,
            'status' => $interview->status,
            'message' => $refunded
                ? 'Our voice service stopped working, so we stopped the interview. It doesn\'t count toward your interviews. Please try again later.'
                : 'The connection to speech recognition was lost. Your answers so far are saved.',
        ]);
    }

    /** What the interviewer should know from Job-Fit: the strongest matches and the most important gaps. */
    private static function fitSummary(JobFitAnalysis $analysis): array
    {
        $requirements = collect($analysis->requirements ?? []);
        $rank = fn ($item) => ($item['importance'] ?? '') === 'must' ? 0 : 1;

        return [
            'match_score' => $analysis->match_score,
            'strengths' => $requirements->where('status', 'met')->sortBy($rank)->take(6)
                ->map(fn ($item) => trim($item['name'].(! empty($item['evidence']) ? ' ('.$item['evidence'][0].')' : '')))
                ->values()->all(),
            'gaps' => $requirements->whereIn('status', ['missing', 'partial'])->sortBy($rank)->take(5)
                ->map(fn ($item) => "{$item['name']} ({$item['importance']}, {$item['status']})")
                ->values()->all(),
        ];
    }

    /** GET /api/interviews/{interview}  →  status (and all Q&A after it ends) */
    public function show(Interview $interview): InterviewResource
    {
        Gate::authorize('view', $interview);

        if ($interview->status === Interview::STATUS_COMPLETED) {
            $interview->load(['turns' => fn ($query) => $query->orderBy('position')]);
        }

        return new InterviewResource($interview);
    }

    /** POST /api/interviews/{interview}/start  →  the clock starts, returns question 1 */
    public function start(StartInterviewRequest $request, Interview $interview): InterviewResource
    {
        Gate::authorize('update', $interview);

        if ($interview->status === Interview::STATUS_READY) {
            self::ensureVoice(app(VoiceStatus::class)); // before the clock starts
        }

        // The camera is required. Remember when the candidate first agreed to the face analysis.
        $user = $request->user();
        if (! $user->video_analysis_consent_at) {
            $user->forceFill(['video_analysis_consent_at' => now()])->save();
        }

        $this->flow->start($interview);

        // The resource includes current_turn (question 1) and seconds_left.
        return new InterviewResource($interview);
    }

    /** POST /api/interviews/{interview}/turns/{turn}/draft  →  pre-decision while the candidate is silent */
    public function draft(DraftTurnRequest $request, Interview $interview, InterviewTurn $turn): Response
    {
        Gate::authorize('update', $interview);

        $this->flow->draft($interview, $turn, $request->validated('transcript'));

        return response()->noContent(); // 204: nothing to return, the decision waits in the cache
    }

    /** POST /api/interviews/{interview}/turns/{turn}/answer  →  save, and return the next question */
    public function answer(AnswerTurnRequest $request, Interview $interview, InterviewTurn $turn): JsonResponse
    {
        Gate::authorize('update', $interview);

        $result = $this->flow->answer(
            $interview,
            $turn,
            $request->input('transcript'),
            $request->boolean('skipped'),
            $request->input('client', []),
        );

        $interview->refresh();

        return response()->json([
            'ended' => $result['ended'],
            'next_turn' => $result['next'] ? new InterviewTurnResource($result['next']) : null,
            'seconds_left' => $result['ended'] ? null : $interview->secondsLeft(),
            'closing_text' => $result['ended'] ? config('interview.closing.'.$interview->language) : null,
        ]);
    }

    /** GET /api/interviews/{interview}/turns/{turn}/audio  →  the question's voice (mp3) */
    public function audio(Interview $interview, InterviewTurn $turn, QuestionAudio $audio): SymfonyResponse
    {
        Gate::authorize('view', $interview);

        try {
            return $audio->response($interview, $turn);
        } catch (AiException) {
            // React shows the question as text only; the interview goes on.
            return response()->json(['message' => 'Audio is not available right now.'], 503);
        }
    }

    /** GET /api/interviews/clips/{name}/{language}  →  a fixed sentence: "filler" or "closing" (mp3) */
    public function clip(string $name, string $language, QuestionAudio $audio): SymfonyResponse
    {
        try {
            return $audio->clipResponse($name, $language);
        } catch (AiException) {
            return response()->json(['message' => 'Audio is not available right now.'], 503);
        }
    }

    /** POST /api/interviews/{interview}/stt-token  →  a one-time key so the browser can stream the mic to ElevenLabs */
    public function sttToken(Interview $interview, ElevenLabsClient $elevenLabs): JsonResponse
    {
        Gate::authorize('update', $interview);

        if (! in_array($interview->status, [Interview::STATUS_READY, Interview::STATUS_IN_PROGRESS], true)) {
            throw new InterviewFlowException('This interview is not running.');
        }

        // The listening session cannot outlive the interview (+1 minute margin).
        $seconds = ($interview->secondsLeft() ?? (int) config('interview.max_seconds')) + 60;

        if ($interview->status === Interview::STATUS_READY) {
            self::ensureVoice(app(VoiceStatus::class)); // a clear message before the candidate starts
        }

        try {
            $token = $elevenLabs->sttToken($seconds);
        } catch (AiException) {
            return response()->json(['message' => 'Speech recognition is not available right now.'], 503);
        }

        return response()->json([
            'token' => $token,
            'model_id' => config('interview.stt.model'),
            'language_code' => $interview->language,
            'keyterms' => $interview->sttKeyterms(),
            'expires_in' => (int) config('interview.stt.token_ttl_seconds'),
        ]);
    }

    /** GET /api/interviews/{interview}/report  →  the report ("processing" until it is ready) */
    public function report(Interview $interview): InterviewReportResource
    {
        Gate::authorize('view', $interview);

        if ($interview->status !== Interview::STATUS_COMPLETED) {
            throw new InterviewFlowException('The report is available after the interview ends.');
        }

        $interview->load(['report', 'turns' => fn ($query) => $query->orderBy('position')->with('analysis')]);

        return new InterviewReportResource($interview);
    }

    /** POST /api/interviews/{interview}/finish  →  the candidate ended early */
    public function finish(Interview $interview): InterviewResource
    {
        Gate::authorize('update', $interview);

        $this->flow->finish($interview, 'user_ended');

        return new InterviewResource($interview->refresh());
    }
}