<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Job-Fit: the job keeps the result of the IT check (scope), and the analysis keeps the full list
 * of requirements (each with its status and evidence), a summary, and the "potential" score
 * (what the score would be with the skills found on GitHub, once the GitHub scan exists).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_posts', function (Blueprint $table) {
            $table->json('scope')->nullable()->after('requirements');
        });

        Schema::table('job_fit_analyses', function (Blueprint $table) {
            $table->text('summary')->nullable()->after('match_score');
            $table->unsignedTinyInteger('potential_score')->nullable()->after('match_score');
            $table->json('requirements')->nullable()->after('summary');
            $table->string('error_message')->nullable()->after('recommendations');
        });
    }

    public function down(): void
    {
        Schema::table('job_posts', function (Blueprint $table) {
            $table->dropColumn('scope');
        });

        Schema::table('job_fit_analyses', function (Blueprint $table) {
            $table->dropColumn(['summary', 'potential_score', 'requirements', 'error_message']);
        });
    }
};
