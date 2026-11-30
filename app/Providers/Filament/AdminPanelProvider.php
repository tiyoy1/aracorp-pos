<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\RequireOwnerMultiFactor;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('AracorpPOS')
            ->spa()
            // Import/export completion notices
            ->databaseNotifications()
            // Wrap create/save/delete in a DB transaction so an observer exception rolls back everything
            ->databaseTransactions()
            ->homeUrl('/admin/dashboard')
            // ->defaultThemeMode(Filament\Support\Enums\ThemeMode::Light)
            ->darkMode(false)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->profile()
            // Authenticator-app MFA: anyone can enable it from their profile; owners must
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->brandName('AracorpPOS'),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireOwnerMultiFactor::class)
            ->colors([
                'primary' => Color::hex('#F46700'),
                'gray' => Color::hex('#828282'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->navigationGroups([
                NavigationGroup::make('Operations')
                    // ->icon(Heroicon::OutlinedRocketLaunch)
                    ->collapsed(false),

                NavigationGroup::make('Inventory')
                    // ->icon(Heroicon::OutlinedArchiveBox)
                    ->collapsed(false),

                NavigationGroup::make('Sales')
                    // ->icon(Heroicon::OutlinedCurrencyDollar)
                    ->collapsed(false),
            ])
            ->authMiddleware([
                Authenticate::class,
                // \App\Http\Middleware\RedirectCashierHome::class,
            ])
            ->homeUrl('/admin/dashboard');
    }
}
