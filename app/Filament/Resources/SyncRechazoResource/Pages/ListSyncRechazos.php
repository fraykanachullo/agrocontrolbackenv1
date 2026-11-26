<?php

namespace App\Filament\Resources\SyncRechazoResource\Pages;

use App\Filament\Resources\SyncRechazoResource;
use Filament\Resources\Pages\ListRecords;

class ListSyncRechazos extends ListRecords
{
    protected static string $resource = SyncRechazoResource::class;

    protected static ?string $title = 'Rechazos de sincronización';

    protected ?string $subheading = 'Registros que el servidor no aceptó al sincronizar. Solo el motivo técnico, nunca montos.';
}
