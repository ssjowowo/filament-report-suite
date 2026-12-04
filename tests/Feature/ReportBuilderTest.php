<?php

use Filament\Actions\Testing\TestAction;
use Ssjowowo\FilamentReportSuite\Exports\Pdf\PdfRenderer;
use Ssjowowo\FilamentReportSuite\Exports\ReportExporter;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\CreateReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportChart;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->user = createUser();
    $this->actingAs($this->user);

    seedBlog();
});

/**
 * @return array<string, mixed>
 */
function summaryDefinition(array $overrides = []): array
{
    return [
        'type' => 'summary',
        'groups' => [['key' => 'status', 'field' => 'status']],
        'aggregates' => [['key' => 'views', 'function' => 'sum', 'field' => 'views', 'label' => 'Total views']],
        'sorts' => [['field' => 'status']],
        'columns' => [],
        ...$overrides,
    ];
}

it('creates a summary report with a calculated field, chart and highlighting', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => 'Views by status', 'source' => 'post', 'type' => 'summary'])
        ->fillForm([
            'calculations' => ['a' => ['key' => 'double', 'label' => 'Double views', 'expression' => '{views} * 2']],
            'groups' => ['b' => ['key' => 'status', 'field' => 'status', 'label' => null]],
            'aggregates' => [
                'c' => ['key' => 'n', 'function' => 'count', 'field' => null, 'label' => null],
                'd' => ['key' => 'double', 'function' => 'sum', 'field' => 'calc:double', 'label' => 'Reach', 'decimals' => '0', 'suffix' => ' pts'],
            ],
            'show_totals' => true,
            'sorts' => ['e' => ['field' => 'double', 'direction' => 'desc']],
            'chart_type' => 'bar',
            'chart_stacked' => false,
            'formatting' => ['f' => ['column' => 'double', 'operator' => 'greater_than', 'value' => '500', 'color' => 'success']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $definition = Report::query()->whereNull('system_key')->sole()->reportDefinition();

    expect($definition->type->value)->toBe('summary')
        ->and($definition->columns)->toBe([])
        ->and($definition->calculations[0]->expression)->toBe('{views} * 2')
        ->and(array_map(fn ($aggregate): string => $aggregate->key, $definition->aggregates))->toBe(['n', 'double'])
        ->and($definition->aggregates[1]->format->suffix)->toBe(' pts')
        ->and($definition->sorts[0]->field)->toBe('double')
        ->and($definition->chart?->type->value)->toBe('bar')
        ->and($definition->formatting[0]->column)->toBe('double');
});

it('creates a pivot report', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => 'Views by author and status', 'source' => 'post', 'type' => 'pivot'])
        ->fillForm([
            'groups' => ['a' => ['key' => 'author', 'field' => 'author.name']],
            'pivot_column' => ['field' => 'published_on', 'bucket' => 'month'],
            'pivot_aggregate' => ['key' => 'views', 'function' => 'sum', 'field' => 'views'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $definition = Report::query()->whereNull('system_key')->sole()->reportDefinition();

    expect($definition->type->value)->toBe('pivot')
        ->and($definition->pivotColumn?->field)->toBe('published_on')
        ->and($definition->pivotColumn?->bucket?->value)->toBe('month')
        ->and($definition->aggregates)->toHaveCount(1)
        ->and($definition->aggregates[0]->field)->toBe('views');
});

it('rejects invalid calculated fields in the report form', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => 'Broken', 'source' => 'post'])
        ->fillForm([
            'calculations' => ['a' => ['key' => 'bad', 'label' => 'Bad', 'expression' => '{title} * 2']],
            'columns' => ['b' => ['field' => 'calc:bad']],
        ])
        ->call('create')
        ->assertHasFormErrors(['calculations.a.expression']);

    expect(Report::query()->whereNull('system_key')->count())->toBe(0);
});

