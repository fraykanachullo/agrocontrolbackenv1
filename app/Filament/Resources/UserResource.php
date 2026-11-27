<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Filament\Support\Metricas;
use App\Models\Campana;
use App\Models\Dispositivo;
use App\Models\SyncRechazo;
use App\Models\User;
use App\Scopes\TenantScope;
use App\Services\Admin\AdminUsuarioService;
use Filament\Actions\Action as PageAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    protected static ?string $activeNavigationIcon = 'heroicon-s-users';

    protected static ?string $navigationGroup = 'Negocio';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $navigationLabel = 'Clientes';

    protected static ?string $slug = 'clientes';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        // Las campañas tienen TenantScope (filtra por el tenant del usuario autenticado,
        // que aquí es el superadmin). Para los totales por cliente se quita a propósito.
        $campanas = fn () => Campana::withoutGlobalScope(TenantScope::class)
            ->whereColumn('campanas.user_id', 'users.id');

        return parent::getEloquentQuery()
            ->select('users.*')
            ->selectSub($campanas()->selectRaw('count(*)'), 'campanas_total')
            ->selectSub($campanas()->selectRaw(Metricas::expresionHectareas()), 'hectareas_total')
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

    // ---------- Búsqueda global (Ctrl + K) ----------

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'nombre_completo', 'email', 'telefono'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Correo' => $record->email,
            'Plan' => ucfirst($record->plan_suscripcion),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    // ---------- Estado de la cuenta ----------

    public static function estado(User $user): string
    {
        return match (true) {
            $user->estaSuspendido() => 'Suspendido',
            $user->plan_suscripcion === 'premium' && $user->fecha_fin_suscripcion?->isPast() => 'Plan vencido',
            default => 'Activo',
        };
    }

    public static function colorEstado(string $estado): string
    {
        return match ($estado) {
            'Suspendido' => 'danger',
            'Plan vencido' => 'warning',
            default => 'success',
        };
    }

    /** Verde < 24 h, ámbar < 7 días, rojo más de 7 días. */
    public static function colorSincronizacion($fecha): string
    {
        if (! $fecha) {
            return 'gray';
        }

        $horas = now()->diffInHours($fecha, true);

        return match (true) {
            $horas < 24 => 'success',
            $horas < 24 * 7 => 'warning',
            default => 'danger',
        };
    }

    // ---------- Listado ----------

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->persistFiltersInSession()
            ->searchPlaceholder('Buscar cliente…')
            ->recordUrl(fn (User $record) => static::getUrl('view', ['record' => $record]))
            ->emptyStateIcon('heroicon-o-user-group')
            ->emptyStateHeading('No hay clientes que coincidan')
            ->emptyStateDescription('Prueba con otra búsqueda o quita los filtros.')
            ->columns([
                TextColumn::make('name')
                    ->label('Cliente')
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (User $record) => $record->email)
                    ->searchable(['name', 'nombre_completo', 'email'])
                    ->sortable(),
                TextColumn::make('plan_suscripcion')
                    ->label('Plan')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->icon(fn (string $state) => $state === 'premium' ? 'heroicon-m-sparkles' : null)
                    ->color(fn (string $state) => $state === 'premium' ? 'warning' : 'gray')
                    ->description(fn (User $record) => $record->fecha_fin_suscripcion
                        ? 'Vence ' . $record->fecha_fin_suscripcion->copy()->timezone(Metricas::ZONA)->format('d/m/Y')
                        : null)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->state(fn (User $record) => static::estado($record))
                    ->badge()
                    ->color(fn (string $state) => static::colorEstado($state))
                    ->tooltip(fn (User $record) => $record->estaSuspendido()
                        ? 'Desde el ' . $record->suspendido_en->copy()->timezone(Metricas::ZONA)->format('d/m/Y H:i') . ' · ' . $record->motivo_suspension
                        : null),
                TextColumn::make('ultima_sincronizacion')
                    ->label('Última sincronización')
                    ->since()
                    ->dateTimeTooltip('d/m/Y H:i')
                    ->placeholder('Nunca')
                    ->icon('heroicon-m-arrow-path')
                    ->iconColor(fn (User $record) => static::colorSincronizacion($record->ultima_sincronizacion))
                    ->sortable(),
                TextColumn::make('rechazos_24h')
                    ->label('Rechazos')
                    ->tooltip('Registros rechazados en las últimas 24 h')
                    ->numeric()
                    ->alignCenter()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'gray')
                    ->sortable(),
                TextColumn::make('hectareas_total')
                    ->label('Superficie')
                    ->numeric(decimalPlaces: 2)
                    ->suffix(' ha')
                    ->description(fn (User $record) => (int) $record->campanas_total === 1
                        ? '1 campaña'
                        : (int) $record->campanas_total . ' campañas')
                    ->sortable(),
                TextColumn::make('campanas_total')
                    ->label('Campañas')
                    ->numeric()
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tenant_id')
                    ->label('Tenant')
                    ->prefix('#')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Alta')
                    ->date('d/m/Y')
                    ->sortable(),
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
                TernaryFilter::make('es_superadmin')
                    ->label('Superadmins')
                    ->placeholder('Incluir')
                    ->trueLabel('Solo superadmins')
                    ->falseLabel('Ocultar superadmins'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->iconButton()->tooltip('Ver ficha'),
                Tables\Actions\ActionGroup::make([
                    PagoResource::accionRegistrarPago(),
                    static::accionCambiarPlan(),
                    static::accionSuspender(),
                    static::accionReactivar(),
                ])->tooltip('Acciones'),
            ]);
    }

    // ---------- Ficha ----------

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Section::make('Cuenta')
                    ->icon('heroicon-o-identification')
                    ->columnSpan(['lg' => 2])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextEntry::make('nombre_completo')->label('Nombre completo')
                            ->default(fn (User $record) => $record->name)->weight(FontWeight::SemiBold),
                        TextEntry::make('email')->label('Correo')->copyable()->icon('heroicon-m-envelope'),
                        TextEntry::make('telefono')->label('Teléfono')->placeholder('—')->copyable()->icon('heroicon-m-phone'),
                        TextEntry::make('rol')->label('Rol')->formatStateUsing(fn (?string $state) => ucfirst((string) $state)),
                        TextEntry::make('tenant_id')->label('Tenant')->prefix('#'),
                        TextEntry::make('created_at')->label('Cliente desde')->date('d/m/Y')
                            ->helperText(fn (User $record) => $record->created_at?->copy()->locale('es')->diffForHumans()),
                    ]),
                Section::make('Estado')
                    ->icon('heroicon-o-shield-check')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('estado')
                            ->label('Cuenta')
                            ->state(fn (User $record) => static::estado($record))
                            ->badge()
                            ->size(TextEntry\TextEntrySize::Large)
                            ->color(fn (string $state) => static::colorEstado($state)),
                        TextEntry::make('suspendido_en')->label('Suspendida desde')->dateTime('d/m/Y H:i')
                            ->visible(fn (User $record) => $record->estaSuspendido()),
                        TextEntry::make('motivo_suspension')->label('Motivo')
                            ->visible(fn (User $record) => $record->estaSuspendido()),
                        TextEntry::make('es_superadmin')->label('Superadministrador')
                            ->formatStateUsing(fn (bool $state) => $state ? 'Sí' : 'No')
                            ->visible(fn (User $record) => $record->es_superadmin),
                    ]),
            ]),
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Section::make('Suscripción')
                    ->icon('heroicon-o-credit-card')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('plan_suscripcion')->label('Plan')->badge()
                            ->formatStateUsing(fn (string $state) => ucfirst($state))
                            ->icon(fn (string $state) => $state === 'premium' ? 'heroicon-m-sparkles' : null)
                            ->color(fn (string $state) => $state === 'premium' ? 'warning' : 'gray'),
                        TextEntry::make('fecha_inicio_suscripcion')->label('Inicio')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('fecha_fin_suscripcion')->label('Vence')->date('d/m/Y')->placeholder('Sin vencimiento')
                            ->color(fn (User $record) => $record->fecha_fin_suscripcion?->isPast() ? 'danger' : null)
                            ->helperText(fn (User $record) => $record->fecha_fin_suscripcion
                                ? ucfirst($record->fecha_fin_suscripcion->copy()->locale('es')->diffForHumans())
                                : null),
                    ]),
                Section::make('Uso de la app')
                    ->description('Solo cifras agregadas: sin montos.')
                    ->icon('heroicon-o-chart-bar')
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('campanas_total')->label('Campañas')->numeric()->extraAttributes(['class' => 'ac-cifra']),
                        TextEntry::make('hectareas_total')->label('Hectáreas')->numeric(decimalPlaces: 2)->suffix(' ha')
                            ->extraAttributes(['class' => 'ac-cifra']),
                    ]),
                Section::make('Sincronización')
                    ->icon('heroicon-o-arrow-path')
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('ultima_sincronizacion')->label('Última')->since()->placeholder('Nunca')
                            ->dateTimeTooltip('d/m/Y H:i')
                            ->color(fn (User $record) => static::colorSincronizacion($record->ultima_sincronizacion)),
                        TextEntry::make('rechazos_24h')->label('Rechazos 24 h')->numeric()->badge()
                            ->color(fn ($state) => $state > 0 ? 'danger' : 'success'),
                    ]),
            ]),
        ]);
    }

    // ---------- Acciones (se usan en el listado y en la ficha) ----------

    /** @param class-string<TableAction|PageAction> $clase */
    public static function accionSuspender(string $clase = TableAction::class): TableAction | PageAction
    {
        return $clase::make('suspender')
            ->label('Suspender')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (User $record) => ! $record->estaSuspendido() && ! $record->is(Auth::user()))
            ->modalIcon('heroicon-o-no-symbol')
            ->modalHeading(fn (User $record) => "Suspender a {$record->name}")
            ->modalDescription('No podrá iniciar sesión ni sincronizar hasta que lo reactives. Sus datos se conservan.')
            ->modalSubmitActionLabel('Suspender cuenta')
            ->form([
                Textarea::make('motivo')
                    ->label('Motivo')
                    ->placeholder('Ej.: falta de pago, uso indebido…')
                    ->helperText('Queda en el registro de auditoría.')
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (User $record, array $data) {
                app(AdminUsuarioService::class)->suspender(Auth::user(), $record, $data['motivo']);
                Notification::make()->title('Cuenta suspendida')->body("{$record->name} ya no puede usar la app.")->danger()->send();
            });
    }

    /** @param class-string<TableAction|PageAction> $clase */
    public static function accionReactivar(string $clase = TableAction::class): TableAction | PageAction
    {
        return $clase::make('reactivar')
            ->label('Reactivar')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (User $record) => $record->estaSuspendido())
            ->modalIcon('heroicon-o-check-circle')
            ->modalHeading(fn (User $record) => "Reactivar a {$record->name}")
            ->modalDescription('Podrá volver a iniciar sesión y sincronizar de inmediato.')
            ->modalSubmitActionLabel('Reactivar cuenta')
            ->form([
                Textarea::make('motivo')->label('Motivo')->placeholder('Opcional')->maxLength(500)->rows(2),
            ])
            ->action(function (User $record, array $data) {
                app(AdminUsuarioService::class)->reactivar(Auth::user(), $record, $data['motivo'] ?? null);
                Notification::make()->title('Cuenta reactivada')->success()->send();
            });
    }

    /** @param class-string<TableAction|PageAction> $clase */
    public static function accionCambiarPlan(string $clase = TableAction::class): TableAction | PageAction
    {
        return $clase::make('cambiarPlan')
            ->label('Cambiar plan')
            ->icon('heroicon-o-sparkles')
            ->color('warning')
            ->modalIcon('heroicon-o-sparkles')
            ->modalHeading(fn (User $record) => "Plan de {$record->name}")
            ->modalDescription('Úsalo para activar premium tras un pago manual (Yape, transferencia…).')
            ->modalSubmitActionLabel('Guardar plan')
            ->modalWidth('lg')
            ->fillForm(fn (User $record) => [
                'plan' => $record->plan_suscripcion,
                'fecha_fin_suscripcion' => $record->fecha_fin_suscripcion?->toDateString(),
            ])
            ->form([
                ToggleButtons::make('plan')
                    ->label('Plan')
                    ->options(['gratuito' => 'Gratuito', 'premium' => 'Premium'])
                    ->icons(['gratuito' => 'heroicon-o-user', 'premium' => 'heroicon-o-sparkles'])
                    ->colors(['gratuito' => 'gray', 'premium' => 'warning'])
                    ->inline()
                    ->required()
                    ->live(),
                DatePicker::make('fecha_fin_suscripcion')
                    ->label('Vence el')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->closeOnDateSelection()
                    ->minDate(now()->startOfDay())
                    ->suffixIcon('heroicon-m-calendar')
                    ->visible(fn (Get $get) => $get('plan') === 'premium')
                    ->required(fn (Get $get) => $get('plan') === 'premium'),
                Textarea::make('motivo')
                    ->label('Motivo o referencia del pago')
                    ->placeholder('Ej.: Yape 25/11, operación 123456')
                    ->maxLength(500)
                    ->rows(2),
            ])
            ->action(function (User $record, array $data) {
                app(AdminUsuarioService::class)->cambiarPlan(
                    Auth::user(),
                    $record,
                    $data['plan'],
                    $data['fecha_fin_suscripcion'] ?? null,
                    $data['motivo'] ?? null,
                );
                Notification::make()->title('Plan actualizado')->body("{$record->name} ahora tiene plan {$data['plan']}.")->success()->send();
            });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\PagosRelationManager::class,
            RelationManagers\DispositivosRelationManager::class,
            RelationManagers\AuditoriaRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'view' => Pages\ViewUser::route('/{record}'),
        ];
    }
}
