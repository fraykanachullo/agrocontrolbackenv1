<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Marca el ingreso que el servidor crea al liquidar un envío, para no contar la venta dos veces. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transacciones_financieras', function (Blueprint $table) {
            $table->foreignId('cosecha_envio_id')->nullable()->constrained('cosechas_envios')->cascadeOnDelete();
        });

        // Ingresos ya creados: sin uuid (no vienen del teléfono) y con los datos de su envío.
        DB::table('transacciones_financieras')
            ->where('tipo', 'ingreso')->whereNull('uuid_local')
            ->where(fn ($q) => $q->where('descripcion', 'like', 'Liquidación envío a %')->orWhere('descripcion', 'like', 'Venta directa en parcela - %'))
            ->orderBy('id')->get()
            ->each(function ($ingreso) {
                $envio = DB::table('cosechas_envios')
                    ->where('campana_id', $ingreso->campana_id)->where('estado', 'liquidado')
                    ->where('monto_neto_final', $ingreso->monto)->whereDate('fecha_liquidacion', $ingreso->fecha)
                    ->whereNotIn('id', DB::table('transacciones_financieras')->whereNotNull('cosecha_envio_id')->select('cosecha_envio_id'))
                    ->value('id');
                if ($envio) {
                    DB::table('transacciones_financieras')->where('id', $ingreso->id)->update(['cosecha_envio_id' => $envio]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('transacciones_financieras', fn (Blueprint $table) => $table->dropConstrainedForeignId('cosecha_envio_id'));
    }
};
