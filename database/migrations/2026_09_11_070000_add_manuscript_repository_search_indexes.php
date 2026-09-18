<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manuscripts', function (Blueprint $table): void {
            $table->index(['workflow_status', 'published_year'], 'manuscripts_published_year_index');
        });

    }

    public function down(): void
    {
        Schema::table('manuscripts', function (Blueprint $table): void {
            $table->dropIndex('manuscripts_published_year_index');
        });
    }
};
