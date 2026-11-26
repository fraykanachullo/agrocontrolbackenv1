<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Metricas;
use App\Models\SyncRechazo;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class RechazosChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Rechazos de sincronización';

    protected static ?string $description = 'Registros que el servidor no aceptó, últimos 14 días';

    protected static ?string $maxHeight = '260px';

    protected int | string | array $columnSpan = 1;

    protected function getData(): array
    {
        $serie = Metricas::porDia(SyncRechazo::query(), 'created_at');

        return [
            'datasets' => [[
                'label' => 'Rechazos',
                'data' => array_values($serie),
                'backgroundColor' => 'rgba(251, 113, 133, 0.75)',
                'hoverBackgroundColor' => '#FB7185',
                'borderWidth' => 0,
                'borderRadius' => 6,
                'maxBarThickness' => 18,
            ]],
            'labels' => array_map(
                fn (string $dia) => Carbon::parse($dia)->locale('es')->isoFormat('D MMM'),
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
        return OpcionesGrafico::base(leyenda: false);
    }
}
