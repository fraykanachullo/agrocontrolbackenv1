<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Metricas;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class AltasClientesChart extends ChartWidget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    /** Sin refresco automático (Filament lo hace cada 5 s por defecto). */
    protected static ?string $pollingInterval = null;

    protected static ?int $sort = 2;

    protected static ?string $heading = 'Altas de clientes';

    protected static ?string $description = 'Últimos 6 meses, gratuitos y premium';

    protected static ?string $maxHeight = '260px';

    protected int | string | array $columnSpan = ['md' => 1, 'xl' => 2];

    protected function getData(): array
    {
        $todos = Metricas::porMes(Metricas::clientes(), 'created_at');
        $premium = Metricas::porMes(Metricas::clientes()->where('plan_suscripcion', 'premium'), 'created_at');

        return [
            'datasets' => [
                [
                    'label' => 'Todas las altas',
                    'data' => array_values($todos),
                    'borderColor' => '#20E3B2',
                    'backgroundColor' => 'rgba(32, 227, 178, 0.14)',
                    'pointBackgroundColor' => '#20E3B2',
                    'fill' => true,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Hoy en premium',
                    'data' => array_values($premium),
                    'borderColor' => '#FBBF24',
                    'backgroundColor' => 'rgba(251, 191, 36, 0.0)',
                    'pointBackgroundColor' => '#FBBF24',
                    'borderDash' => [6, 4],
                    'tension' => 0.35,
                ],
            ],
            'labels' => array_map(
                fn (string $mes) => ucfirst(Carbon::createFromFormat('Y-m', $mes)->locale('es')->isoFormat('MMM YY')),
                array_keys($todos)
            ),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return OpcionesGrafico::base();
    }
}
