<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per scan, even when no skills are found (needed for usage limits).
        Schema::create('github_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('github_url', 512);
            $table->string('github_username', 100);
            $table->string('status', 20)->default('pending'); // pending, processing, ready, failed
            $table->unsignedSmallInteger('repos_scanned')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('github_skill_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('github_scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('skill_name', 100);
            $table->string('category', 20); // language, framework, tool, database
            $table->string('repo_name');
            $table->text('evidence_url');
            $table->text('evidence_summary');
            $table->boolean('found_in_resume')->default(false);
            $table->string('status', 20)->default('pending'); // pending, confirmed, dismissed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('github_skill_findings');
        Schema::dropIfExists('github_scans');
    }
};
