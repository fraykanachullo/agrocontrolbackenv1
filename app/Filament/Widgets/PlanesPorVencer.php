<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Filament\Support\Metricas;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Suscripciones premium que vencen en los próximos 15 días: oportunidad de renovar. */
class PlanesPorVencer extends TableWidget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $heading = 'Premium por vencer (15 días)';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Metricas::clientes()
                    ->where('plan_suscripcion', 'premium')
                    ->whereBetween('fecha_fin_suscripcion', [now(), now()->addDays(15)])
            )
            ->defaultSort('fecha_fin_suscripcion')
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->emptyStateIcon('heroicon-o-calendar')
            ->emptyStateHeading('Sin vencimientos próximos')
            ->emptyStateDescription('Ninguna suscripción premium vence en los próximos 15 días.')
            ->recordUrl(fn (User $record) => UserResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Cliente')
                    ->weight('semibold')
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('telefono')->label('Teléfono')->placeholder('—')->copyable(),
                TextColumn::make('fecha_fin_suscripcion')
                    ->label('Vence')
                    ->date('d/m/Y')
                    ->sortable()
                    ->description(fn (User $record) => 'en ' . max(0, (int) ceil(now()->diffInDays($record->fecha_fin_suscripcion, false))) . ' días'),
            ]);
    }
}
