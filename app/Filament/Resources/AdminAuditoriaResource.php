<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AdminAuditoriaResource\Pages;
use App\Models\AdminAuditoria;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Registro de auditoría de las acciones del panel (solo lectura). */
class AdminAuditoriaResource extends Resource
{
    protected static ?string $model = AdminAuditoria::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $modelLabel = 'registro de auditoría';

    protected static ?string $pluralModelLabel = 'auditoría';

    protected static ?string $navigationLabel = 'Auditoría';

    protected static ?string $slug = 'auditoria';

    protected static ?int $navigationSort = 9;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['admin', 'usuarioAfectado']))
            ->defaultSort('fecha', 'desc')
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('admin.email')->label('Administrador')->searchable(),
                TextColumn::make('accion')->label('Acción')->badge()->color(fn (string $state) => match ($state) {
                    'suspender' => 'danger',
                    'reactivar' => 'success',
                    default => 'info',
                }),
                TextColumn::make('usuarioAfectado.email')->label('Usuario afectado')->searchable(),
                TextColumn::make('motivo')->label('Motivo')->limit(60)->placeholder('—'),
                TextColumn::make('detalle')
                    ->label('Detalle')
                    ->state(fn (AdminAuditoria $r) => $r->detalle ? json_encode($r->detalle, JSON_UNESCAPED_UNICODE) : null)
                    ->limit(80)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('accion')->label('Acción')->options([
                    'suspender' => 'Suspender',
                    'reactivar' => 'Reactivar',
                    'cambiar_plan' => 'Cambiar plan',
                ]),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdminAuditorias::route('/'),
        ];
    }
}
