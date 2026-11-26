<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Inicio;
use App\Http\Middleware\IdiomaPanelAdmin;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /** Hora de Perú para todo lo que se muestra en el panel (la BD guarda UTC). */
    public const ZONA_HORARIA = 'America/Lima';

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('AgroControl')
            ->brandLogo(fn () => view('filament.admin.marca'))
            ->darkModeBrandLogo(fn () => view('filament.admin.marca'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('img/agrocontrol-icono.svg'))
            ->defaultThemeMode(ThemeMode::Dark)
            ->font('Plus Jakarta Sans')
            ->colors(self::colores())
            ->maxContentWidth(MaxWidth::Full)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('17rem')
            ->spa()
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->navigationGroups([
                NavigationGroup::make('Negocio'),
                NavigationGroup::make('Salud técnica'),
                NavigationGroup::make('Seguridad'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Inicio::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin.estilos'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.admin.aviso-privacidad'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => Blade::render(
                '<p class="ac-login-sub">Panel de superadministración. Solo personal autorizado.</p>'
            ))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                IdiomaPanelAdmin::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    public function boot(): void
    {
        // Números al estilo peruano (12,345.50), igual que la app.
        Table::$defaultNumberLocale = 'es_PE';
        Infolist::$defaultNumberLocale = 'es_PE';

        TextColumn::configureUsing(fn (TextColumn $column) => $column->timezone(self::ZONA_HORARIA));
        TextEntry::configureUsing(fn (TextEntry $entry) => $entry->timezone(self::ZONA_HORARIA));

        Table::configureUsing(fn (Table $table) => $table
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->striped());
    }

    /** Paleta de la app móvil: menta, ámbar y grises verdosos “noche de Majes”. */
    public static function colores(): array
    {
        return [
            'primary' => [
                50 => '236, 253, 247',
                100 => '209, 250, 236',
                200 => '167, 243, 218',
                300 => '110, 235, 198',
                400 => '32, 227, 178',
                500 => '18, 180, 141',
                600 => '11, 143, 112',
                700 => '11, 114, 91',
                800 => '12, 90, 73',
                900 => '11, 74, 61',
                950 => '4, 42, 35',
            ],
            'gray' => [
                50 => '242, 245, 243',
                100 => '227, 234, 230',
                200 => '199, 211, 204',
                300 => '163, 184, 174',
                400 => '116, 136, 126',
                500 => '86, 105, 95',
                600 => '58, 77, 67',
                700 => '36, 57, 47',
                800 => '25, 46, 37',
                900 => '13, 31, 23',
                950 => '3, 14, 9',
            ],
            'warning' => Color::Amber,
            'danger' => Color::Rose,
            'success' => Color::Emerald,
            'info' => Color::Sky,
        ];
    }
}
