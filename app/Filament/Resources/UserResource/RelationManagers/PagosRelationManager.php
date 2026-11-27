<?php

namespace App\Filament\Resources\UserResource\RelationManagers;

use App\Filament\Resources\PagoResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class PagosRelationManager extends RelationManager
{
    protected static string $relationship = 'pagos';

    protected static ?string $title = 'Pagos';

    protected static ?string $icon = 'heroicon-o-banknotes';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return PagoResource::configurarTabla($table, conCliente: false)
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Este cliente aún no ha pagado')
            ->emptyStateDescription('Usa “Registrar pago” arriba cuando te pague.');
    }
}
