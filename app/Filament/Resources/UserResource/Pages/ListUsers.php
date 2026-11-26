<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected ?string $subheading = 'Cuentas de agricultores: plan, estado y salud de sincronización. Sin datos financieros.';

    public function getTabs(): array
    {
        $contar = fn (callable $filtro) => $filtro(User::query())->count();

        return [
            'todos' => Tab::make('Todos')
                ->badge($contar(fn (Builder $query) => $query)),
            'premium' => Tab::make('Premium')
                ->icon('heroicon-m-sparkles')
                ->badge($contar(fn (Builder $query) => $query->where('plan_suscripcion', 'premium')))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('plan_suscripcion', 'premium')),
            'gratuito' => Tab::make('Gratuito')
                ->badge($contar(fn (Builder $query) => $query->where('plan_suscripcion', 'gratuito')))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('plan_suscripcion', 'gratuito')),
            'suspendidos' => Tab::make('Suspendidos')
                ->icon('heroicon-m-no-symbol')
                ->badge($contar(fn (Builder $query) => $query->whereNotNull('suspendido_en')))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('suspendido_en')),
        ];
    }
}
