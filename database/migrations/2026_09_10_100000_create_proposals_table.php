<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('problem')->nullable();
            $table->text('existing_solutions')->nullable();
            $table->text('research_gaps')->nullable();
            $table->text('proposed_solution')->nullable();
            $table->text('objectives')->nullable();
            $table->string('target_users')->nullable();
            $table->string('technologies')->nullable();
            $table->text('methodology')->nullable();
            $table->unsignedSmallInteger('expected_duration_weeks')->nullable();
            $table->enum('status', ['draft', 'submitted'])->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
