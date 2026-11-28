<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('overall_score')->nullable();
            $table->unsignedTinyInteger('content_score')->nullable();
            $table->unsignedTinyInteger('voice_score')->nullable();
            $table->unsignedTinyInteger('facial_score')->nullable();
            $table->text('summary');
            $table->json('strengths')->nullable();
            $table->json('improvement_areas')->nullable();
            $table->json('practice_actions')->nullable();
            $table->json('ai_meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_reports');
    }
};
