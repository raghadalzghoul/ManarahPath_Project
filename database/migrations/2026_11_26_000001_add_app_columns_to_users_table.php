<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 2)->default('ar')->after('remember_token');
            $table->string('github_url', 512)->nullable()->after('locale');
            $table->timestamp('video_analysis_consent_at')->nullable()->after('github_url');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locale', 'github_url', 'video_analysis_consent_at']);
        });
    }
};
