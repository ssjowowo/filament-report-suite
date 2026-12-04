<?php

namespace Ssjowowo\FilamentReportSuite\SystemReports;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\Report;

/**
 * The code-defined reports of each panel, and their records in the reports table.
 */
class SystemReportRegistry
{
    /**
     * Panels whose system reports have been synced in this request.
     *
     * @var array<string, true>
     */
    protected array $synced = [];

    /**
     * @return array<string, SystemReport>
     */
    public function all(string $panel): array
    {
        $filamentPanel = Filament::getPanels()[$panel] ?? null;

        if ($filamentPanel === null || ! $filamentPanel->hasPlugin('filament-report-suite')) {
            return [];
        }

        /** @var FilamentReportSuitePlugin $plugin */
        $plugin = $filamentPanel->getPlugin('filament-report-suite');
        $reports = [];

        foreach ($plugin->getSystemReports() as $report) {
            $report = is_string($report) ? app($report) : $report;
            $reports[$report->key()] = $report;
        }

        return $reports;
    }

    public function find(string $panel, string $key): ?SystemReport
    {
        return $this->all($panel)[$key] ?? null;
    }

    /**
     * Keys of the panel's system reports the user may view.
     *
     * @return list<string>
     */
    public function visibleKeys(string $panel, ?Model $user): array
    {
        if ($user === null) {
            return [];
        }

        return array_values(array_map(
            fn (SystemReport $report): string => $report->key(),
            array_filter($this->all($panel), fn (SystemReport $report): bool => $report->canView($user)),
        ));
    }

    /**
     * Creates, updates and removes the panel's system report records to match the code, once per request.
     */
    public function sync(string $panel, bool $force = false): void
    {
        if (isset($this->synced[$panel]) && ! $force) {
            return;
        }

        $this->synced[$panel] = true;
        $reports = $this->all($panel);

        foreach ($reports as $key => $systemReport) {
            $definition = $systemReport->definition();

            $report = Report::query()->where('panel', $panel)->where('system_key', $key)->first() ?? new Report;
            $report->forceFill([
                'panel' => $panel,
                'system_key' => $key,
                'name' => $systemReport->name(),
                'description' => $systemReport->description(),
                'source' => (string) ($definition['source'] ?? ''),
                'definition' => $definition,
                'owner_type' => null,
                'owner_id' => null,
                'is_global' => false,
            ]);

            if ($report->isDirty()) {
                $report->save();
            }
        }

        Report::query()
            ->where('panel', $panel)
            ->whereNotNull('system_key')
            ->whereNotIn('system_key', array_keys($reports))
            ->each(fn (Report $report) => $report->delete());
    }

    public function flush(): void
    {
        $this->synced = [];
    }
}
