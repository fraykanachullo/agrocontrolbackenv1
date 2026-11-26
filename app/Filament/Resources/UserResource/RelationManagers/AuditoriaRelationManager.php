<?php

namespace App\Filament\Resources\UserResource\RelationManagers;

use App\Filament\Resources\AdminAuditoriaResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class AuditoriaRelationManager extends RelationManager
{
    protected static string $relationship = 'auditoriasRecibidas';

    protected static ?string $title = 'Historial de acciones';

    protected static ?string $icon = 'heroicon-o-clipboard-document-list';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return AdminAuditoriaResource::table($table)
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Sin acciones registradas')
            ->emptyStateDescription('Aquí verás suspensiones, reactivaciones y cambios de plan.');
    }
}
