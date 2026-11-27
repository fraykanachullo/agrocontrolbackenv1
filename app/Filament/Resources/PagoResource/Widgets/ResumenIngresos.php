<?php

namespace App\Filament\Resources\PagoResource\Widgets;

use App\Filament\Support\Metricas;
use App\Models\AdminAuditoria;
use App\Models\Pago;
use App\Models\User;
use App\Services\Admin\SuscripcionService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/** Ingresos de AgroControl: solo pagos confirmados. */
class ResumenIngresos extends StatsOverviewWidget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    /** Sin refresco automático (Filament lo hace cada 5 s por defecto). */
    protected static ?string $pollingInterval = null;

    protected int | string | array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    public static function soles(float $monto): string
    {
        return 'S/ ' . number_format($monto, 2);
    }

    protected function getStats(): array
    {
        $inicioMes = Carbon::now(Metricas::ZONA)->startOfMonth();
        $inicioMesAnterior = $inicioMes->copy()->subMonth();

        $pagosMes = Pago::confirmados()->where('fecha_pago', '>=', $inicioMes->toDateString())->get(['id', 'user_id', 'monto']);
        $mes = (float) $pagosMes->sum('monto');
        $anterior = (float) Pago::confirmados()
            ->whereBetween('fecha_pago', [$inicioMesAnterior->toDateString(), $inicioMes->copy()->subDay()->toDateString()])
            ->sum('monto');

        // Nuevo = primer pago confirmado de ese cliente; si ya pagó antes, es renovación.
        $renovaciones = $pagosMes->filter(fn (Pago $p) => Pago::confirmados()
            ->where('user_id', $p->user_id)->where('id', '<', $p->id)->exists())->count();
        $nuevos = $pagosMes->count() - $renovaciones;

        $serie = Metricas::ingresosPorMes(12);
        $total12 = array_sum($serie);

        $premiumVigentes = User::where('es_superadmin', false)
            ->where('plan_suscripcion', 'premium')
            ->where(fn ($query) => $query->whereNull('fecha_fin_suscripcion')->orWhere('fecha_fin_suscripcion', '>', now()))
            ->count();

        $vencieron = AdminAuditoria::where('accion', SuscripcionService::ACCION_VENCIMIENTO)
            ->where('fecha', '>=', $inicioMes->copy()->utc())
            ->count();

        $variacion = $anterior > 0 ? round(($mes - $anterior) * 100 / $anterior) : null;

        return [
            Stat::make('Ingresos del mes', self::soles($mes))
                ->description(match (true) {
                    $variacion === null => "{$nuevos} nuevos · {$renovaciones} renovaciones",
                    $variacion >= 0 => "+{$variacion} % vs. mes anterior · {$nuevos} nuevos · {$renovaciones} renov.",
                    default => "{$variacion} % vs. mes anterior · {$nuevos} nuevos · {$renovaciones} renov.",
                })
                ->descriptionIcon($variacion !== null && $variacion < 0 ? 'heroicon-m-arrow-trending-down' : 'heroicon-m-arrow-trending-up')
                ->chart(array_values($serie))
                ->color($variacion !== null && $variacion < 0 ? 'danger' : 'success')
                ->icon('heroicon-o-banknotes'),
            Stat::make('Últimos 12 meses', self::soles($total12))
                ->description('Promedio ' . self::soles($total12 / 12) . ' al mes')
                ->descriptionIcon('heroicon-m-calendar')
                ->color('primary')
                ->icon('heroicon-o-chart-bar'),
            Stat::make('Premium vigentes', number_format($premiumVigentes))
                ->description('Clientes con premium activo hoy')
                ->descriptionIcon('heroicon-m-sparkles')
                ->color('warning')
                ->icon('heroicon-o-star'),
            Stat::make('Vencieron este mes', number_format($vencieron))
                ->description($vencieron > 0 ? 'Oportunidad de renovar' : 'Nadie perdió el premium')
                ->descriptionIcon($vencieron > 0 ? 'heroicon-m-arrow-path' : 'heroicon-m-check-badge')
                ->color($vencieron > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-clock'),
        ];
    }
}
