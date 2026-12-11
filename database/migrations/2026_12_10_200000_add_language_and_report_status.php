<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turn_analyses', function (Blueprint $table) {
            // How well the candidate speaks the interview's language (grammar, vocabulary, fluency).
            $table->unsignedTinyInteger('language_score')->nullable()->after('content_feedback');
            $table->json('language_feedback')->nullable()->after('language_score');
        });

        Schema::table('interview_reports', function (Blueprint $table) {
            // processing → ready (or failed). The page waits while it is "processing".
            $table->string('status', 20)->default('processing')->after('interview_id');
            $table->unsignedTinyInteger('language_score')->nullable()->after('content_score');
        });
    }

    public function down(): void
    {
        Schema::table('interview_reports', function (Blueprint $table) {
            $table->dropColumn(['status', 'language_score']);
        });

        Schema::table('turn_analyses', function (Blueprint $table) {
            $table->dropColumn(['language_score', 'language_feedback']);
        });
    }
};
