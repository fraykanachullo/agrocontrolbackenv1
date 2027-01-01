<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pasos del despacho que marca el teléfono. Una venta sin cobrar no es dinero recaudado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cosechas_envios', function (Blueprint $table) {
            $table->date('fecha_salida')->nullable();
            $table->date('fecha_recepcion')->nullable();
            $table->date('fecha_cobro')->nullable();
            $table->boolean('cobrado')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('cosechas_envios', fn (Blueprint $table) => $table->dropColumn(['fecha_salida', 'fecha_recepcion', 'fecha_cobro', 'cobrado']));
    }
};
