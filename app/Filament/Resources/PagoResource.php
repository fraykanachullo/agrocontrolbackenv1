<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PagoResource\Pages;
use App\Filament\Support\Metricas;
use App\Models\Pago;
use App\Models\Plan;
use App\Models\User;
use App\Services\Admin\SuscripcionService;
use Filament\Actions\Action as PageAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Cobros manuales (Yape, Plin, transferencia…) que activan o renuevan el premium. */
class PagoResource extends Resource
{
    protected static ?string $model = Pago::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $activeNavigationIcon = 'heroicon-s-banknotes';

    protected static ?string $navigationGroup = 'Negocio';

    protected static ?string $modelLabel = 'pago';

    protected static ?string $pluralModelLabel = 'pagos';

    protected static ?string $navigationLabel = 'Pagos e ingresos';

    protected static ?string $slug = 'pagos';

    protected static ?int $navigationSort = 2;

    public static function getBreadcrumb(): string
    {
        return 'Pagos';
    }

    // ---------- Formulario de cobro (se usa en Pagos, en Clientes y en la ficha) ----------

    public static function formulario(bool $elegirCliente): array
    {
        return [
            Select::make('user_id')
                ->label('Cliente')
                ->visible($elegirCliente)
                ->required($elegirCliente)
                ->searchable()
                ->live()
                ->getSearchResultsUsing(fn (string $search) => User::query()
                    ->where('es_superadmin', false)
                    ->where(fn (Builder $query) => $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('nombre_completo', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('telefono', 'like', "%{$search}%"))
                    ->limit(20)
                    ->get()
                    ->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} · {$u->email}"]))
                ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? "{$u->name} · {$u->email}" : null)
                ->placeholder('Busca por nombre, correo o teléfono'),
            Grid::make(2)->schema([
                Select::make('plan_id')
                    ->label('Plan')
                    ->options(fn () => Plan::activos()->get()->mapWithKeys(fn (Plan $p) => [$p->id => $p->etiqueta()]))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state) {
                        if ($plan = Plan::find($state)) {
                            $set('monto', number_format((float) $plan->precio, 2, '.', ''));
                        }
                    })
                    ->helperText(fn () => Plan::activos()->exists() ? null : 'Primero crea un plan en Negocio → Planes.')
                    ->columnSpanFull(),
                TextInput::make('monto')
                    ->label('Monto recibido')
                    ->prefix('S/')
                    ->numeric()
                    ->minValue(0)
                    ->required()
                    ->helperText('Cámbialo si hiciste un descuento.'),
                DatePicker::make('fecha_pago')
                    ->label('Fecha del pago')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->closeOnDateSelection()
                    ->default(now(Metricas::ZONA)->toDateString())
                    ->maxDate(now(Metricas::ZONA)->endOfDay())
                    ->required(),
                ToggleButtons::make('metodo')
                    ->label('Método')
                    ->options(Pago::METODOS)
                    ->default('yape')
                    ->inline()
                    ->required()
                    ->live()
                    ->columnSpanFull(),
                TextInput::make('numero_operacion')
                    ->label('N.º de operación')
                    ->placeholder('Ej.: 12345678')
                    ->maxLength(60)
                    ->required(fn (Get $get) => ! in_array($get('metodo'), ['efectivo', 'otro'], true))
                    ->rules([
                        fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                            if (filled($value) && Pago::where('metodo', $get('metodo'))->where('numero_operacion', trim($value))->exists()) {
                                $fail('Ese número de operación ya está registrado. Revisa que no sea un pago duplicado.');
                            }
                        },
                    ]),
                FileUpload::make('comprobante_path')
                    ->label('Comprobante (captura o PDF)')
                    ->disk('local')
                    ->directory('comprobantes')
                    ->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                    ->maxSize(5120),
                Textarea::make('notas')
                    ->label('Notas')
                    ->placeholder('Opcional')
                    ->maxLength(500)
                    ->rows(2)
                    ->columnSpanFull(),
            ]),
            Placeholder::make('resultado')
                ->hiddenLabel()
                ->content(fn (Get $get, $record) => static::vistaPrevia(
                    $record instanceof User ? $record : User::find($get('user_id')),
                    Plan::find($get('plan_id')),
                )),
        ];
    }

    /** Texto bajo el formulario: hasta cuándo quedará el premium. */
    public static function vistaPrevia(?User $usuario, ?Plan $plan): HtmlString | string
    {
        if (! $usuario || ! $plan) {
            return '';
        }

        $vigente = $usuario->plan_suscripcion === 'premium' && $usuario->fecha_fin_suscripcion?->isFuture();
        $desde = $vigente ? $usuario->fecha_fin_suscripcion->copy() : now();
        $hasta = $desde->copy()->addDays($plan->duracion_dias)->timezone(Metricas::ZONA)->format('d/m/Y');

        $texto = $vigente
            ? "Se suma a su premium actual: quedará vigente hasta el <strong>{$hasta}</strong>."
            : "Activará premium desde hoy hasta el <strong>{$hasta}</strong>.";

        if ($usuario->estaSuspendido()) {
            $texto .= ' Ojo: la cuenta está <strong>suspendida</strong>; reactívala para que pueda usarla.';
        }

        return new HtmlString('<div class="ac-aviso-pago">' . $texto . '</div>');
    }

    /** @param class-string<TableAction|PageAction> $clase */
    public static function accionRegistrarPago(string $clase = TableAction::class, bool $elegirCliente = false): TableAction | PageAction
    {
        return $clase::make('registrarPago')
            ->label('Registrar pago')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn ($record = null) => $elegirCliente || ($record instanceof User && ! $record->es_superadmin))
            ->modalIcon('heroicon-o-banknotes')
            ->modalHeading(fn ($record = null) => $record instanceof User ? "Registrar pago de {$record->name}" : 'Registrar pago')
            ->modalDescription('Activa o renueva el premium y queda en la auditoría.')
            ->modalSubmitActionLabel('Registrar pago')
            ->modalWidth('2xl')
            ->form(static::formulario($elegirCliente))
            ->action(function (array $data, $record, $action) use ($elegirCliente) {
                $usuario = $elegirCliente ? User::findOrFail($data['user_id']) : $record;

                try {
                    $pago = app(SuscripcionService::class)->registrarPago(
                        Auth::user(),
                        $usuario,
                        Plan::findOrFail($data['plan_id']),
                        $data,
                    );
                } catch (ValidationException $e) {
                    Notification::make()->title('No se registró el pago')->body(collect($e->errors())->flatten()->first())->danger()->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('Pago registrado')
                    ->body("{$usuario->name}: premium hasta el " . $pago->periodo_hasta->copy()->timezone(Metricas::ZONA)->format('d/m/Y') . '.')
                    ->success()
                    ->send();
            });
    }

    public static function accionAnular(): TableAction
    {
        return TableAction::make('anular')
            ->label('Anular')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Pago $record) => ! $record->estaAnulado())
            ->modalIcon('heroicon-o-x-circle')
            ->modalHeading('Anular pago')
            ->modalDescription(fn (Pago $record) => 'Se descontarán ' . $record->plan?->duracion_dias . ' días del premium de ' . $record->user?->name . '. El pago queda en el historial como anulado.')
            ->modalSubmitActionLabel('Anular pago')
            ->form([
                Textarea::make('motivo')->label('Motivo')->placeholder('Ej.: registrado por error, reembolso…')->required()->maxLength(500)->rows(2),
            ])
            ->action(function (Pago $record, array $data) {
                app(SuscripcionService::class)->anularPago(Auth::user(), $record, $data['motivo']);
                Notification::make()->title('Pago anulado')->success()->send();
            });
    }

    public static function accionComprobante(): TableAction
    {
        return TableAction::make('comprobante')
            ->label('Comprobante')
            ->icon('heroicon-o-paper-clip')
            ->color('gray')
            ->visible(fn (Pago $record) => filled($record->comprobante_path))
            ->url(fn (Pago $record) => route('admin.comprobante', $record))
            ->openUrlInNewTab();
    }

    // ---------- Listado ----------

    public static function table(Table $table): Table
    {
        return static::configurarTabla($table, conCliente: true);
    }

    public static function configurarTabla(Table $table, bool $conCliente): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'plan', 'registradoPor']))
            ->defaultSort('fecha_pago', 'desc')
            ->emptyStateIcon('heroicon-o-banknotes')
            ->emptyStateHeading('Aún no hay pagos')
            ->emptyStateDescription('Cuando un cliente te pague por Yape, Plin o transferencia, regístralo con “Registrar pago”.')
            ->columns(array_values(array_filter([
                TextColumn::make('fecha_pago')->label('Fecha')->date('d/m/Y')->sortable()
                    ->description(fn (Pago $r) => '#' . $r->id),
                $conCliente ? TextColumn::make('user.name')->label('Cliente')->weight(FontWeight::SemiBold)
                    ->description(fn (Pago $r) => $r->user?->email)
                    ->searchable(['name', 'nombre_completo', 'email'])
                    ->url(fn (Pago $r) => $r->user ? UserResource::getUrl('view', ['record' => $r->user]) : null) : null,
                TextColumn::make('plan.nombre')->label('Plan')
                    ->description(fn (Pago $r) => $r->periodo_desde->copy()->timezone(Metricas::ZONA)->format('d/m/Y') . ' → ' . $r->periodo_hasta->copy()->timezone(Metricas::ZONA)->format('d/m/Y')),
                TextColumn::make('monto')->label('Monto')->money('PEN', locale: 'es_PE')->weight(FontWeight::Bold)->sortable()
                    ->color(fn (Pago $r) => $r->estaAnulado() ? 'gray' : null)
                    ->extraAttributes(fn (Pago $r) => $r->estaAnulado() ? ['class' => 'ac-tachado'] : []),
                TextColumn::make('metodo')->label('Método')->badge()->color('info')
                    ->formatStateUsing(fn (string $state) => Pago::METODOS[$state] ?? $state),
                TextColumn::make('numero_operacion')->label('N.º operación')->placeholder('—')->copyable()->fontFamily('mono')->searchable(),
                TextColumn::make('estado')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => $state === Pago::ANULADO ? 'Anulado' : 'Confirmado')
                    ->color(fn (string $state) => $state === Pago::ANULADO ? 'danger' : 'success')
                    ->tooltip(fn (Pago $r) => $r->estaAnulado() ? 'Motivo: ' . $r->motivo_anulacion : null),
                TextColumn::make('registradoPor.email')->label('Registrado por')->color('gray')->size('sm')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])))
            ->filters([
                SelectFilter::make('estado')->label('Estado')
                    ->options([Pago::CONFIRMADO => 'Confirmados', Pago::ANULADO => 'Anulados']),
                SelectFilter::make('metodo')->label('Método')->options(Pago::METODOS),
                SelectFilter::make('plan_id')->label('Plan')->relationship('plan', 'nombre'),
                Filter::make('este_mes')->label('Solo este mes')
                    ->query(fn (Builder $query) => $query->where('fecha_pago', '>=', Carbon::now(Metricas::ZONA)->startOfMonth()->toDateString())),
            ])
            ->actions([
                static::accionComprobante()->iconButton()->tooltip('Ver comprobante'),
                static::accionAnular()->iconButton()->tooltip('Anular pago'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPagos::route('/'),
        ];
    }
}
