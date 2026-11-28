<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_post_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('status', 20)->default('active'); // active, completed, archived
            $table->date('target_date')->nullable();
            $table->timestamps();
        });

        Schema::create('growth_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('growth_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_gap_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // course, project, practice, reading
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('search_keywords')->nullable(); // topics to search, no AI-generated URLs
            $table->unsignedInteger('position')->default(0);
            $table->string('status', 20)->default('todo'); // todo, doing, done
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_plan_items');
        Schema::dropIfExists('growth_plans');
    }
};
