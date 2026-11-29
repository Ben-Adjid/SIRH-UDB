<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Présence de chaque étudiant à une séance de cours (appel)
        Schema::create('student_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->enum('status', ['present', 'late', 'absent', 'excused']);
            $table->enum('justification_status', ['none', 'pending', 'accepted', 'rejected'])->default('none');
            $table->text('justification_note')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('justified_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'student_id', 'attendance_date'], 'student_attendances_unique');
            $table->index(['student_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_attendances');
    }
};
