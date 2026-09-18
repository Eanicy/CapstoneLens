<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_assessments', function (Blueprint $table) {
            $table->unsignedTinyInteger('overall_score')->nullable()->change();
            $table->string('overall_recommendation')->nullable()->after('overall_score');
            $table->json('research_sources')->nullable()->after('recommendations');
            $table->json('retrieval_metadata')->nullable()->after('research_sources');
            $table->string('assessment_version')->default('legacy-rubric-v1')->after('engine');
        });
    }

    public function down(): void
    {
        Schema::table('proposal_assessments', function (Blueprint $table) {
            $table->dropColumn([
                'overall_recommendation',
                'research_sources',
                'retrieval_metadata',
                'assessment_version',
            ]);
            $table->unsignedTinyInteger('overall_score')->nullable(false)->change();
        });
    }
};