it('saves filters to ask for when the report runs, keeping their keys', function (): void {
    $component = livewire(CreateReport::class)
        ->fillForm(['name' => 'Popular', 'source' => 'post'])
        ->fillForm([
            'columns' => ['a' => ['field' => 'title']],
            'filters' => [
                'b' => ['type' => 'condition', 'data' => ['field' => 'views', 'operator' => 'greater_than', 'value' => '30', 'ask' => true, 'ask_label' => 'Minimum views']],
                'c' => ['type' => 'condition', 'data' => ['field' => 'published_on', 'operator' => 'in_period', 'period' => null, 'ask' => true]],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $report = Report::query()->whereNull('system_key')->sole();
    $parameters = $report->reportDefinition()->parameters();

    expect($parameters)->toHaveCount(2)
        ->and($parameters[0]->label)->toBe('Minimum views')
        ->and($parameters[0]->condition->value)->toBe('30')
        ->and($parameters[1]->condition->value)->toBeNull();

    livewire(EditReport::class, ['record' => $report->getRouteKey()])
        ->fillForm(['name' => 'Popular posts'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(array_map(fn ($parameter): string => $parameter->key, $report->refresh()->reportDefinition()->parameters()))
        ->toBe(array_map(fn ($parameter): string => $parameter->key, $parameters));
});

it('asks for parameters on the run page and applies them', function (): void {
    $report = createReport($this->user, [
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [
            ['field' => 'views', 'operator' => 'greater_than', 'value' => 30, 'parameter' => 'min_views', 'parameter_label' => 'Minimum views'],
        ]],
        'sorts' => [['field' => 'title']],
    ]);

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->loadTable()
        ->assertSee(['Report options', 'Minimum views'])
        ->assertSeeInOrder(['Alpha', 'Epsilon', 'Gamma'])
        ->set('parameterValues.min_views', '60')
        ->call('applyParameters')
        ->assertSet('appliedParameters.min_views', '60')
        ->assertSee(['Alpha', 'Gamma'])
        ->assertDontSee('Epsilon');
});

it('hides the parameters section for reports without parameters', function (): void {
    livewire(RunReport::class, ['record' => createReport($this->user)->getRouteKey()])
        ->assertDontSee('Report options');
});

it('runs summary reports with totals and a chart', function (): void {
    $report = createReport($this->user, summaryDefinition(['chart' => ['type' => 'bar']]));

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->assertSeeLivewire(ReportChart::class)
        ->loadTable()
        ->assertSee(['Total views', 'Draft', 'Published', '70', '400', '470']);
});

it('does not show a chart when the report has none', function (): void {
    livewire(RunReport::class, ['record' => createReport($this->user, summaryDefinition())->getRouteKey()])
        ->assertDontSeeLivewire(ReportChart::class);
});

it('runs pivot reports with a totals row', function (): void {
    $report = createReport($this->user, [
        'type' => 'pivot',
        'columns' => [],
        'groups' => [['field' => 'author.name']],
        'pivot_column' => ['field' => 'status'],
        'aggregates' => [['function' => 'sum', 'field' => 'views']],
        'sorts' => [['field' => 'g0']],
    ]);

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->loadTable()
        ->assertSeeInOrder(['Draft', 'Published', 'Total', 'Alice', 'Bob', 'Carol', 'Total', '70', '400', '470']);
});

it('updates the chart when parameters change', function (): void {
    $report = createReport($this->user, summaryDefinition([
        'chart' => ['type' => 'bar'],
        'filters' => ['conditions' => [
            ['field' => 'views', 'operator' => 'greater_than', 'value' => 0, 'parameter' => 'min_views'],
        ]],
    ]));

    $chartData = fn ($chart): array => (fn (): array => $this->getCachedData())->call($chart->instance());

    $chart = livewire(ReportChart::class, ['record' => $report, 'parameters' => []]);

    expect($chartData($chart)['labels'])->toBe(['Draft', 'Published'])
        ->and($chartData($chart)['datasets'][0]['data'])->toBe([70.0, 400.0]);

    $chart->dispatch('report-suite-parameters-updated', parameters: ['min_views' => 60]);

    expect($chartData($chart)['labels'])->toBe(['Published'])
        ->and($chartData($chart)['datasets'][0]['data'])->toBe([400.0]);
});

it('exports PDFs', function (): void {
    $report = createReport($this->user, summaryDefinition());

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->callAction(TestAction::make('export_pdf'))
        ->assertFileDownloaded(contentType: 'application/pdf');

    $pdf = app(ReportExporter::class)->renderPdf(app(ReportCompiler::class)->compile($report->reportDefinition()), 'Popular posts');

    expect($pdf)->toStartWith('%PDF');
});

it('limits PDFs to the configured number of rows', function (): void {
    config()->set('filament-report-suite.pdf.max_rows', 2);
    app()->instance(HtmlCapturingPdfRenderer::class, $renderer = new HtmlCapturingPdfRenderer);
    config()->set('filament-report-suite.pdf.renderer', HtmlCapturingPdfRenderer::class);

    $report = createReport($this->user, ['columns' => [['field' => 'title']], 'sorts' => [['field' => 'title']]]);
    app(ReportExporter::class)->renderPdf(app(ReportCompiler::class)->compile($report->reportDefinition()), 'Posts');

    expect($renderer->html)->toContain('Alpha', 'Beta', 'Showing the first 2 of 4 rows')
        ->not->toContain('Gamma');
});

class HtmlCapturingPdfRenderer implements PdfRenderer
{
    public string $html = '';

    public function isAvailable(): bool
    {
        return true;
    }

    public function render(string $html, bool $landscape): string
    {
        $this->html = $html;

        return '%PDF';
    }
}
