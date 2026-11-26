<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SyncRechazoResource\Pages;
use App\Models\SyncRechazo;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Registros que el servidor rechazó al sincronizar (sin montos). */
class SyncRechazoResource extends Resource
{
    protected static ?string $model = SyncRechazo::class;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationGroup = 'Salud técnica';

    protected static ?string $modelLabel = 'rechazo de sincronización';

    protected static ?string $pluralModelLabel = 'rechazos de sincronización';

    protected static ?string $navigationLabel = 'Rechazos de sync';

    protected static ?string $activeNavigationIcon = 'heroicon-s-exclamation-triangle';

    protected static ?int $navigationSort = 3;

    public const TIPOS = [
        'syncCampanas' => 'Campañas',
        'syncActividades' => 'Actividades',
        'syncTransacciones' => 'Movimientos',
        'syncCosechas' => 'Cosechas',
        'liquidarCosechas' => 'Liquidaciones',
    ];

    public static function getBreadcrumb(): string
    {
        return 'Rechazos de sincronización';
    }

    public static function getNavigationBadge(): ?string
    {
        $total = SyncRechazo::where('created_at', '>=', now()->subDay())->count();

        return $total > 0 ? (string) $total : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->emptyStateHeading('Sin rechazos')
            ->emptyStateDescription('El servidor aceptó todos los registros sincronizados en este periodo.')
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (SyncRechazo $r) => $r->created_at?->copy()->locale('es')->diffForHumans()),
                TextColumn::make('user.name')->label('Cliente')->weight('semibold')
                    ->description(fn (SyncRechazo $r) => $r->user?->email)
                    ->searchable(['name', 'email'])
                    ->url(fn (SyncRechazo $r) => $r->user ? UserResource::getUrl('view', ['record' => $r->user]) : null),
                TextColumn::make('tipo')->label('Tipo')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => self::TIPOS[$state] ?? $state),
                TextColumn::make('error')->label('Motivo')->limit(80)->tooltip(fn (SyncRechazo $r) => $r->error)
                    ->color('danger')->icon('heroicon-m-x-circle')->iconColor('danger')->wrap()->searchable(),
                TextColumn::make('uuid_local')->label('UUID local')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('ultimas_24h')
                    ->label('Últimas 24 h')
                    ->default()
                    ->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subDay())),
                SelectFilter::make('tipo')->label('Tipo')->options(self::TIPOS),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSyncRechazos::route('/'),
        ];
    }
}
