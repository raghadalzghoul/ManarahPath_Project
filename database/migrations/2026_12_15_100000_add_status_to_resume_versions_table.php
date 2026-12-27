<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An "enhanced" version is prepared by the AI in the background, so it needs a status,
 * the list of changes (before → after) and an error message. content is empty until it's ready.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resume_versions', function (Blueprint $table) {
            $table->string('status', 20)->default('ready')->after('type'); // pending, processing, ready, failed
            $table->json('content')->nullable()->change();
            $table->json('changes')->nullable()->after('content');
            $table->json('to_do')->nullable()->after('changes');
            $table->string('error_message')->nullable()->after('to_do');
            $table->json('ai_meta')->nullable()->after('error_message');
        });
    }

    public function down(): void
    {
        Schema::table('resume_versions', function (Blueprint $table) {
            $table->dropColumn(['status', 'changes', 'to_do', 'error_message', 'ai_meta']);
        });
    }
};
