<?php

namespace App\Filament\Widgets;

/** Estilo común de los gráficos (Chart.js) del panel. */
final class OpcionesGrafico
{
    public static function base(bool $leyenda = true): array
    {
        return [
            'maintainAspectRatio' => false,
            'interaction' => ['intersect' => false, 'mode' => 'index'],
            'plugins' => [
                'legend' => [
                    'display' => $leyenda,
                    'position' => 'bottom',
                    'labels' => ['usePointStyle' => true, 'boxWidth' => 8, 'padding' => 16],
                ],
            ],
            'scales' => [
                'x' => [
                    'grid' => ['display' => false],
                    'border' => ['display' => false],
                ],
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                    'grid' => ['color' => 'rgba(116, 136, 126, 0.15)'],
                    'border' => ['display' => false],
                ],
            ],
        ];
    }
}
