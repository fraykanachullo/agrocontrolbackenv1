<?php

namespace App\Filament\Widgets;

use App\Models\Campana;
use App\Models\Dispositivo;
use App\Models\SyncRechazo;
use App\Models\User;
use App\Scopes\TenantScope;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Resumen del inicio del panel: solo conteos, nunca montos. */
class SaludGeneral extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $hace24h = now()->subDay();

        return [
            Stat::make('Clientes', User::count())
                ->description(User::where('plan_suscripcion', 'premium')->count() . ' premium'),
            Stat::make('Sincronizaron en 24 h', Dispositivo::where('ultimo_contacto', '>=', $hace24h)->distinct()->count('user_id')),
            Stat::make('Rechazos en 24 h', SyncRechazo::where('created_at', '>=', $hace24h)->count())
                ->color('danger'),
            Stat::make('Suspendidos', User::whereNotNull('suspendido_en')->count()),
            // TenantScope quitado a propósito: es un total de toda la plataforma.
            Stat::make('Campañas activas', Campana::withoutGlobalScope(TenantScope::class)->where('estado', 'activa')->count()),
        ];
    }
}
