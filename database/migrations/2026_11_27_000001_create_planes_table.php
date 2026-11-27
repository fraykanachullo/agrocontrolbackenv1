<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Planes que AgroControl vende (p. ej. "Premium mensual", "Premium anual").
     * Cada plan da acceso a un nivel de la app (users.plan_suscripcion: gratuito|premium).
     */
    public function up(): void
    {
        Schema::create('planes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('nivel', 20)->default('premium');
            $table->decimal('precio', 10, 2);
            $table->unsignedSmallInteger('duracion_dias');
            $table->string('descripcion', 300)->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planes');
    }
};
