<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cuentas que piden una acción del equipo: suspendidas, con el plan vencido,
 * con rechazos de sincronización en 24 h o sin sincronizar hace más de 7 días.
 */
class ClientesQueRequierenAtencion extends TableWidget
{
    /** Se dibuja con la página: el servidor de desarrollo atiende una petición a la vez. */
    protected static bool $isLazy = false;

    protected static ?int $sort = 4;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $heading = 'Clientes que requieren atención';

    public static function consulta(): Builder
    {
        return UserResource::getEloquentQuery()
            ->where('es_superadmin', false)
            ->where(function (Builder $query) {
                $query->whereNotNull('suspendido_en')
                    ->orWhere(fn (Builder $query) => $query
                        ->where('plan_suscripcion', 'premium')
                        ->whereNotNull('fecha_fin_suscripcion')
                        ->where('fecha_fin_suscripcion', '<', now()))
                    ->orWhereHas('syncRechazos', fn (Builder $query) => $query->where('created_at', '>=', now()->subDay()))
                    ->orWhere(fn (Builder $query) => $query
                        ->whereHas('dispositivos')
                        ->whereDoesntHave('dispositivos', fn (Builder $query) => $query->where('ultimo_contacto', '>=', now()->subDays(7))));
            });
    }

    /** @return list<array{0:string,1:string}> [texto, color] */
    public static function motivos(User $user): array
    {
        $motivos = [];

        if ($user->estaSuspendido()) {
            $motivos[] = ['Suspendido', 'danger'];
        }
        if ($user->plan_suscripcion === 'premium' && $user->fecha_fin_suscripcion?->isPast()) {
            $motivos[] = ['Plan vencido', 'warning'];
        }
        if ((int) $user->rechazos_24h > 0) {
            $motivos[] = ["{$user->rechazos_24h} rechazos en 24 h", 'danger'];
        }
        if ($user->ultima_sincronizacion && now()->diffInDays($user->ultima_sincronizacion, true) > 7) {
            $motivos[] = ['Sin sincronizar +7 días', 'gray'];
        }

        return $motivos;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(self::consulta())
            ->defaultSort('ultima_sincronizacion', 'desc')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateIcon('heroicon-o-check-badge')
            ->emptyStateHeading('Nada pendiente')
            ->emptyStateDescription('Ningún cliente necesita atención en este momento.')
            ->recordUrl(fn (User $record) => UserResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Cliente')
                    ->weight('semibold')
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('motivo')
                    ->label('Motivo')
                    ->state(fn (User $record) => array_column(self::motivos($record), 0))
                    ->badge()
                    ->color(function (string $state, User $record) {
                        foreach (self::motivos($record) as [$texto, $color]) {
                            if ($texto === $state) {
                                return $color;
                            }
                        }

                        return 'gray';
                    }),
                TextColumn::make('plan_suscripcion')
                    ->label('Plan')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === 'premium' ? 'warning' : 'gray'),
                TextColumn::make('ultima_sincronizacion')
                    ->label('Última sincronización')
                    ->since()
                    ->placeholder('Nunca')
                    ->sortable(),
            ]);
    }
}
