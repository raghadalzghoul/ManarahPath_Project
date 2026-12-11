<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            // The candidate's years of experience (optional).
            // Helps the AI choose the difficulty, especially when no CV is selected.
            $table->unsignedTinyInteger('experience_years')->nullable()->after('interview_type');
        });
    }

    public function down(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->dropColumn('experience_years');
        });
    }
};
