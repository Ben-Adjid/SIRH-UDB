<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('contract_type', ['contrat_enseignant', 'contrat_administratif', 'vacation']);
            $table->foreignId('ufr_id')->nullable()->constrained('ufrs')->nullOnDelete();
            $table->string('location')->nullable();
            $table->enum('status', ['draft', 'open', 'closed'])->default('draft');
            $table->date('deadline')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained('job_offers')->cascadeOnDelete();
            $table->string('label');
            $table->unsignedTinyInteger('weight')->default(1);
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('job_offer_id')->constrained('job_offers')->cascadeOnDelete();
            $table->string('full_name');
            $table->string('email');
            $table->string('phone', 30)->nullable();
            $table->string('cv_link', 500)->nullable();
            $table->text('motivation')->nullable();
            $table->enum('status', ['received', 'shortlisted', 'interview', 'rejected', 'hired'])->default('received');
            $table->timestamp('consent_at');
            $table->foreignId('hired_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['job_offer_id', 'status']);
        });

        Schema::create('application_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('job_criterion_id')->constrained('job_criteria')->cascadeOnDelete();
            $table->foreignId('evaluator_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('score'); // 0 à 5
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['job_application_id', 'job_criterion_id', 'evaluator_id'], 'application_scores_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_scores');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_criteria');
        Schema::dropIfExists('job_offers');
    }
};
