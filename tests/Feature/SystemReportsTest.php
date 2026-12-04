<?php

use Filament\Actions\Testing\TestAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ListReports;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReportRegistry;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->user = createUser();
    $this->actingAs($this->user);

    seedBlog();

    app(SystemReportRegistry::class)->sync('admin');
});

function systemReport(string $key): Report
{
    return Report::query()->where('system_key', $key)->sole();
}

it('syncs system reports into the reports table', function (): void {
    $report = systemReport('posts-by-status');

    expect($report->panel)->toBe('admin')
        ->and($report->owner_id)->toBeNull()
        ->and($report->source)->toBe('post')
        ->and($report->reportDefinition()->type->value)->toBe('summary');
});

it('updates and removes system reports to match the code', function (): void {
    systemReport('posts-by-status')->forceFill(['name' => 'Outdated'])->save();
    $removed = Report::query()->create(['panel' => 'admin', 'name' => 'Removed', 'source' => 'post', 'definition' => []]);
    $removed->forceFill(['system_key' => 'removed-report'])->save();

    app(SystemReportRegistry::class)->sync('admin', force: true);

    expect(systemReport('posts-by-status')->name)->toBe('Posts by status')
        ->and(Report::query()->whereKey($removed->getKey())->exists())->toBeFalse();
});

it('lists system reports for users who may view them', function (): void {
    livewire(ListReports::class)
        ->assertCanSeeTableRecords([systemReport('posts-by-status')])
        ->assertCanNotSeeTableRecords([systemReport('admin-only-report')])
        ->assertSee('Built-in');

    $this->user->forceFill(['is_admin' => true])->save();

    livewire(ListReports::class)->assertCanSeeTableRecords([systemReport('admin-only-report')]);
});

it('runs system reports but does not let anyone change them', function (): void {
    $report = systemReport('posts-by-status');

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->assertActionHidden('edit')
        ->assertActionHidden('share')
        ->assertActionVisible('replicate')
        ->loadTable()
        ->assertSee(['Posts by status', 'Draft', 'Published']);

    livewire(EditReport::class, ['record' => $report->getRouteKey()])->assertForbidden();
    livewire(RunReport::class, ['record' => systemReport('admin-only-report')->getRouteKey()])->assertNotFound();
});

it('shows system reports in the user\'s language', function (): void {
    app()->setLocale('el');

    livewire(RunReport::class, ['record' => systemReport('posts-by-status')->getRouteKey()])
        ->assertSee('Άρθρα ανά κατάσταση');
});

it('copies system reports to change them', function (): void {
    livewire(ListReports::class)
        ->callAction(TestAction::make('replicate')->table(systemReport('posts-by-status')), ['name' => 'My posts by status'])
        ->assertHasNoActionErrors();

    $copy = Report::query()->where('name', 'My posts by status')->sole();

    expect($copy->isSystem())->toBeFalse()
        ->and($copy->isOwnedBy($this->user))->toBeTrue()
        ->and($copy->reportDefinition()->groups[0]->field)->toBe('status');
});
