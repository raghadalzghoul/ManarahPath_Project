<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skill Development: a plan is written by the AI in the background (generation_status),
 * for the hours the candidate has each week. Each step has its hours, its week and its "proof"
 * (how to show the skill on the CV or GitHub).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('growth_plans', function (Blueprint $table) {
            $table->unsignedTinyInteger('hours_per_week')->default(10)->after('title');
            $table->text('summary')->nullable()->after('hours_per_week');
            $table->string('generation_status', 20)->default('ready')->after('status'); // pending, processing, ready, failed
            $table->string('error_message')->nullable()->after('target_date');
            $table->json('ai_meta')->nullable()->after('error_message');
        });

        Schema::table('growth_plan_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('estimated_hours')->default(2)->after('search_keywords');
            $table->unsignedSmallInteger('week')->default(1)->after('estimated_hours');
            $table->text('proof')->nullable()->after('week');
        });
    }

    public function down(): void
    {
        Schema::table('growth_plans', function (Blueprint $table) {
            $table->dropColumn(['hours_per_week', 'summary', 'generation_status', 'error_message', 'ai_meta']);
        });

        Schema::table('growth_plan_items', function (Blueprint $table) {
            $table->dropColumn(['estimated_hours', 'week', 'proof']);
        });
    }
};
