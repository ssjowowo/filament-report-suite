<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportType;
use Ssjowowo\FilamentReportSuite\Exports\ExportFormat;
use Ssjowowo\FilamentReportSuite\Exports\ReportExporter;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ReplicateReportAction;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Tables\ReportResultColumns;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportChart;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Query\CompiledReport;
use Ssjowowo\FilamentReportSuite\Query\PivotResult;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Ssjowowo\FilamentReportSuite\Query\ReportRow;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Runs a saved report: asks for its parameters, then shows its chart and results.
 *
 * @property Report $record
 * @property-read Schema $parametersForm
 */
class RunReport extends ViewRecord implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = ReportResource::class;

    /**
     * The parameter values being edited.
     *
     * @var array<string, mixed>
     */
    public array $parameterValues = [];

    /**
     * The parameter values the results are shown for.
     *
     * @var array<string, mixed>
     */
    public array $appliedParameters = [];

    protected ReportResult|false|null $result = null;

    protected ?string $compileError = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $defaults = ParameterFields::defaults($this->definition());

        $this->parametersForm->fill($defaults);
        $this->appliedParameters = $defaults;
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->displayName();
    }

    public function getSubheading(): ?string
    {
        return $this->record->displayDescription();
    }

    public function getBreadcrumb(): string
    {
        return __('filament-report-suite::reports.actions.run');
    }

    /**
     * The page shows the report's results rather than a form or infolist of the report itself.
     */
    public function form(Schema $schema): Schema
    {
        return $schema;
    }

    protected function fillForm(): void {}

    public function parametersForm(Schema $schema): Schema
    {
        return $schema
            ->components(ParameterFields::make($this->definition()))
            ->columns(3)
            ->statePath('parameterValues');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('filament-report-suite::reports.run.parameters_heading'))
                ->schema([
                    EmbeddedSchema::make('parametersForm'),
                    Actions::make([
                        Action::make('applyParameters')
                            ->label(__('filament-report-suite::reports.actions.apply'))
                            ->action(fn () => $this->applyParameters()),
                    ]),
                ])
                ->compact()
                ->visible(fn (): bool => $this->definition()->parameters() !== []),
            Callout::make(__('filament-report-suite::reports.run.invalid_heading'))
                ->description(fn (): ?string => $this->compileError)
                ->danger()
                ->visible(fn (): bool => $this->result() === null),
            EmbeddedTable::make()
                ->visible(fn (): bool => $this->result() !== null),
        ]);
    }

    public function applyParameters(): void
    {
        $this->appliedParameters = $this->parametersForm->getState();
        $this->result = null;
        $this->compileError = null;

        $this->resetTable();
        $this->dispatch('report-suite-parameters-updated', parameters: $this->appliedParameters);
    }

    protected function getHeaderWidgets(): array
    {
        $definition = $this->definition();

        if ($definition->chart === null || $definition->type === ReportType::Table || $this->result() === null) {
            return [];
        }

        return [
            ReportChart::make(['record' => $this->record, 'parameters' => $this->appliedParameters]),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public function table(Table $table): Table
    {
        $result = $this->result();

        $table = $table
            ->columns($result === null ? [] : ReportResultColumns::make($result))
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(__('filament-report-suite::reports.run.empty_heading'))
            ->emptyStateDescription(__('filament-report-suite::reports.run.empty_description'));

        if ($result instanceof PivotResult) {
            return $table->records(fn (int $page, int $recordsPerPage): LengthAwarePaginator => $this->pivotPage($result, $page, $recordsPerPage));
        }

        return $table
            ->query(fn (): Builder => $result instanceof CompiledReport ? $result->query() : $this->emptyQuery())
            ->defaultSort(fn (Builder $query): Builder => $result instanceof CompiledReport ? $result->applySorts($query) : $query);
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(array_map($this->exportAction(...), app(ReportExporter::class)->availableFormats()))
                ->label(__('filament-report-suite::reports.actions.export'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button()
                ->visible(fn (): bool => $this->result() !== null),
            ActionGroup::make([
                ShareAction::make(),
                Action::make('schedule')
                    ->label(__('filament-report-suite::reports.schedules.schedule_report'))
                    ->icon(Heroicon::OutlinedClock)
                    ->url(fn (): string => ScheduleResource::getUrl('create', ['report' => $this->record->getKey()]))
                    ->visible(fn (): bool => FilamentReportSuitePlugin::get()->hasSchedules() && Gate::allows('create', ReportSchedule::class)),
                ReplicateReportAction::make(),
            ])
                ->color('gray')
                ->button()
                ->label(__('filament-report-suite::reports.actions.more')),
            EditAction::make(),
        ];
    }

    protected function exportAction(ExportFormat $format): Action
    {
        return Action::make("export_{$format->value}")
            ->label($format->getLabel())
            ->action(function () use ($format): StreamedResponse|BinaryFileResponse|null {
                $result = $this->result();

                return $result === null
                    ? null
                    : app(ReportExporter::class)->download($result, $format, $this->record->displayName(), $this->record->displayDescription());
            });
    }

    public function definition(): ReportDefinition
    {
        return $this->record->reportDefinition();
    }

    public function result(): ?ReportResult
    {
        if ($this->result !== null) {
            return $this->result ?: null;
        }

        try {
            return $this->result = app(ReportCompiler::class)->compile($this->definition(), parameters: $this->appliedParameters);
        } catch (InvalidReportDefinition $exception) {
            $this->compileError = $exception->getMessage();
            $this->result = false;

            return null;
        }
    }

    /**
     * A page of a pivot's rows, with the totals as the last row.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    protected function pivotPage(PivotResult $result, int $page, int $recordsPerPage): LengthAwarePaginator
    {
        $rows = $result->allRows();
        $totals = $result->totals();

        if ($totals !== null) {
            $columns = $result->columns();
            $totalsRow = [...array_fill_keys(array_map(fn (ResultColumn $column): string => $column->alias, $columns), null), ...$totals];
            $totalsRow[ReportRow::KEY] = 'total';

            if ($columns !== [] && $totalsRow[$columns[0]->alias] === null) {
                $totalsRow[$columns[0]->alias] = __('filament-report-suite::reports.values.total');
            }

            $rows[] = $totalsRow;
        }

        $keyed = collect($rows)->keyBy(ReportRow::KEY);

        return new LengthAwarePaginator($keyed->forPage($page, $recordsPerPage), $keyed->count(), $recordsPerPage, $page);
    }

    /**
     * @return Builder<ReportRow>
     */
    protected function emptyQuery(): Builder
    {
        return ReportRow::query()->fromSub(DB::query()->selectRaw('null as '.ReportRow::KEY)->whereRaw('1 = 0'), ReportRow::TABLE);
    }
}
