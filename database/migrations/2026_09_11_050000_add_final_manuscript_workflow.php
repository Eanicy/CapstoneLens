<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manuscripts', function (Blueprint $table): void {
            $table->string('disk')->default('local')->after('file_path');
            $table->string('workflow_status')->default('published')->index()->after('file_size');
            $table->foreignId('submitted_by_id')->nullable()->after('workflow_status')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('submitted_by_id');
            $table->foreignId('metadata_verified_by_id')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('metadata_verified_at')->nullable()->after('metadata_verified_by_id');
            $table->foreignId('decision_by_id')->nullable()->after('metadata_verified_at')->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable()->after('decision_by_id');
            $table->text('rejection_reason')->nullable()->after('decided_at');
        });

        Schema::create('manuscript_similarity_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manuscript_id')->constrained()->cascadeOnDelete();
            $table->foreignId('performed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('score');
            $table->unsignedInteger('papers_analyzed');
            $table->json('matches');
            $table->json('feature_matrix')->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manuscript_similarity_checks');

        Schema::table('manuscripts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('decision_by_id');
            $table->dropConstrainedForeignId('metadata_verified_by_id');
            $table->dropConstrainedForeignId('submitted_by_id');
            $table->dropColumn([
                'disk', 'workflow_status', 'submitted_at', 'metadata_verified_at', 'decided_at', 'rejection_reason',
            ]);
        });
    }
};
