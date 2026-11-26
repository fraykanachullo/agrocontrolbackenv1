<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Cada acción del panel de superadministrador queda registrada aquí. */
    public function up(): void
    {
        Schema::create('admin_auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('accion', 50);
            $table->foreignId('usuario_afectado_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo', 500)->nullable();
            $table->json('detalle')->nullable();
            $table->timestamp('fecha')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_auditoria');
    }
};
