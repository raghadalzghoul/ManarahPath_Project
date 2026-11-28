<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_gaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_fit_analysis_id')->nullable()->constrained()->nullOnDelete();
            $table->string('skill_name', 100);
            $table->string('importance', 10); // high, medium, low
            $table->text('reason');
            $table->string('status', 20)->default('open'); // open, in_progress, closed
            $table->timestamps();
            $table->unique(['job_post_id', 'skill_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_gaps');
    }
};
