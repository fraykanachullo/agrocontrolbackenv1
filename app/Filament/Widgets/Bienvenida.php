<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Metricas;
use App\Models\SyncRechazo;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class Bienvenida extends Widget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected static string $view = 'filament.admin.widgets.bienvenida';

    protected int | string | array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $ahora = Carbon::now(Metricas::ZONA)->locale('es');
        $hora = (int) $ahora->format('G');

        $saludo = match (true) {
            $hora < 12 => 'Buenos días',
            $hora < 19 => 'Buenas tardes',
            default => 'Buenas noches',
        };

        $nombre = Auth::user()?->nombre_completo ?: Auth::user()?->name;

        return [
            'fecha' => $ahora->isoFormat('dddd D [de] MMMM, YYYY'),
            'saludo' => $saludo . ($nombre ? ', ' . strtok($nombre, ' ') : ''),
            'clientes' => Metricas::clientes()->count(),
            'hectareas' => Metricas::hectareasTotales(),
            'campanasActivas' => Metricas::campanas()->where('estado', 'activa')->count(),
            'rechazos24h' => SyncRechazo::where('created_at', '>=', now()->subDay())->count(),
        ];
    }
}
