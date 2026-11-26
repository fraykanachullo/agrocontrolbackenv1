<?php

namespace App\Filament\Resources\AdminAuditoriaResource\Pages;

use App\Filament\Resources\AdminAuditoriaResource;
use Filament\Resources\Pages\ListRecords;

class ListAdminAuditorias extends ListRecords
{
    protected static string $resource = AdminAuditoriaResource::class;

    protected static ?string $title = 'Auditoría';

    protected ?string $subheading = 'Cada acción del panel queda registrada con quién la hizo, cuándo y por qué.';
}
