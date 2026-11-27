<?php

namespace App\Filament\Resources\PlanResource\Pages;

use App\Filament\Resources\PlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPlanes extends ListRecords
{
    protected static string $resource = PlanResource::class;

    protected static ?string $title = 'Planes';

    protected ?string $subheading = 'Precio y duración de lo que vendes. Para cambiar el orden pulsa ⇅ y arrastra las filas.';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nuevo plan')->icon('heroicon-m-plus')];
    }
}
