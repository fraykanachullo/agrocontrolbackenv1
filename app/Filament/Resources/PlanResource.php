<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PlanResource\Pages;
use App\Models\Plan;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Planes que AgroControl vende: precio y duración se cambian aquí, sin tocar código. */
class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $activeNavigationIcon = 'heroicon-s-rectangle-stack';

    protected static ?string $navigationGroup = 'Negocio';

    protected static ?string $modelLabel = 'plan';

    protected static ?string $pluralModelLabel = 'planes';

    protected static ?string $navigationLabel = 'Planes';

    protected static ?string $slug = 'planes';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Plan')
                ->description('Lo que ve tu equipo al registrar un pago.')
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->placeholder('Ej.: Premium mensual')
                        ->required()
                        ->maxLength(80)
                        ->unique(ignoreRecord: true),
                    Select::make('nivel')
                        ->label('Nivel en la app')
                        ->options(Plan::NIVELES)
                        ->default('premium')
                        ->required()
                        ->helperText('Qué funciones desbloquea en la app.'),
                    TextInput::make('precio')
                        ->label('Precio')
                        ->prefix('S/')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.10)
                        ->required(),
                    TextInput::make('duracion_dias')
                        ->label('Duración')
                        ->suffix('días')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(1095)
                        ->required()
                        ->helperText('30 = mensual · 365 = anual'),
                    Textarea::make('descripcion')
                        ->label('Descripción')
                        ->maxLength(300)
                        ->rows(2)
                        ->columnSpanFull(),
                    TextInput::make('orden')
                        ->label('Orden en las listas')
                        ->integer()
                        ->default(0),
                    Toggle::make('activo')
                        ->label('Disponible para vender')
                        ->default(true)
                        ->inline(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['pagos as pagos_confirmados' => fn (Builder $query) => $query->where('estado', 'confirmado')])
                ->withSum(['pagos as ingresos' => fn (Builder $query) => $query->where('estado', 'confirmado')], 'monto'))
            ->defaultSort('orden')
            ->reorderable('orden')
            ->emptyStateIcon('heroicon-o-rectangle-stack')
            ->emptyStateHeading('Aún no hay planes')
            ->emptyStateDescription('Crea tu primer plan (por ejemplo, "Premium mensual") para empezar a registrar pagos.')
            ->columns([
                TextColumn::make('nombre')->label('Plan')->weight(FontWeight::SemiBold)
                    ->description(fn (Plan $record) => $record->descripcion)->wrap(),
                TextColumn::make('precio')->label('Precio')->money('PEN', locale: 'es_PE')->sortable(),
                TextColumn::make('duracion_dias')->label('Duración')->suffix(' días')->sortable()
                    ->description(fn (Plan $record) => 'S/ ' . number_format((float) $record->precio / max(1, $record->duracion_dias) * 30, 2) . ' al mes'),
                TextColumn::make('nivel')->label('Nivel')->badge()
                    ->formatStateUsing(fn (string $state) => Plan::NIVELES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'premium' ? 'warning' : 'gray'),
                TextColumn::make('pagos_confirmados')->label('Ventas')->numeric()->alignCenter(),
                TextColumn::make('ingresos')->label('Ingresos')->money('PEN', locale: 'es_PE')->placeholder('S/ 0.00'),
                ToggleColumn::make('activo')->label('A la venta'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton(),
                Tables\Actions\DeleteAction::make()->iconButton()
                    ->visible(fn (Plan $record) => ! $record->pagos()->exists())
                    ->tooltip('Solo se pueden borrar planes sin pagos; si ya tiene ventas, desactívalo.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlanes::route('/'),
            'create' => Pages\CreatePlan::route('/crear'),
            'edit' => Pages\EditPlan::route('/{record}/editar'),
        ];
    }
}
