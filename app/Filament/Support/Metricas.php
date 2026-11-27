<?php

namespace App\Filament\Support;

use App\Models\Campana;
use App\Models\User;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Cifras agregadas para el panel. Nunca toca transacciones ni montos.
 * Las series se agrupan en PHP para funcionar igual en SQLite y PostgreSQL.
 */
class Metricas
{
    /** m² de un topo en Majes (mismo valor por defecto que la app). */
    public const M2_POR_TOPO = 3496;

    public const ZONA = 'America/Lima';

    /** Clientes = cuentas de agricultores (sin superadmins). */
    public static function clientes(): Builder
    {
        return User::query()->where('es_superadmin', false);
    }

    /** TenantScope quitado a propósito: son totales de toda la plataforma. */
    public static function campanas(): Builder
    {
        return Campana::withoutGlobalScope(TenantScope::class);
    }

    public static function expresionHectareas(): string
    {
        $factor = self::M2_POR_TOPO / 10000;

        return "coalesce(sum(case when tipo_extension = 'topo' then extension * {$factor} else extension end), 0)";
    }

    public static function hectareasTotales(): float
    {
        return (float) self::campanas()->selectRaw(self::expresionHectareas() . ' as total')->value('total');
    }

    /**
     * Suma de pagos confirmados por mes (fecha_pago), últimos $meses meses.
     *
     * @return array<string, float> ['2026-06' => 249.0, ...]
     */
    public static function ingresosPorMes(int $meses = 12): array
    {
        $mesActual = Carbon::now(self::ZONA)->startOfMonth();
        $desde = $mesActual->copy()->subMonths($meses - 1);

        $serie = [];
        for ($m = $desde->copy(); $m->lte($mesActual); $m->addMonth()) {
            $serie[$m->format('Y-m')] = 0.0;
        }

        \App\Models\Pago::confirmados()
            ->where('fecha_pago', '>=', $desde->toDateString())
            ->get(['fecha_pago', 'monto'])
            ->each(function ($pago) use (&$serie) {
                $mes = $pago->fecha_pago->format('Y-m');
                if (isset($serie[$mes])) {
                    $serie[$mes] += (float) $pago->monto;
                }
            });

        return $serie;
    }

    /**
     * Conteo por día de los últimos $dias días (hora de Perú), del más antiguo al de hoy.
     *
     * @return array<string, int> ['2026-11-12' => 3, ...]
     */
    public static function porDia(Builder $query, string $columna, int $dias = 14): array
    {
        $hoy = Carbon::now(self::ZONA)->startOfDay();
        $desde = $hoy->copy()->subDays($dias - 1);

        $serie = [];
        for ($d = $desde->copy(); $d->lte($hoy); $d->addDay()) {
            $serie[$d->toDateString()] = 0;
        }

        $query->where($columna, '>=', $desde->copy()->utc())
            ->pluck($columna)
            ->each(function ($fecha) use (&$serie) {
                $dia = Carbon::parse($fecha, 'UTC')->setTimezone(self::ZONA)->toDateString();
                if (isset($serie[$dia])) {
                    $serie[$dia]++;
                }
            });

        return $serie;
    }

    /**
     * Conteo por mes de los últimos $meses meses.
     *
     * @return array<string, int> ['2026-06' => 4, ...]
     */
    public static function porMes(Builder $query, string $columna, int $meses = 6): array
    {
        $mesActual = Carbon::now(self::ZONA)->startOfMonth();
        $desde = $mesActual->copy()->subMonths($meses - 1);

        $serie = [];
        for ($m = $desde->copy(); $m->lte($mesActual); $m->addMonth()) {
            $serie[$m->format('Y-m')] = 0;
        }

        $query->where($columna, '>=', $desde->copy()->utc())
            ->pluck($columna)
            ->each(function ($fecha) use (&$serie) {
                $mes = Carbon::parse($fecha, 'UTC')->setTimezone(self::ZONA)->format('Y-m');
                if (isset($serie[$mes])) {
                    $serie[$mes]++;
                }
            });

        return $serie;
    }
}
