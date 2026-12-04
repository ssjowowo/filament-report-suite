<?php

namespace Ssjowowo\FilamentReportSuite\Tests;

use Filament\Panel;
use Filament\PanelProvider;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\User;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources\AuthorResource;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources\CountryResource;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources\GhostResource;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources\PostResource;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\SystemReports\AdminOnlyReport;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\SystemReports\PostsByStatus;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->resources([
                AuthorResource::class,
                CountryResource::class,
                GhostResource::class,
                PostResource::class,
            ])
            ->plugin(
                FilamentReportSuitePlugin::make()
                    ->systemReports([PostsByStatus::class, AdminOnlyReport::class])
                    ->globalReportsManagedBy(fn (User $user): bool => (bool) $user->is_admin),
            );
    }
}
