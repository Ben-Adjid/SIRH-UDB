<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    public function up(): void
    {
        // Paramètres de la plateforme (un seul établissement par déploiement)
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Le déploiement existant garde son identité actuelle
        $now = now();
        DB::table('app_settings')->insert([
            ['key' => 'establishment.name', 'value' => 'Université Dakar Bourguiba', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'establishment.short_name', 'value' => 'UDB', 'created_at' => $now, 'updated_at' => $now],
        ]);

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
