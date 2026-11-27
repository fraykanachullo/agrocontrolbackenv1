<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string | Htmlable
    {
        /** @var User $user */
        $user = $this->getRecord();

        return $user->nombre_completo ?: $user->name;
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->email;
    }

    /** La ficha lee la misma consulta que el listado (con las cifras agregadas). */
    protected function resolveRecord(int | string $key): User
    {
        return UserResource::getEloquentQuery()->findOrFail($key);
    }

    /**
     * En cada petición de Livewire el registro se restaura con una consulta simple
     * (sin campañas, hectáreas ni última sincronización): se vuelve a leer completo.
     */
    public function hydrate(): void
    {
        $this->record = $this->resolveRecord($this->record->getKey());
    }

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Resources\PagoResource::accionRegistrarPago(Action::class),
            UserResource::accionCambiarPlan(Action::class),
            UserResource::accionReactivar(Action::class),
            UserResource::accionSuspender(Action::class),
        ];
    }
}
