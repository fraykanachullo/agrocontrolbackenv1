<?php

namespace App\Filament\Resources\PagoResource\Widgets;

use App\Filament\Support\Metricas;
use App\Filament\Widgets\OpcionesGrafico;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;

class IngresosPorMesChart extends ChartWidget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    /** Sin refresco automático (Filament lo hace cada 5 s por defecto). */
    protected static ?string $pollingInterval = null;

    protected static ?string $heading = 'Ingresos por mes';

    protected static ?string $description = 'Pagos confirmados de los últimos 12 meses, en soles';

    protected static ?string $maxHeight = '240px';

    protected int | string | array $columnSpan = 'full';

    protected function getData(): array
    {
        $serie = Metricas::ingresosPorMes(12);

        return [
            'datasets' => [[
                'label' => 'Ingresos (S/)',
                'data' => array_map(fn ($v) => round($v, 2), array_values($serie)),
                'backgroundColor' => 'rgba(32, 227, 178, 0.55)',
                'hoverBackgroundColor' => '#20E3B2',
                'borderWidth' => 0,
                'borderRadius' => 8,
                'maxBarThickness' => 34,
            ]],
            'labels' => array_map(
                fn (string $mes) => ucfirst(Carbon::createFromFormat('Y-m', $mes)->locale('es')->isoFormat('MMM YY')),
                array_keys($serie)
            ),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        $opciones = OpcionesGrafico::base(leyenda: false);
        unset($opciones['scales']['y']['ticks']['precision']);

        return $opciones;
    }
}
