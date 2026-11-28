<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_post_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resume_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resume_version_id')->nullable()->constrained()->nullOnDelete();
            $table->json('job_snapshot'); // title (required) + company, level, description, requirements
            $table->string('language', 2); // ar, en
            $table->string('interview_type', 20)->default('mixed'); // technical, behavioral, mixed
            $table->string('status', 20)->default('draft'); // draft, in_progress, processing, completed, cancelled, failed
            // Time limit is fixed by config('interview'), not chosen by the user.
            $table->unsignedSmallInteger('time_limit_seconds')->default(300);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->string('ended_reason', 20)->nullable(); // completed, time_up, user_ended, disconnected
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });

        Schema::create('interview_recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('storage_key', 512)->nullable();
            $table->string('status', 20)->default('uploading'); // uploading, ready, failed, deleting, deleted
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_recordings');
        Schema::dropIfExists('interviews');
    }
};
