<?php

use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\CreateReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ListReports;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->user = createUser();
    $this->actingAs($this->user);

    seedBlog();
});

it('lists only the user\'s own reports', function (): void {
    $own = createReport($this->user);
    $someoneElses = createReport(createUser(), attributes: ['name' => 'Not mine']);

    livewire(ListReports::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$someoneElses]);
});

it('shows every setting and a live preview on one page', function (): void {
    livewire(CreateReport::class)
        ->assertSee(['Details', 'Layout', 'Filters', 'Sorting', 'Calculated fields', 'Presentation', 'Preview'])
        ->fillForm(['source' => 'post'])
        ->fillForm(['columns' => ['a' => ['field' => 'title']]])
        ->assertSee(['Alpha', 'Gamma'])
        ->fillForm(['type' => 'summary'])
        ->assertSee('Records grouped together, with counts, totals and averages.');
});

it('keeps the save and cancel buttons at the bottom of the screen', function (): void {
    $report = createReport($this->user);

    expect(livewire(CreateReport::class)->instance()->areFormActionsSticky())->toBeTrue()
        ->and(livewire(EditReport::class, ['record' => $report->getRouteKey()])->instance()->areFormActionsSticky())->toBeTrue();

    livewire(EditReport::class, ['record' => $report->getRouteKey()])->assertSeeHtml('filamentActionsSchemaComponent()');
});

it('creates a report on a single page', function (): void {
    livewire(CreateReport::class)
        ->fillForm([
            'name' => 'Drafts by author',
            'description' => 'Posts that still need work',
            'source' => 'post',
        ])
        ->fillForm([
            'columns' => [
                'a' => ['field' => 'title', 'label' => null],
                'b' => ['field' => 'author.name', 'label' => 'Writer'],
            ],
            'filter_match' => 'all',
            'filters' => [
                'c' => ['type' => 'condition', 'data' => ['field' => 'status', 'operator' => 'equals', 'option' => 'draft']],
                'd' => ['type' => 'group', 'data' => ['match' => 'any', 'conditions' => [
                    'e' => ['type' => 'condition', 'data' => ['field' => 'views', 'operator' => 'between', 'value' => '10', 'value_to' => '30']],
                    'f' => ['type' => 'condition', 'data' => ['field' => 'author.name', 'operator' => 'in', 'values' => ['Carol']]],
                ]]],
            ],
            'sorts' => [
                'g' => ['field' => 'title', 'direction' => 'desc'],
            ],
            'limit' => 10,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ReportResource::getUrl('run', ['record' => Report::query()->whereNull('system_key')->sole()]));

    $report = Report::query()->whereNull('system_key')->sole();

    expect($report->name)->toBe('Drafts by author')
        ->and($report->description)->toBe('Posts that still need work')
        ->and($report->panel)->toBe('admin')
        ->and($report->isOwnedBy($this->user))->toBeTrue()
        ->and($report->definition)->toBe(ReportDefinition::fromArray([
            'source' => 'post',
            'columns' => [['field' => 'title', 'label' => null], ['field' => 'author.name', 'label' => 'Writer']],
            'filters' => ['type' => 'group', 'match' => 'all', 'conditions' => [
                ['type' => 'condition', 'field' => 'status', 'operator' => 'equals', 'value' => 'draft'],
                ['type' => 'group', 'match' => 'any', 'conditions' => [
                    ['type' => 'condition', 'field' => 'views', 'operator' => 'between', 'value' => ['10', '30']],
                    ['type' => 'condition', 'field' => 'author.name', 'operator' => 'in', 'value' => ['Carol']],
                ]],
            ]],
            'sorts' => [['field' => 'title', 'direction' => 'desc']],
            'limit' => 10,
        ])->toArray());
});

it('validates the report form', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => '', 'source' => 'post'])
        ->fillForm([
            'columns' => [],
            'filters' => [
                'a' => ['type' => 'condition', 'data' => ['field' => 'title', 'operator' => 'equals', 'value' => '']],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required', 'columns', 'filters.a.data.value' => 'required']);

    expect(Report::query()->whereNull('system_key')->count())->toBe(0);
});

it('only offers sources the user can access', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => 'Reports', 'source' => 'report'])
        ->fillForm(['columns' => ['a' => ['field' => 'name']]])
        ->call('create')
        ->assertHasFormErrors(['source']);
});

it('runs a report and shows its rows in the report\'s order', function (): void {
    $report = createReport($this->user);

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->loadTable()
        ->assertOk()
        ->assertSee('Popular posts')
        ->assertTableColumnExists('f_0')
        ->assertCanSeeTableRecords(app(ReportCompiler::class)->compile($report->reportDefinition())->query()->get())
        ->assertSeeInOrder(['Gamma', 'Alpha', 'Epsilon', 'Beta'])
        ->assertDontSee('Delta');
});

it('explains why a report can\'t run instead of failing', function (): void {
    $report = createReport($this->user, ['columns' => [['field' => 'subtitle']]]);

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->assertOk()
        ->assertSee('This report can\'t be run')
        ->assertSee('The field "subtitle" no longer exists.')
        ->assertActionHidden('export_csv');
});

it('exports the report', function (string $action): void {
    $report = createReport($this->user);

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->callAction(TestAction::make($action))
        ->assertFileDownloaded();
})->with(['export_csv', 'export_xlsx']);

it('does not show other users\' reports', function (string $page): void {
    $report = createReport(createUser());

    livewire($page, ['record' => $report->getRouteKey()])->assertNotFound();
})->with([
    'run page' => [RunReport::class],
    'edit page' => [EditReport::class],
]);

it('fills the report form from the saved report and saves changes', function (): void {
    $report = createReport($this->user, [
        'filters' => ['match' => 'any', 'conditions' => [
            ['type' => 'condition', 'field' => 'status', 'operator' => 'in', 'value' => ['draft', 'published']],
            ['type' => 'condition', 'field' => 'views', 'operator' => 'between', 'value' => [10, 200]],
        ]],
    ]);

    $component = livewire(EditReport::class, ['record' => $report->getRouteKey()])
        ->assertSchemaStateSet(fn (array $state): bool => $state['name'] === 'Popular posts'
            && $state['filter_match'] === 'any'
            && collect($state['columns'])->pluck('field')->all() === ['title', 'views', 'author.name']
            && collect($state['filters'])->pluck('data.options')->first() === ['draft', 'published']
            && collect($state['filters'])->pluck('data.value_to')->last() === 200);

    $component
        ->fillForm(['name' => 'Very popular posts', 'limit' => 1])
        ->call('save')
        ->assertHasNoFormErrors();

    $report->refresh();

    expect($report->name)->toBe('Very popular posts')
        ->and($report->definition['limit'])->toBe(1)
        ->and($report->definition['filters']['conditions'][0]['value'])->toBe(['draft', 'published'])
        ->and($report->definition['filters']['conditions'][1]['value'])->toBe([10, 200]);
});

it('deletes a report', function (): void {
    $report = createReport($this->user);

    livewire(EditReport::class, ['record' => $report->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect(Report::query()->whereNull('system_key')->count())->toBe(0);
});

it('renders the pages in Greek', function (): void {
    app()->setLocale('el');
    $report = createReport($this->user);

    livewire(ListReports::class)->assertSee('Αναφορές');
    livewire(CreateReport::class)->assertSee(['Στοιχεία', 'Στήλες', 'Φίλτρα', 'Ταξινόμηση', 'Προεπισκόπηση']);
    livewire(RunReport::class, ['record' => $report->getRouteKey()])->assertSee('Εξαγωγή');
});
