<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Metricas;
use App\Models\Dispositivo;
use App\Models\SyncRechazo;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Indicadores del inicio: solo conteos, nunca montos. */
class IndicadoresClave extends StatsOverviewWidget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $hace24h = now()->subDay();

        $clientes = Metricas::clientes()->count();
        $altas30 = Metricas::clientes()->where('created_at', '>=', now()->subDays(30))->count();
        $altasPorDia = Metricas::porDia(Metricas::clientes(), 'created_at');

        $premium = Metricas::clientes()->where('plan_suscripcion', 'premium')->count();
        $conversion = $clientes > 0 ? round($premium * 100 / $clientes) : 0;

        $activos = Dispositivo::where('ultimo_contacto', '>=', $hace24h)->distinct()->count('user_id');

        $rechazos = SyncRechazo::where('created_at', '>=', $hace24h)->count();
        $rechazosPorDia = Metricas::porDia(SyncRechazo::query(), 'created_at');

        return [
            Stat::make('Clientes', number_format($clientes))
                ->description($altas30 > 0 ? "+{$altas30} en los últimos 30 días" : 'Sin altas en 30 días')
                ->descriptionIcon($altas30 > 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-minus')
                ->chart(array_values($altasPorDia))
                ->color('primary')
                ->icon('heroicon-o-users'),
            Stat::make('Plan premium', number_format($premium))
                ->description("{$conversion} % de conversión")
                ->descriptionIcon('heroicon-m-sparkles')
                ->color('warning')
                ->icon('heroicon-o-star'),
            Stat::make('Sincronizaron en 24 h', number_format($activos))
                ->description($clientes > 0 ? 'de ' . number_format($clientes) . ' clientes' : 'Aún no hay clientes')
                ->descriptionIcon('heroicon-m-signal')
                ->color('info')
                ->icon('heroicon-o-arrow-path'),
            Stat::make('Rechazos en 24 h', number_format($rechazos))
                ->description($rechazos > 0 ? 'Revisar en Salud técnica' : 'Todo en orden')
                ->descriptionIcon($rechazos > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-badge')
                ->chart(array_values($rechazosPorDia))
                ->color($rechazos > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-shield-exclamation')
                ->url($rechazos > 0 ? \App\Filament\Resources\SyncRechazoResource::getUrl() : null),
        ];
    }
}
