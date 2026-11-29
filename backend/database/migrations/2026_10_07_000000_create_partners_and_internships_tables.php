<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('partner_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sector')->nullable();
            $table->string('address')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        Schema::create('internship_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('partner_companies')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('location')->nullable();
            $table->unsignedTinyInteger('duration_weeks')->default(8);
            $table->enum('level', ['L1', 'L2', 'L3', 'M1', 'M2'])->nullable();
            $table->foreignId('ufr_id')->nullable()->constrained('ufrs')->nullOnDelete();
            $table->enum('status', ['draft', 'open', 'closed'])->default('draft');
            $table->date('deadline')->nullable();
            $table->timestamps();
        });

        Schema::create('internship_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internship_offer_id')->constrained('internship_offers')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->text('motivation')->nullable();
            $table->enum('status', ['submitted', 'accepted', 'rejected'])->default('submitted');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['internship_offer_id', 'student_id'], 'internship_applications_unique');
        });

        // Convention de stage : demandée par la scolarité, signée par l'établissement
        Schema::create('internship_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internship_application_id')->unique()->constrained('internship_applications')->cascadeOnDelete();
            $table->string('reference', 30)->unique();
            $table->enum('status', ['requested', 'signed', 'cancelled'])->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internship_agreements');
        Schema::dropIfExists('internship_applications');
        Schema::dropIfExists('internship_offers');
        Schema::dropIfExists('partner_companies');
    }
};
