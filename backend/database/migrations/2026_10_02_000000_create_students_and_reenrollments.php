<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('matricule', 30)->unique();
            $table->string('level', 10);
            $table->foreignId('ufr_id')->nullable()->constrained('ufrs')->nullOnDelete();
            $table->enum('status', ['active', 'suspended', 'withdrawn', 'graduated'])->default('active');
            // Situation financière saisie par la scolarité / comptabilité (pas de paiement en ligne pour l'instant)
            $table->enum('financial_status', ['non_renseigne', 'a_jour', 'partiel', 'impaye'])->default('non_renseigne');
            $table->text('financial_note')->nullable();
            $table->timestamp('financial_updated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('reenrollment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('level', 10);
            $table->enum('status', ['submitted', 'approved', 'rejected'])->default('submitted');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'academic_year_id']);
        });

        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        Schema::dropIfExists('reenrollment_requests');
        Schema::dropIfExists('students');
    }
};
