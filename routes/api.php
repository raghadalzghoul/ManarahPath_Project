<?php

use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\GithubScanController;
use App\Http\Controllers\Api\Admin\GrowthPlanController;
use App\Http\Controllers\Api\Admin\InterviewController;
use App\Http\Controllers\Api\Admin\JobFitController;
use App\Http\Controllers\Api\Admin\ResumeController;
use App\Http\Controllers\Api\Admin\SubscriptionController;
use App\Http\Controllers\Api\Admin\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\InterviewController as CandidateInterviewController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ResumeController as CandidateResumeController;
use App\Http\Controllers\Api\ResumeVersionController;
use App\Http\Controllers\Api\JobFitController as CandidateJobFitController;
use App\Http\Controllers\Api\SkillDevelopmentController;
use App\Http\Controllers\Api\GithubController;
use App\Http\Controllers\Api\OverviewController;
use App\Http\Controllers\Api\JobApplicationController;
use App\Http\Controllers\Api\BillingController;

/*
|--------------------------------------------------------------------------
| Auth uses Breeze sessions (routes/auth.php):
|   GET  /sanctum/csrf-cookie  -> get the CSRF cookie first
|   POST /login, POST /logout, POST /register ...
|--------------------------------------------------------------------------
*/

// Current logged-in user (React calls this to know who is logged in + role).
Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    return $request->user();
});

// The logged-in user's own profile (name, gender).
Route::middleware(['auth:sanctum'])->patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
Route::middleware(['auth:sanctum'])->patch('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:6,1')->name('profile.password');
Route::middleware(['auth:sanctum'])->delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:6,1')->name('profile.destroy');

/*
|--------------------------------------------------------------------------
| Candidate CVs  ->  /api/resumes/*   (only their own: ResumePolicy)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')
    ->prefix('resumes')
    ->name('resumes.')
    ->group(function () {
        Route::get('/', [CandidateResumeController::class, 'index'])->name('index');
        Route::post('/', [CandidateResumeController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{resume}', [CandidateResumeController::class, 'show'])->name('show');
        Route::get('/{resume}/file', [CandidateResumeController::class, 'file'])->name('file');
        Route::post('/{resume}/analyze', [CandidateResumeController::class, 'analyze'])->middleware('throttle:5,1')->name('analyze');
        Route::get('/{resume}/analysis', [CandidateResumeController::class, 'analysis'])->name('analysis');
        Route::post('/{resume}/enhance', [CandidateResumeController::class, 'enhance'])->middleware('throttle:5,1')->name('enhance');
        Route::get('/{resume}/enhanced', [CandidateResumeController::class, 'enhanced'])->name('enhanced');
        Route::delete('/{resume}', [CandidateResumeController::class, 'destroy'])->name('destroy');
    });

// CV versions (improved / built / tailored)  ->  /api/resume-versions/*   (only their own: ResumeVersionPolicy)
Route::middleware('auth:sanctum')
    ->prefix('resume-versions')
    ->name('resume-versions.')
    ->group(function () {
        Route::get('/', [ResumeVersionController::class, 'index'])->name('index');
        Route::post('/', [ResumeVersionController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{version}', [ResumeVersionController::class, 'show'])->name('show');
        Route::patch('/{version}', [ResumeVersionController::class, 'update'])->middleware('throttle:60,1')->name('update');
        Route::delete('/{version}', [ResumeVersionController::class, 'destroy'])->name('destroy');
        Route::post('/{version}/summary', [ResumeVersionController::class, 'summary'])->middleware('throttle:10,1')->name('summary');
        Route::post('/{version}/analyze', [ResumeVersionController::class, 'analyze'])->middleware('throttle:5,1')->name('analyze');
        Route::get('/{version}/analysis', [ResumeVersionController::class, 'analysis'])->name('analysis');
        Route::post('/{version}/enhance', [ResumeVersionController::class, 'enhance'])->middleware('throttle:5,1')->name('enhance');
        Route::get('/{version}/enhanced', [ResumeVersionController::class, 'enhanced'])->name('enhanced');
        Route::get('/{version}/pdf', [ResumeVersionController::class, 'pdf'])->middleware('throttle:20,1')->name('pdf');
    });

/*
|--------------------------------------------------------------------------
| Admin API  ->  /api/admin/*
|--------------------------------------------------------------------------
| Only logged-in, active users with role = admin get through.
*/
Route::middleware(['auth:sanctum', 'admin'])


    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Dashboard home page numbers
        Route::get('/stats', [DashboardController::class, 'stats'])->name('stats');

        // Users management
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
        Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        // Read-only sections
        Route::get('/resumes', [ResumeController::class, 'index'])->name('resumes.index');
        Route::get('/resumes/{resume}', [ResumeController::class, 'show'])->name('resumes.show');
        Route::get('/resume-analyses', [ResumeController::class, 'analyses'])->name('resume-analyses.index');

        Route::get('/job-fit', [JobFitController::class, 'index'])->name('job-fit.index');
        Route::get('/job-fit/{jobFitAnalysis}', [JobFitController::class, 'show'])->name('job-fit.show');
        Route::get('/skill-gaps/top', [JobFitController::class, 'topSkillGaps'])->name('skill-gaps.top');
        Route::get('/skill-gaps', [JobFitController::class, 'skillGaps'])->name('skill-gaps.index');

        Route::get('/interviews', [InterviewController::class, 'index'])->name('interviews.index');
        Route::get('/interviews/{interview}', [InterviewController::class, 'show'])->name('interviews.show');

        Route::get('/growth-plans', [GrowthPlanController::class, 'index'])->name('growth-plans.index');
        Route::get('/growth-plans/{growthPlan}', [GrowthPlanController::class, 'show'])->name('growth-plans.show');

        Route::get('/github-scans', [GithubScanController::class, 'index'])->name('github-scans.index');
        Route::get('/github-scans/{githubScan}', [GithubScanController::class, 'show'])->name('github-scans.show');

        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/subscriptions/{subscription}', [SubscriptionController::class, 'show'])->name('subscriptions.show');
    });
















