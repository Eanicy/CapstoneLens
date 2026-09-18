<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('similarity_reports', function (Blueprint $table): void {
            $table->string('algorithm_version')->nullable()->after('papers_analyzed');
            $table->unsignedInteger('manuscripts_skipped')->default(0)->after('papers_analyzed');
            $table->json('score_components')->nullable()->after('feature_matrix');
        });

        Schema::table('manuscript_similarity_checks', function (Blueprint $table): void {
            $table->string('algorithm_version')->nullable()->after('papers_analyzed');
            $table->unsignedInteger('manuscripts_skipped')->default(0)->after('papers_analyzed');
            $table->json('score_components')->nullable()->after('feature_matrix');
        });
    }

    public function down(): void
    {
        Schema::table('manuscript_similarity_checks', function (Blueprint $table): void {
            $table->dropColumn(['algorithm_version', 'manuscripts_skipped', 'score_components']);
        });

        Schema::table('similarity_reports', function (Blueprint $table): void {
            $table->dropColumn(['algorithm_version', 'manuscripts_skipped', 'score_components']);
        });
    }
};
