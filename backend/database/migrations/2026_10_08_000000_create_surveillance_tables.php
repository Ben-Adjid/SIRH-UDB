<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_invigilators', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable()->after('user_id');
        });

        Schema::create('exam_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->enum('severity', ['info', 'warning', 'critical'])->default('info');
            $table->text('description');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['schedule_id', 'severity']);
        });

        Role::firstOrCreate(['name' => 'surveillant', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_incidents');
        Schema::table('exam_invigilators', function (Blueprint $table) {
            $table->dropColumn('checked_in_at');
        });
    }
};
