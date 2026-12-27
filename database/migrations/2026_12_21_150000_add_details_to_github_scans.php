<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** GitHub scan: what each repository shows (languages, detected skills) and profile tips. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('github_scans', function (Blueprint $table) {
            $table->json('repos')->nullable()->after('repos_scanned');
            $table->json('tips')->nullable()->after('repos');
        });
    }

    public function down(): void
    {
        Schema::table('github_scans', function (Blueprint $table) {
            $table->dropColumn(['repos', 'tips']);
        });
    }
};
