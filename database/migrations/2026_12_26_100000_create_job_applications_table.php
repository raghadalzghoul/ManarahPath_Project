<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Application tracker: the jobs a candidate saved or applied to, and where each one stands
 * (saved → applied → interview → offer / rejected). Optionally linked to a Job-Fit analysis
 * and to the CV version they sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_post_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('job_fit_analysis_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resume_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resume_version_id')->nullable()->constrained()->nullOnDelete();

            $table->string('company', 150);
            $table->string('title', 150);
            $table->string('job_url', 500)->nullable();
            $table->string('location', 120)->nullable();
            $table->string('status', 20)->default('saved'); // saved, applied, interview, offer, rejected
            $table->unsignedInteger('position')->default(0); // order inside its column
            $table->date('applied_at')->nullable();
            $table->dateTime('interview_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
