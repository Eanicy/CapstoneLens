<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposal_review_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('review_round')->default(1);
            $table->string('status', 20)->default('assigned');
            $table->timestamp('assigned_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'reviewer_id']);
            $table->index(['reviewer_id', 'status']);
        });

        Schema::create('proposal_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable()->constrained('proposal_review_assignments')->nullOnDelete();
            $table->unsignedSmallInteger('review_round')->default(1);
            $table->string('decision', 32);
            $table->text('comments');
            $table->json('rubric_snapshot')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['proposal_id', 'reviewer_id', 'review_round']);
            $table->index(['proposal_id', 'review_round']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_reviews');
        Schema::dropIfExists('proposal_review_assignments');
    }
};
