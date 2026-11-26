<?php

namespace App\Filament\Resources\DispositivoResource\Pages;

use App\Filament\Resources\DispositivoResource;
use Filament\Resources\Pages\ListRecords;

class ListDispositivos extends ListRecords
{
    protected static string $resource = DispositivoResource::class;

    protected static ?string $title = 'Dispositivos';

    protected ?string $subheading = 'Versión de la app y último contacto de cada cliente con la sincronización.';
}
