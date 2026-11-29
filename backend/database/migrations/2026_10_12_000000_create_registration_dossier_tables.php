<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Pièces du dossier d'inscription (historique : la plus récente par type fait foi)
        Schema::create('student_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('type', ['piece_identite', 'acte_naissance', 'diplome', 'photo', 'releve_bac', 'certificat_medical', 'autre']);
            $table->string('file_path', 255);
            $table->string('original_name', 255);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->enum('status', ['submitted', 'validated', 'rejected'])->default('submitted');
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'type']);
        });

        // Paiements encaissés au guichet
        Schema::create('student_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->enum('method', ['cash', 'bank_transfer', 'mobile_money', 'check']);
            $table->string('reference', 100)->nullable();
            $table->date('paid_at');
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'paid_at']);
        });

        // Rendez-vous à la scolarité (inscription, régularisation de paiement, autre)
        Schema::create('student_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('purpose', ['reenrollment', 'payment', 'other'])->default('reenrollment');
            $table->date('requested_date');
            $table->dateTime('slot_at')->nullable();
            $table->enum('status', ['requested', 'scheduled', 'done', 'cancelled'])->default('requested');
            $table->string('note', 255)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_appointments');
        Schema::dropIfExists('student_payments');
        Schema::dropIfExists('student_documents');
    }
};
