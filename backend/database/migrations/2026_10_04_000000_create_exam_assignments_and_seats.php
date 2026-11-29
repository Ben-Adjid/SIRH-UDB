<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Surveillants affectés à un examen (un examen = une ligne de schedules de type "exam")
        Schema::create('exam_invigilators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['schedule_id', 'user_id']);
        });

        // Place attribuée à un étudiant pour un examen : c'est aussi la base de sa convocation
        Schema::create('exam_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->unsignedInteger('seat_number');
            $table->timestamps();

            $table->unique(['schedule_id', 'student_id']);
            $table->unique(['schedule_id', 'classroom_id', 'seat_number'], 'exam_seats_room_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_seats');
        Schema::dropIfExists('exam_invigilators');
    }
};
