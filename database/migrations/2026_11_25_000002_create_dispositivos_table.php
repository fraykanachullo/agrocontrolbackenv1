<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Un registro por usuario y versión de la app; se actualiza en cada llamada a /api/v1/sync/*. */
    public function up(): void
    {
        Schema::create('dispositivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('version_app', 50)->nullable();
            $table->string('ultima_ruta', 100)->nullable();
            $table->timestamp('ultimo_contacto');
            $table->timestamps();

            $table->index(['user_id', 'version_app']);
            $table->index('ultimo_contacto');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos');
    }
};
