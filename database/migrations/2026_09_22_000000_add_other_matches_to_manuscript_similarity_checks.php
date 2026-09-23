<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manuscript_similarity_checks', function (Blueprint $table): void {
            $table->json('other_matches')->nullable()->after('matches');
        });
    }

    public function down(): void
    {
        Schema::table('manuscript_similarity_checks', function (Blueprint $table): void {
            $table->dropColumn('other_matches');
        });
    }
};
