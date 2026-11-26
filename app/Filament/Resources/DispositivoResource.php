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

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('ultimo_contacto', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Usuario')->searchable(),
                TextColumn::make('user.email')->label('Correo')->searchable(),
                TextColumn::make('version_app')->label('Versión de la app')->placeholder('Sin header')->badge()->searchable(),
                TextColumn::make('ultima_ruta')->label('Última llamada')->toggleable(),
                TextColumn::make('ultimo_contacto')->label('Último contacto')->since()->dateTimeTooltip('d/m/Y H:i')->sortable(),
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