/*
|--------------------------------------------------------------------------
| Candidate interviews  ->  /api/interviews/*
|--------------------------------------------------------------------------
| Any logged-in user, but only on their own interviews (InterviewPolicy).
| scopeBindings(): a {turn} must belong to the {interview} in the URL, otherwise 404.
*/
Route::middleware('auth:sanctum')
    ->prefix('interviews')
    ->name('interviews.')
    ->scopeBindings()
    ->group(function () {
        Route::get('/', [CandidateInterviewController::class, 'index'])->name('index');
        Route::post('/', [CandidateInterviewController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/clips/{name}/{language}', [CandidateInterviewController::class, 'clip'])
            ->whereIn('name', ['filler', 'closing', 'clarify'])
            ->whereIn('language', ['ar', 'en'])
            ->name('clip');
        Route::get('/voice-status', [CandidateInterviewController::class, 'voiceStatus'])->middleware('throttle:30,1')->name('voice-status');
        Route::get('/{interview}', [CandidateInterviewController::class, 'show'])->name('show');
        Route::post('/{interview}/start', [CandidateInterviewController::class, 'start'])->name('start');
        Route::post('/{interview}/stt-token', [CandidateInterviewController::class, 'sttToken'])->middleware('throttle:10,1')->name('stt-token');
        Route::post('/{interview}/turns/{turn}/draft', [CandidateInterviewController::class, 'draft'])->middleware('throttle:60,1')->name('draft');
        Route::post('/{interview}/turns/{turn}/answer', [CandidateInterviewController::class, 'answer'])->name('answer');
        Route::get('/{interview}/turns/{turn}/audio', [CandidateInterviewController::class, 'audio'])->middleware('throttle:60,1')->name('audio');
        Route::post('/{interview}/voice-failed', [CandidateInterviewController::class, 'voiceFailed'])->middleware('throttle:3,1')->name('voice-failed');
        Route::post('/{interview}/finish', [CandidateInterviewController::class, 'finish'])->name('finish');
        Route::get('/{interview}/report', [CandidateInterviewController::class, 'report'])->name('report');
    });    

// Job-Fit  ->  /api/job-fit/*   (only their own: JobFitAnalysisPolicy)
Route::middleware('auth:sanctum')
    ->prefix('job-fit')
    ->name('job-fit.')
    ->group(function () {
        Route::get('/', [CandidateJobFitController::class, 'index'])->name('index');
        Route::post('/', [CandidateJobFitController::class, 'store'])->middleware('throttle:5,1')->name('store');
        Route::get('/{analysis}', [CandidateJobFitController::class, 'show'])->name('show');
        Route::post('/{analysis}/tailor', [CandidateJobFitController::class, 'tailor'])->middleware('throttle:5,1')->name('tailor');
        Route::get('/{analysis}/tailored', [CandidateJobFitController::class, 'tailored'])->name('tailored');
        Route::delete('/{analysis}', [CandidateJobFitController::class, 'destroy'])->name('destroy');
    });

// Skill Development  ->  /api/skills/*, /api/growth-plans/*   (only their own: SkillGapPolicy, GrowthPlanPolicy)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/skills', [SkillDevelopmentController::class, 'overview'])->name('skills.overview');
    Route::post('/skills/gaps', [SkillDevelopmentController::class, 'addGap'])->middleware('throttle:10,1')->name('skills.gaps.store');
    Route::delete('/skills/gaps/{gap}', [SkillDevelopmentController::class, 'deleteGap'])->name('skills.gaps.destroy');

    Route::post('/growth-plans', [SkillDevelopmentController::class, 'createPlan'])->middleware('throttle:5,1')->name('growth-plans.store');
    Route::get('/growth-plans/{plan}', [SkillDevelopmentController::class, 'showPlan'])->name('growth-plans.show');
    Route::delete('/growth-plans/{plan}', [SkillDevelopmentController::class, 'deletePlan'])->name('growth-plans.destroy');
    Route::patch('/growth-plan-items/{item}', [SkillDevelopmentController::class, 'updateItem'])->name('growth-plans.items.update');
});

