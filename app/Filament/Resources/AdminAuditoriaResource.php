<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AdminAuditoriaResource\Pages;
use App\Models\AdminAuditoria;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Registro de auditoría de las acciones del panel (solo lectura). */
class AdminAuditoriaResource extends Resource
{
    protected static ?string $model = AdminAuditoria::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $activeNavigationIcon = 'heroicon-s-clipboard-document-list';

    protected static ?string $navigationGroup = 'Seguridad';

    protected static ?string $modelLabel = 'registro de auditoría';

    protected static ?string $pluralModelLabel = 'auditoría';

    protected static ?string $navigationLabel = 'Auditoría';

    protected static ?string $slug = 'auditoria';

    protected static ?int $navigationSort = 9;

    public const ACCIONES = [
        'suspender' => ['Suspensión', 'danger', 'heroicon-m-no-symbol'],
        'reactivar' => ['Reactivación', 'success', 'heroicon-m-check-circle'],
        'cambiar_plan' => ['Cambio de plan', 'warning', 'heroicon-m-sparkles'],
        'registrar_pago' => ['Pago registrado', 'success', 'heroicon-m-banknotes'],
        'anular_pago' => ['Pago anulado', 'danger', 'heroicon-m-x-circle'],
        'vencimiento_automatico' => ['Venció el premium', 'gray', 'heroicon-m-clock'],
    ];

    /** Resumen legible del detalle guardado en JSON. */
    public static function resumenDetalle(AdminAuditoria $registro): ?string
    {
        $d = $registro->detalle ?? [];

        if ($registro->accion === 'cambiar_plan' && isset($d['antes'], $d['despues'])) {
            $fin = $d['despues']['fecha_fin'] ?? null;

            return ucfirst($d['antes']['plan'] ?? '?') . ' → ' . ucfirst($d['despues']['plan'] ?? '?')
                . ($fin ? ' · vence ' . \Illuminate\Support\Carbon::parse($fin)->format('d/m/Y') : '');
        }

        if ($registro->accion === 'registrar_pago') {
            $fin = $d['despues']['fecha_fin'] ?? null;

            return ($d['plan'] ?? 'Plan') . ' · S/ ' . number_format((float) ($d['monto'] ?? 0), 2)
                . ' · ' . (\App\Models\Pago::METODOS[$d['metodo'] ?? ''] ?? '')
                . ($fin ? ' · vence ' . \Illuminate\Support\Carbon::parse($fin)->format('d/m/Y') : '');
        }

        if ($registro->accion === 'anular_pago') {
            return 'Pago #' . ($d['pago_id'] ?? '?') . ' · S/ ' . number_format((float) ($d['monto'] ?? 0), 2)
                . ' · ahora ' . ucfirst($d['despues']['plan'] ?? '?');
        }

        if ($registro->accion === 'vencimiento_automatico') {
            return 'Premium → Gratuito';
        }

        if ($registro->accion === 'reactivar' && ! empty($d['suspendido_desde'])) {
            return 'Suspendido desde ' . \Illuminate\Support\Carbon::parse($d['suspendido_desde'])->format('d/m/Y');
        }

        return null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['admin', 'usuarioAfectado']))
            ->defaultSort('fecha', 'desc')
            ->emptyStateIcon('heroicon-o-clipboard-document-check')
            ->emptyStateHeading('Sin acciones registradas')
            ->emptyStateDescription('Cada suspensión, reactivación o cambio de plan quedará aquí.')
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (AdminAuditoria $r) => $r->fecha?->copy()->locale('es')->diffForHumans()),
                TextColumn::make('accion')->label('Acción')->badge()
                    ->formatStateUsing(fn (string $state) => self::ACCIONES[$state][0] ?? $state)
                    ->color(fn (string $state) => self::ACCIONES[$state][1] ?? 'gray')
                    ->icon(fn (string $state) => self::ACCIONES[$state][2] ?? null),
                TextColumn::make('usuarioAfectado.name')->label('Cliente')->weight(FontWeight::SemiBold)
                    ->description(fn (AdminAuditoria $r) => $r->usuarioAfectado?->email)
                    ->searchable(['name', 'email'])
                    ->placeholder('Cuenta eliminada'),
                TextColumn::make('detalle')->label('Cambio')
                    ->state(fn (AdminAuditoria $r) => self::resumenDetalle($r))
                    ->placeholder('—'),
                TextColumn::make('motivo')->label('Motivo')->limit(60)->tooltip(fn (AdminAuditoria $r) => $r->motivo)->placeholder('—')->wrap(),
                TextColumn::make('admin.email')->label('Hecho por')->color('gray')->size('sm')->searchable()->placeholder('Sistema (automático)'),
            ])
            ->filters([
                SelectFilter::make('accion')->label('Acción')
                    ->options(array_map(fn (array $a) => $a[0], self::ACCIONES)),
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
