<?php

use Filament\Facades\Filament;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;

it('is registered on the panel', function (): void {
    expect(Filament::getPanel('admin')->hasPlugin('filament-report-suite'))->toBeTrue()
        ->and(Filament::getPanel('admin')->getPlugin('filament-report-suite'))->toBeInstanceOf(FilamentReportSuitePlugin::class);
});

it('uses the translated default navigation group', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(FilamentReportSuitePlugin::get()->getNavigationGroup())->toBe('Reports');

    app()->setLocale('el');

    expect(FilamentReportSuitePlugin::get()->getNavigationGroup())->toBe('Αναφορές');
});

it('lets the navigation group be overridden, including with a closure', function (): void {
    expect(FilamentReportSuitePlugin::make()->navigationGroup('Analytics')->getNavigationGroup())->toBe('Analytics')
        ->and(FilamentReportSuitePlugin::make()->navigationGroup(fn (): string => 'Insights')->getNavigationGroup())->toBe('Insights');
});

it('merges the default config', function (): void {
    expect(config('filament-report-suite.table_prefix'))->toBe('report_suite_')
        ->and(config('filament-report-suite.discovery.excluded_columns'))->toContain('password', '*token*')
        ->and(config('filament-report-suite.scheduling.allowed_email_domains'))->toBe([]);
});
