<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registros que el servidor rechazó al sincronizar (sin montos: solo tipo, uuid y motivo). */
    public function up(): void
    {
        Schema::create('sync_rechazos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 50);
            $table->string('uuid_local', 100)->nullable();
            $table->string('error', 500);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_rechazos');
    }
};
