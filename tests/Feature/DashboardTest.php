<?php

use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\CreateDashboard;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\EditDashboard;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\ListDashboards;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\ViewDashboard;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportChart;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportTable;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportTotals;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\User;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->user = createUser();
    $this->actingAs($this->user);

    seedBlog();

    $this->summary = createReport($this->user, [
        'type' => 'summary',
        'columns' => [],
        'groups' => [['key' => 'status', 'field' => 'status']],
        'aggregates' => [['key' => 'views', 'function' => 'sum', 'field' => 'views', 'label' => 'Total views']],
        'sorts' => [['field' => 'status']],
        'chart' => ['type' => 'bar'],
    ], ['name' => 'Views by status']);

    $this->list = createReport($this->user, attributes: ['name' => 'Popular posts']);
});

/**
 * @param  list<array<string, mixed>>  $widgets
 */
function createDashboard(User $owner, array $widgets): Dashboard
{
    $dashboard = new Dashboard(['panel' => 'admin', 'name' => 'Overview', 'widgets' => $widgets]);
    $dashboard->owner()->associate($owner);
    $dashboard->save();

    return $dashboard;
}

it('creates a dashboard', function (): void {
    livewire(CreateDashboard::class)
        ->fillForm([
            'name' => 'Overview',
            'widgets' => [
                'a' => ['report_id' => $this->summary->getKey(), 'display' => 'chart', 'full_width' => true],
                'b' => ['report_id' => $this->list->getKey(), 'display' => 'table', 'rows' => 3, 'heading' => 'Top posts'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $dashboard = Dashboard::query()->sole();

    expect($dashboard->isOwnedBy($this->user))->toBeTrue()
        ->and($dashboard->panel)->toBe('admin')
        ->and(array_map(fn ($widget): array => $widget->toArray(), $dashboard->dashboardWidgets()))->toBe([
            ['report_id' => $this->summary->getKey(), 'display' => 'chart', 'full_width' => true, 'rows' => 10, 'heading' => null],
            ['report_id' => $this->list->getKey(), 'display' => 'table', 'full_width' => false, 'rows' => 3, 'heading' => 'Top posts'],
        ]);
});

it('only offers reports the user can view, and charts only for reports with one', function (): void {
    $someoneElses = createReport(createUser(), attributes: ['name' => 'Not mine']);

    livewire(CreateDashboard::class)
        ->fillForm([
            'name' => 'Overview',
            'widgets' => [
                'a' => ['report_id' => $someoneElses->getKey(), 'display' => 'table'],
                'b' => ['report_id' => $this->list->getKey(), 'display' => 'chart'],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['widgets.a.report_id', 'widgets.b.display']);

    expect(Dashboard::query()->count())->toBe(0);
});

it('shows each report as a chart, table or totals', function (): void {
    $dashboard = createDashboard($this->user, [
        ['report_id' => $this->summary->getKey(), 'display' => 'chart'],
        ['report_id' => $this->list->getKey(), 'display' => 'table', 'rows' => 2],
        ['report_id' => $this->summary->getKey(), 'display' => 'totals'],
    ]);

    livewire(ViewDashboard::class, ['record' => $dashboard->getRouteKey()])
        ->assertOk()
        ->assertSee('Overview')
        ->assertSeeLivewire(ReportChart::class)
        ->assertSeeLivewire(ReportTable::class)
        ->assertSeeLivewire(ReportTotals::class);

    livewire(ReportTable::class, ['record' => $this->list, 'rows' => 2])
        ->assertSee(['Popular posts', 'Gamma', 'Alpha'])
        ->assertDontSee('Epsilon');

    livewire(ReportTotals::class, ['record' => $this->summary])
        ->assertSee(['Views by status', 'Total views', '470']);
});

it('explains when a dashboard has no reports', function (): void {
    livewire(ViewDashboard::class, ['record' => createDashboard($this->user, [])->getRouteKey()])
        ->assertSee('This dashboard has no reports yet');
});

it('does not show reports the viewer cannot see on a shared dashboard', function (): void {
    $colleague = createUser();
    $dashboard = createDashboard($this->user, [['report_id' => $this->list->getKey(), 'display' => 'table']]);
    ShareAction::share($dashboard, ['recipients' => [['type' => 'user', 'recipient' => $colleague->getKey()]]]);

    $this->actingAs($colleague);

    livewire(ListDashboards::class)->assertCanSeeTableRecords([$dashboard]);
    livewire(ViewDashboard::class, ['record' => $dashboard->getRouteKey()])->assertOk();

    livewire(ReportTable::class, ['record' => $this->list])
        ->assertSee('This report isn\'t available to you.')
        ->assertDontSee('Gamma');

    livewire(ReportTotals::class, ['record' => $this->summary])->assertDontSee('470');
    livewire(ReportChart::class, ['record' => $this->summary])->assertSee('This report isn\'t available to you.');
});

it('keeps dashboards private and lets only owners change them', function (): void {
    $dashboard = createDashboard($this->user, []);
    $stranger = createUser();

    $this->actingAs($stranger);

    livewire(ListDashboards::class)->assertCanNotSeeTableRecords([$dashboard]);
    livewire(ViewDashboard::class, ['record' => $dashboard->getRouteKey()])->assertNotFound();

    $this->actingAs($this->user);
    ShareAction::share($dashboard, ['recipients' => [['type' => 'user', 'recipient' => $stranger->getKey()]]]);
    $this->actingAs($stranger);

    livewire(ViewDashboard::class, ['record' => $dashboard->getRouteKey()])->assertOk()->assertActionHidden('edit');
    livewire(EditDashboard::class, ['record' => $dashboard->getRouteKey()])->assertForbidden();
});

it('renders the dashboard pages in Greek', function (): void {
    app()->setLocale('el');
    $dashboard = createDashboard($this->user, [['report_id' => $this->summary->getKey(), 'display' => 'totals']]);

    livewire(ListDashboards::class)->assertSee('Πίνακες');
    livewire(CreateDashboard::class)->assertSee(['Αναφορές', 'Προσθήκη αναφοράς']);
    livewire(ViewDashboard::class, ['record' => $dashboard->getRouteKey()])->assertOk();
});
