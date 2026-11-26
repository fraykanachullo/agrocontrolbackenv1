<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DispositivoResource\Pages;
use App\Models\Dispositivo;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Salud de sincronización: último contacto y versión de la app por usuario. */
class DispositivoResource extends Resource
{
    protected static ?string $model = Dispositivo::class;

    protected static ?string $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $navigationGroup = 'Salud técnica';

    protected static ?string $modelLabel = 'dispositivo';

    protected static ?string $pluralModelLabel = 'dispositivos';

    protected static ?string $navigationLabel = 'Dispositivos';

    protected static ?string $activeNavigationIcon = 'heroicon-s-device-phone-mobile';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('ultimo_contacto', 'desc')
            ->emptyStateIcon('heroicon-o-device-phone-mobile')
            ->emptyStateHeading('Aún no hay sincronizaciones')
            ->emptyStateDescription('Cada llamada de la app a /api/v1/sync registra aquí su versión y último contacto.')
            ->columns([
                TextColumn::make('user.name')->label('Cliente')->weight('semibold')
                    ->description(fn (Dispositivo $record) => $record->user?->email)
                    ->searchable(['name', 'email'])
                    ->url(fn (Dispositivo $record) => $record->user ? UserResource::getUrl('view', ['record' => $record->user]) : null),
                TextColumn::make('version_app')->label('Versión de la app')->placeholder('Sin header')->badge()->color('info')->searchable(),
                TextColumn::make('ultima_ruta')->label('Última llamada')->fontFamily('mono')->size('xs')->color('gray')->toggleable(),
                TextColumn::make('ultimo_contacto')->label('Último contacto')->since()->dateTimeTooltip('d/m/Y H:i')->sortable()
                    ->icon('heroicon-m-signal')
                    ->iconColor(fn ($state) => UserResource::colorSincronizacion($state)),
            ])
            ->filters([
                Filter::make('sin_contacto_7_dias')
                    ->label('Sin contacto hace más de 7 días')
                    ->query(fn (Builder $query) => $query->where('ultimo_contacto', '<', now()->subDays(7))),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDispositivos::route('/'),
        ];
    }
}
