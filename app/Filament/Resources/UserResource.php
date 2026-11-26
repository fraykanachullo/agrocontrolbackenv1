<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Campana;
use App\Models\Dispositivo;
use App\Models\SyncRechazo;
use App\Models\User;
use App\Scopes\TenantScope;
use App\Services\Admin\AdminUsuarioService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Clientes (cuentas de agricultores).
 *
 * PRIVACIDAD: aquí solo hay datos de la cuenta y cifras agregadas (número de campañas
 * y hectáreas). Nunca se consultan transacciones, cosechas ni montos.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $navigationLabel = 'Clientes';

    protected static ?string $slug = 'clientes';

    protected static ?int $navigationSort = 1;

    /** m² de un topo en Majes (mismo valor por defecto que la app). */
    public const M2_POR_TOPO = 3496;

    public static function getEloquentQuery(): Builder
    {
        // Las campañas tienen TenantScope (filtra por el tenant del usuario autenticado,
        // que aquí es el superadmin). Para los totales por cliente se quita a propósito.
        $campanas = fn () => Campana::withoutGlobalScope(TenantScope::class)
            ->whereColumn('campanas.user_id', 'users.id');

        $factorTopo = self::M2_POR_TOPO / 10000;

        return parent::getEloquentQuery()
            ->select('users.*')
            ->selectSub($campanas()->selectRaw('count(*)'), 'campanas_total')
            ->selectSub(
                $campanas()->selectRaw(
                    "coalesce(sum(case when tipo_extension = 'topo' then extension * {$factorTopo} else extension end), 0)"
                ),
                'hectareas_total'
            )
            ->selectSub(
                Dispositivo::selectRaw('max(ultimo_contacto)')->whereColumn('dispositivos.user_id', 'users.id'),
                'ultima_sincronizacion'
            )
            ->selectSub(
                SyncRechazo::selectRaw('count(*)')
                    ->whereColumn('sync_rechazos.user_id', 'users.id')
                    ->where('sync_rechazos.created_at', '>=', now()->subDay()),
                'rechazos_24h'
            );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->description(fn (User $record) => $record->telefono)
                    ->searchable(['name', 'nombre_completo'])
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('plan_suscripcion')
                    ->label('Plan')
                    ->badge()
                    ->color(fn (string $state) => $state === 'premium' ? 'success' : 'gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('fecha_fin_suscripcion')
                    ->label('Vence')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (User $record) => $record->fecha_fin_suscripcion?->isPast() ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('tenant_id')
                    ->label('Tenant')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Alta')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('ultima_sincronizacion')
                    ->label('Última sincronización')
                    ->since()
                    ->dateTimeTooltip('d/m/Y H:i')
                    ->placeholder('Nunca')
                    ->sortable(),
                TextColumn::make('rechazos_24h')
                    ->label('Rechazos 24 h')
                    ->numeric()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'gray')
                    ->sortable(),
                TextColumn::make('campanas_total')
                    ->label('Campañas')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('hectareas_total')
                    ->label('Hectáreas')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),
                IconColumn::make('suspendido_en')
                    ->label('Activo')
                    ->state(fn (User $record) => ! $record->estaSuspendido())
                    ->boolean()
                    ->tooltip(fn (User $record) => $record->estaSuspendido()
                        ? 'Suspendido el ' . $record->suspendido_en->format('d/m/Y H:i') . ': ' . $record->motivo_suspension
                        : null),
                IconColumn::make('es_superadmin')
                    ->label('Superadmin')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('plan_suscripcion')
                    ->label('Plan')
                    ->options(['gratuito' => 'Gratuito', 'premium' => 'Premium']),
                TernaryFilter::make('suspendido')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Suspendidos')
                    ->falseLabel('Activos')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('suspendido_en'),
                        false: fn (Builder $query) => $query->whereNull('suspendido_en'),
                    ),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    self::accionCambiarPlan(),
                    self::accionSuspender(),
                    self::accionReactivar(),
                ]),
            ]);
    }

    public static function accionSuspender(): Action
    {
        return Action::make('suspender')
            ->label('Suspender')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (User $record) => ! $record->estaSuspendido() && ! $record->is(Auth::user()))
            ->modalHeading('Suspender cuenta')
            ->modalDescription('El usuario no podrá iniciar sesión ni sincronizar hasta que lo reactives.')
            ->form([
                Textarea::make('motivo')->label('Motivo')->required()->maxLength(500),
            ])
            ->action(function (User $record, array $data) {
                app(AdminUsuarioService::class)->suspender(Auth::user(), $record, $data['motivo']);
                Notification::make()->title('Cuenta suspendida')->success()->send();
            });
    }

    public static function accionReactivar(): Action
    {
        return Action::make('reactivar')
            ->label('Reactivar')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (User $record) => $record->estaSuspendido())
            ->modalHeading('Reactivar cuenta')
            ->form([
                Textarea::make('motivo')->label('Motivo')->maxLength(500),
            ])
            ->action(function (User $record, array $data) {
                app(AdminUsuarioService::class)->reactivar(Auth::user(), $record, $data['motivo'] ?? null);
                Notification::make()->title('Cuenta reactivada')->success()->send();
            });
    }

    public static function accionCambiarPlan(): Action
    {
        return Action::make('cambiarPlan')
            ->label('Cambiar plan')
            ->icon('heroicon-o-credit-card')
            ->modalHeading('Cambiar plan')
            ->fillForm(fn (User $record) => [
                'plan' => $record->plan_suscripcion,
                'fecha_fin_suscripcion' => $record->fecha_fin_suscripcion?->toDateString(),
            ])
            ->form([
                Select::make('plan')
                    ->label('Plan')
                    ->options(['gratuito' => 'Gratuito', 'premium' => 'Premium'])
                    ->required()
                    ->live(),
                DatePicker::make('fecha_fin_suscripcion')
                    ->label('Vence el')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->minDate(now()->startOfDay())
                    ->visible(fn (Get $get) => $get('plan') === 'premium')
                    ->required(fn (Get $get) => $get('plan') === 'premium'),
                Textarea::make('motivo')->label('Motivo')->maxLength(500),
            ])
            ->action(function (User $record, array $data) {
                app(AdminUsuarioService::class)->cambiarPlan(
                    Auth::user(),
                    $record,
                    $data['plan'],
                    $data['fecha_fin_suscripcion'] ?? null,
                    $data['motivo'] ?? null,
                );
                Notification::make()->title('Plan actualizado')->success()->send();
            });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
        ];
    }
}