// GitHub scan  ->  /api/github/*   (the candidate's own scans only)
Route::middleware('auth:sanctum')->prefix('github')->name('github.')->group(function () {
    Route::get('/', [GithubController::class, 'show'])->name('show');
    Route::post('/scan', [GithubController::class, 'scan'])->middleware('throttle:3,10')->name('scan');
});

// The candidate's dashboard  ->  /api/overview
Route::middleware('auth:sanctum')->get('/overview', [OverviewController::class, 'show'])->name('overview');

// Application tracker  ->  /api/applications/*   (only their own: JobApplicationPolicy)
Route::middleware('auth:sanctum')->prefix('applications')->name('applications.')->group(function () {
    Route::get('/', [JobApplicationController::class, 'index'])->name('index');
    Route::post('/', [JobApplicationController::class, 'store'])->middleware('throttle:30,1')->name('store');
    Route::patch('/{application}', [JobApplicationController::class, 'update'])->middleware('throttle:120,1')->name('update');
    Route::delete('/{application}', [JobApplicationController::class, 'destroy'])->name('destroy');
});

// Plan & billing  ->  /api/billing/*   (Stripe Checkout / Customer Portal; Cashier's webhook saves the subscription)
Route::middleware('auth:sanctum')->prefix('billing')->name('billing.')->group(function () {
    Route::get('/', [BillingController::class, 'show'])->name('show');
    Route::post('/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('checkout');
    Route::post('/confirm', [BillingController::class, 'confirm'])->middleware('throttle:10,1')->name('confirm');
    Route::post('/portal', [BillingController::class, 'portal'])->middleware('throttle:10,1')->name('portal');
});
