<?php

namespace Workbench\App\Providers;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Workbench\App\Filament\Resources\CountryResource;
use Workbench\App\Filament\Resources\CustomerResource;
use Workbench\App\Filament\Resources\OrderResource;
use Workbench\App\Filament\Resources\ProductResource;
use Workbench\App\Models\User;

/**
 * A demo panel with fake sales data, used to try the plugin and take the README screenshots.
 */
class WorkbenchPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();

        config(['auth.providers.users.model' => User::class]);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Acme Sales')
            ->colors(['primary' => Color::Indigo])
            ->resources([
                CountryResource::class,
                CustomerResource::class,
                OrderResource::class,
                ProductResource::class,
            ])
            ->plugin(FilamentReportSuitePlugin::make())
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
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
