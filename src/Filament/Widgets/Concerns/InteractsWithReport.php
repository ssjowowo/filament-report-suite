<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Widgets\Concerns;

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;

/**
 * A widget showing a report, run with the viewing user's access. Shows nothing if they can't view the report.
 */
trait InteractsWithReport
{
    #[Locked]
    public ?Report $record = null;

    /**
     * Values of the report's parameters.
     *
     * @var array<string, mixed>
     */
    public array $parameters = [];

    #[Locked]
    public bool $fullWidth = true;

    /**
     * A heading to show instead of the report's name.
     */
    #[Locked]
    public ?string $title = null;

    protected ReportResult|false|null $reportResult = null;

    protected ?string $reportError = null;

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[On('report-suite-parameters-updated')]
    public function updateParameters(array $parameters): void
    {
        $this->parameters = $parameters;
        $this->reportResult = null;
        $this->reportError = null;

        $this->parametersUpdated();
    }

    protected function parametersUpdated(): void {}

    /**
     * @return int|string|array<string, int|null>
     */
    public function getColumnSpan(): int|string|array
    {
        return $this->fullWidth ? 'full' : 1;
    }

    protected function canViewReport(): bool
    {
        return $this->record !== null && Gate::allows('view', $this->record);
    }

    protected function reportResult(): ?ReportResult
    {
        if ($this->reportResult !== null) {
            return $this->reportResult ?: null;
        }

        if (! $this->canViewReport()) {
            $this->reportError = __('filament-report-suite::reports.dashboards.unavailable');
            $this->reportResult = false;

            return null;
        }

        try {
            return $this->reportResult = app(ReportCompiler::class)->compile($this->record->reportDefinition(), parameters: $this->parameters);
        } catch (InvalidReportDefinition $exception) {
            $this->reportError = $exception->getMessage();
            $this->reportResult = false;

            return null;
        }
    }

    protected function reportTitle(): ?string
    {
        if (filled($this->title)) {
            return $this->title;
        }

        return $this->canViewReport() ? $this->record?->displayName() : null;
    }

    protected function reportUrl(): ?string
    {
        return $this->canViewReport() && $this->record !== null ? ReportResource::getUrl('run', ['record' => $this->record]) : null;
    }
}
