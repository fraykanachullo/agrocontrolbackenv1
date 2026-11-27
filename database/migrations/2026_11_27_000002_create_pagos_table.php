<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pagos que los clientes hacen a AgroControl (Yape, Plin, transferencia…).
     * Son ingresos del negocio, no datos financieros de los agricultores.
     */
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            // restrict: el historial de cobros se conserva (contabilidad/SUNAT); no se puede
            // borrar una cuenta que tiene pagos registrados.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('planes')->restrictOnDelete();
            $table->decimal('monto', 10, 2);
            $table->string('moneda', 3)->default('PEN');
            $table->string('metodo', 20);
            $table->string('numero_operacion', 60)->nullable();
            $table->date('fecha_pago');
            $table->timestamp('periodo_desde');
            $table->timestamp('periodo_hasta');
            $table->string('comprobante_path')->nullable();
            $table->string('notas', 500)->nullable();
            $table->string('estado', 20)->default('confirmado');
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('anulado_en')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->timestamps();

            // Un mismo número de operación no se puede registrar dos veces con el mismo método.
            $table->unique(['metodo', 'numero_operacion']);
            $table->index(['estado', 'fecha_pago']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
