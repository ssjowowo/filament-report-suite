<?php

use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ListReports;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Role;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Policies\CountryPolicy;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->owner = createUser(['name' => 'Olivia Owner']);
    $this->colleague = createUser(['name' => 'Colin Colleague']);
    $this->stranger = createUser(['name' => 'Stella Stranger']);

    seedBlog();

    $this->report = createReport($this->owner);
});

function shareReport(Report $report, array $recipients, bool $global = false): void
{
    test()->actingAs($report->owner()->firstOrFail());

    ShareAction::share($report, ['is_global' => $global, 'recipients' => $recipients]);
}

it('keeps reports private by default', function (): void {
    $this->actingAs($this->colleague);

    livewire(ListReports::class)->assertCanNotSeeTableRecords([$this->report]);
    livewire(RunReport::class, ['record' => $this->report->getRouteKey()])->assertNotFound();
});

it('shares reports with users, who can run but not change them', function (): void {
    shareReport($this->report, [['type' => 'user', 'recipient' => $this->colleague->getKey(), 'can_edit' => false]]);

    $this->actingAs($this->colleague);

    livewire(ListReports::class)
        ->assertCanSeeTableRecords([$this->report])
        ->assertTableActionHidden('edit', $this->report)
        ->assertTableActionHidden('delete', $this->report)
        ->assertTableActionHidden('share', $this->report)
        ->assertTableActionVisible('replicate', $this->report);

    livewire(RunReport::class, ['record' => $this->report->getRouteKey()])
        ->loadTable()
        ->assertOk()
        ->assertSee('Gamma');

    livewire(EditReport::class, ['record' => $this->report->getRouteKey()])->assertForbidden();

    $this->actingAs($this->stranger);

    livewire(RunReport::class, ['record' => $this->report->getRouteKey()])->assertNotFound();
});

it('lets users the report is shared with for editing change it, but not delete or reshare it', function (): void {
    shareReport($this->report, [['type' => 'user', 'recipient' => $this->colleague->getKey(), 'can_edit' => true]]);

    $this->actingAs($this->colleague);

    livewire(EditReport::class, ['record' => $this->report->getRouteKey()])
        ->assertActionHidden(DeleteAction::class)
        ->assertActionHidden('share')
        ->fillForm(['name' => 'Renamed by colleague'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->report->refresh()->name)->toBe('Renamed by colleague')
        ->and($this->report->isOwnedBy($this->owner))->toBeTrue();
});

it('shares reports with roles', function (): void {
    $editors = Role::query()->create(['name' => 'Editors']);
    $this->colleague->roles()->attach($editors);

    shareReport($this->report, [['type' => 'role', 'recipient' => $editors->getKey()]]);

    $this->actingAs($this->colleague);
    livewire(ListReports::class)->assertCanSeeTableRecords([$this->report]);

    $this->actingAs($this->stranger);
    livewire(ListReports::class)->assertCanNotSeeTableRecords([$this->report]);
});

it('shares through the share action and fills it with the current shares', function (): void {
    $this->actingAs($this->owner);

    livewire(ListReports::class)
        ->callAction(TestAction::make('share')->table($this->report), [
            'recipients' => [
                ['type' => 'user', 'recipient' => $this->colleague->getKey(), 'can_edit' => true],
                ['type' => 'user', 'recipient' => $this->owner->getKey(), 'can_edit' => true],
            ],
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($this->report->shares()->get()->map->only(['recipient_id', 'can_edit'])->all())->toBe([
        ['recipient_id' => $this->colleague->getKey(), 'can_edit' => true],
    ]);

    livewire(ListReports::class)
        ->mountAction(TestAction::make('share')->table($this->report))
        ->assertActionDataSet(fn (array $data): bool => count($data['recipients']) === 1
            && collect($data['recipients'])->first()['recipient'] === $this->colleague->getKey());
});

it('finds users to share with, leaving out the current user', function (): void {
    $this->actingAs($this->owner);

    expect(app(ShareRecipients::class)->searchUsers('l', $this->owner))
        ->toBe([$this->colleague->getKey() => 'Colin Colleague', $this->stranger->getKey() => 'Stella Stranger']);
});

it('only lets allowed users make reports global', function (): void {
    shareReport($this->report, [], global: true);

    expect($this->report->refresh()->is_global)->toBeFalse();

    $this->owner->forceFill(['is_admin' => true])->save();
    shareReport($this->report, [], global: true);

    expect($this->report->refresh()->is_global)->toBeTrue();

    $this->actingAs($this->stranger);

    livewire(ListReports::class)
        ->assertCanSeeTableRecords([$this->report])
        ->filterTable('type', 'table');
});

it('runs shared reports with the viewer\'s own access', function (): void {
    $report = createReport($this->owner, ['columns' => [['field' => 'name'], ['field' => 'country.name']], 'sorts' => [['field' => 'name']]], ['source' => 'author']);
    shareReport($report, [['type' => 'user', 'recipient' => $this->colleague->getKey()]]);

    $this->actingAs($this->colleague);
    CountryPolicy::$canViewAny = false;

    livewire(RunReport::class, ['record' => $report->getRouteKey()])
        ->assertSee('You don\'t have access to the field');
});

it('lists reports in tabs', function (): void {
    $colleaguesReport = createReport($this->colleague, attributes: ['name' => 'Colleague report']);
    shareReport($colleaguesReport, [['type' => 'user', 'recipient' => $this->owner->getKey()]]);

    $this->actingAs($this->owner);
    $systemReport = Report::query()->where('system_key', 'posts-by-status')->first();

    livewire(ListReports::class)
        ->set('activeTab', 'mine')
        ->assertCanSeeTableRecords([$this->report])
        ->assertCanNotSeeTableRecords([$colleaguesReport])
        ->set('activeTab', 'shared')
        ->assertCanSeeTableRecords([$colleaguesReport])
        ->assertCanNotSeeTableRecords([$this->report])
        ->set('activeTab', 'global')
        ->assertCanSeeTableRecords([$systemReport])
        ->assertCanNotSeeTableRecords([$this->report, $colleaguesReport]);
});

it('saves a copy of a report as the user\'s own', function (): void {
    shareReport($this->report, [['type' => 'user', 'recipient' => $this->colleague->getKey()]]);

    $this->actingAs($this->colleague);

    livewire(RunReport::class, ['record' => $this->report->getRouteKey()])
        ->callAction(TestAction::make('replicate'), ['name' => 'My copy'])
        ->assertHasNoActionErrors();

    $copy = Report::query()->where('name', 'My copy')->sole();

    expect($copy->isOwnedBy($this->colleague))->toBeTrue()
        ->and($copy->reportDefinition()->toArray())->toBe($this->report->reportDefinition()->toArray())
        ->and($copy->shares()->count())->toBe(0);
});
