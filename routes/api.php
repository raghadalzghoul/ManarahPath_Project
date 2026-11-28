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
