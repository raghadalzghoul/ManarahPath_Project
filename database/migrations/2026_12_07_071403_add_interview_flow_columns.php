<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            // The main questions the AI prepares before the interview starts.
            // [{ "text": "...", "focus": "..." }, ...]
            $table->json('question_plan')->nullable()->after('interview_type');
        });

        Schema::table('interview_turns', function (Blueprint $table) {
            // Which question of the plan this is (0, 1, 2...). NULL = follow-up question.
            $table->unsignedTinyInteger('plan_index')->nullable()->after('position');

            // Pre-generated audio of the question (phase 2) and the recorded answer (phase 4).
            $table->string('question_audio_path')->nullable()->after('question_text');
            $table->string('answer_audio_path')->nullable()->after('answer_text');

            // Extra info: why the AI chose this question, how long each step took...
            $table->json('meta')->nullable()->after('video_end_ms');
        });
    }

    public function down(): void
    {
        Schema::table('interview_turns', function (Blueprint $table) {
            $table->dropColumn(['plan_index', 'question_audio_path', 'answer_audio_path', 'meta']);
        });

        Schema::table('interviews', function (Blueprint $table) {
            $table->dropColumn('question_plan');
        });
    }
};