<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard;

class Inicio extends Dashboard
{
    protected static ?string $title = 'Inicio';

    protected static ?string $navigationLabel = 'Inicio';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?string $activeNavigationIcon = 'heroicon-s-home';

    public function getColumns(): int | string | array
    {
        return ['md' => 2, 'xl' => 3];
    }

    /** El saludo ya hace de encabezado. */
    public function getHeading(): string
    {
        return '';
    }
}
