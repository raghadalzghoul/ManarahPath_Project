<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('follow_up_to_id')->nullable()->constrained('interview_turns')->nullOnDelete();
            $table->text('question_text');
            $table->text('answer_text')->nullable();
            $table->timestamp('asked_at');
            $table->timestamp('answered_at')->nullable();
            $table->unsignedInteger('video_start_ms')->nullable();
            $table->unsignedInteger('video_end_ms')->nullable();
            $table->timestamps();
            $table->unique(['interview_id', 'position']);
        });

        Schema::create('turn_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_turn_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending, processing, ready, failed
            $table->boolean('is_reliable')->default(true); // false when the answer is too short to measure

            // Content
            $table->unsignedTinyInteger('content_score')->nullable();
            $table->json('content_feedback')->nullable();

            // Voice
            $table->unsignedSmallInteger('speech_pace_wpm')->nullable();
            $table->unsignedSmallInteger('filler_word_count')->nullable();
            $table->unsignedInteger('longest_pause_ms')->nullable();
            $table->unsignedTinyInteger('pitch_variation_score')->nullable();
            $table->unsignedTinyInteger('volume_steadiness_score')->nullable();
            $table->unsignedTinyInteger('voice_score')->nullable();
            $table->json('voice_feedback')->nullable();

            // Face (numbers only, never images)
            $table->unsignedTinyInteger('eye_contact_pct')->nullable();
            $table->unsignedTinyInteger('smile_pct')->nullable();
            $table->unsignedTinyInteger('head_movement_score')->nullable();
            $table->unsignedTinyInteger('facial_score')->nullable();
            $table->json('facial_feedback')->nullable();

            $table->json('timeline')->nullable();
            $table->unsignedTinyInteger('overall_score')->nullable();
            $table->json('ai_meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turn_analyses');
        Schema::dropIfExists('interview_turns');
    }
};
