<?php

namespace App\Filament\Resources\PagoResource\Pages;

use App\Filament\Resources\PagoResource;
use App\Filament\Resources\PagoResource\Widgets\IngresosPorMesChart;
use App\Filament\Resources\PagoResource\Widgets\ResumenIngresos;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListPagos extends ListRecords
{
    protected static string $resource = PagoResource::class;

    protected static ?string $title = 'Pagos e ingresos';

    protected ?string $subheading = 'Lo que te pagan tus clientes. Son ingresos de AgroControl, no finanzas de los agricultores.';

    protected function getHeaderActions(): array
    {
        return [
            PagoResource::accionRegistrarPago(Action::class, elegirCliente: true),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ResumenIngresos::class,
            IngresosPorMesChart::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int | array
    {
        return 1;
    }
}
