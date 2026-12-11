<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            // Why a CV couldn't be used (an image PDF, not an IT CV...), shown to the user.
            $table->string('error_message', 500)->nullable()->after('status');
            // The AI's check: is it a CV, is it IT, how many years of experience.
            $table->json('scope')->nullable()->after('error_message');
        });
    }

    public function down(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->dropColumn(['error_message', 'scope']);
        });
    }
};
