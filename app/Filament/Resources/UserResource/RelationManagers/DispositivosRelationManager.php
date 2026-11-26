<?php

namespace App\Filament\Resources\UserResource\RelationManagers;

use App\Filament\Resources\UserResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DispositivosRelationManager extends RelationManager
{
    protected static string $relationship = 'dispositivos';

    protected static ?string $title = 'Versiones de la app';

    protected static ?string $icon = 'heroicon-o-device-phone-mobile';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('ultimo_contacto', 'desc')
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->emptyStateIcon('heroicon-o-device-phone-mobile')
            ->emptyStateHeading('Todavía no sincroniza')
            ->emptyStateDescription('Aparecerá aquí cuando la app llame a la sincronización.')
            ->columns([
                TextColumn::make('version_app')->label('Versión')->badge()->color('info')->placeholder('Sin header'),
                TextColumn::make('ultima_ruta')->label('Última llamada')->fontFamily('mono')->size('xs')->color('gray'),
                TextColumn::make('ultimo_contacto')->label('Último contacto')->since()->dateTimeTooltip('d/m/Y H:i')
                    ->icon('heroicon-m-signal')
                    ->iconColor(fn ($state) => UserResource::colorSincronizacion($state)),
                TextColumn::make('created_at')->label('Primera vez')->date('d/m/Y')->color('gray'),
            ]);
    }
}
