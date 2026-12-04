<?php

namespace Ssjowowo\FilamentReportSuite;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\DashboardResource;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;
use Ssjowowo\FilamentReportSuite\Http\Controllers\DownloadScheduleRunController;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReport;
use UnitEnum;

class FilamentReportSuitePlugin implements Plugin
{
    use EvaluatesClosures;

    protected string|UnitEnum|Closure|null $navigationGroup = null;

    /**
     * @var list<class-string<SystemReport>|SystemReport>|Closure
     */
    protected array|Closure $systemReports = [];

    protected bool|Closure $canManageGlobalReports = false;

    protected bool $hasDashboards = true;

    protected bool $hasSchedules = true;

    public function getId(): string
    {
        return 'filament-report-suite';
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            ReportResource::class,
            ...($this->hasDashboards ? [DashboardResource::class] : []),
            ...($this->hasSchedules ? [ScheduleResource::class] : []),
        ]);

        if ($this->hasSchedules) {
            $panel->authenticatedRoutes(function (): void {
                Route::get('report-suite/runs/{run}/download', DownloadScheduleRunController::class)
                    ->name('report-suite.runs.download');
            });
        }
    }

    public function boot(Panel $panel): void
    {
        //
    }

    /**
     * Set the navigation group that the plugin's pages and resources are listed under.
     */
    public function navigationGroup(string|UnitEnum|Closure|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->evaluate($this->navigationGroup)
            ?? __('filament-report-suite::reports.navigation.group');
    }

    /**
     * Register reports defined in code, which every user who can view them can run, add to dashboards and copy.
     *
     * @param  list<class-string<SystemReport>|SystemReport>|Closure  $reports
     */
    public function systemReports(array|Closure $reports): static
    {
        $this->systemReports = $reports;

        return $this;
    }

    /**
     * @return list<class-string<SystemReport>|SystemReport>
     */
    public function getSystemReports(): array
    {
        return array_values((array) $this->evaluate($this->systemReports));
    }

    /**
     * Decide who may make reports and dashboards visible to everyone on the panel. Nobody can by default.
     *
     * @param  bool|Closure(Model): bool  $condition  Receives the user as `$user`.
     */
    public function globalReportsManagedBy(bool|Closure $condition): static
    {
        $this->canManageGlobalReports = $condition;

        return $this;
    }

    public function canManageGlobalReports(Model $user): bool
    {
        return (bool) $this->evaluate($this->canManageGlobalReports, ['user' => $user], [Model::class => $user, $user::class => $user]);
    }

    public function dashboards(bool $condition = true): static
    {
        $this->hasDashboards = $condition;

        return $this;
    }

    public function hasDashboards(): bool
    {
        return $this->hasDashboards;
    }

    public function schedules(bool $condition = true): static
    {
        $this->hasSchedules = $condition;

        return $this;
    }

    public function hasSchedules(): bool
    {
        return $this->hasSchedules;
    }
}
