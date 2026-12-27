<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A step can be built on one of the candidate's own projects from their CV ("Add Docker to Skyfall").
 * The page shows "From your CV" so the candidate knows why their project is named.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('growth_plan_items', function (Blueprint $table) {
            $table->string('cv_project', 150)->nullable()->after('proof');
        });
    }

    public function down(): void
    {
        Schema::table('growth_plan_items', function (Blueprint $table) {
            $table->dropColumn('cv_project');
        });
    }
};
