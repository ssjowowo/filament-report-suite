<?php

namespace Ssjowowo\FilamentReportSuite;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Ssjowowo\FilamentReportSuite\Commands\PruneScheduleRunsCommand;
use Ssjowowo\FilamentReportSuite\Commands\RunDueSchedulesCommand;
use Ssjowowo\FilamentReportSuite\Filament\Support\VisibleReports;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Policies\DashboardPolicy;
use Ssjowowo\FilamentReportSuite\Policies\ReportPolicy;
use Ssjowowo\FilamentReportSuite\Policies\SchedulePolicy;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReportRegistry;

class FilamentReportSuiteServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-report-suite';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews()
            ->hasMigrations(['create_report_suite_reports_table', 'create_report_suite_sharing_tables', 'create_report_suite_schedules_tables'])
            ->hasCommands([RunDueSchedulesCommand::class, PruneScheduleRunsCommand::class]);
    }

    public function packageRegistered(): void
    {
        $this->app->scoped(SourceRegistry::class);
        $this->app->scoped(ShareRecipients::class);
        $this->app->scoped(SystemReportRegistry::class);
        $this->app->scoped(VisibleReports::class);
    }

    public function packageBooted(): void
    {
        Gate::policy(Report::class, config('filament-report-suite.policies.report') ?? ReportPolicy::class);
        Gate::policy(Dashboard::class, config('filament-report-suite.policies.dashboard') ?? DashboardPolicy::class);
        Gate::policy(ReportSchedule::class, config('filament-report-suite.policies.schedule') ?? SchedulePolicy::class);

        if (config('filament-report-suite.scheduling.register_tasks', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->command(RunDueSchedulesCommand::class)->everyMinute()->withoutOverlapping()->runInBackground();
                $schedule->command(PruneScheduleRunsCommand::class)->daily();
            });
        }
    }
}
