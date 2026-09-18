<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposal_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('engine')->default('rubric-v1');
            $table->unsignedTinyInteger('overall_score');
            $table->enum('decision', ['feasible', 'conditionally_feasible', 'needs_refinement']);
            $table->json('criteria');
            $table->json('strengths')->nullable();
            $table->json('risks')->nullable();
            $table->json('recommendations')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_assessments');
    }
};
