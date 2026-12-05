<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\CreateSchedule;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\EditSchedule;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\ListSchedules;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\ViewSchedule;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\RelationManagers\RunsRelationManager;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;
use Ssjowowo\FilamentReportSuite\Jobs\RunScheduledReport;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduledReportRunner;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\User;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();

    $this->user = createUser(['email' => 'olivia@example.com']);
    $this->actingAs($this->user);

    seedBlog();

    $this->report = createReport($this->user, [
        'columns' => [['field' => 'title'], ['field' => 'views', 'total' => 'sum']],
        'filters' => ['conditions' => [['field' => 'views', 'operator' => 'greater_than', 'value' => 0, 'parameter' => 'min_views', 'parameter_label' => 'Minimum views']]],
    ]);
});

function scheduleFor(User $owner, Report $report, array $attributes = []): ReportSchedule
{
    $schedule = new ReportSchedule([
        'report_id' => $report->getKey(),
        'name' => 'Daily posts',
        'frequency' => 'daily',
        'time' => '08:00',
        'timezone' => 'UTC',
        'format' => 'csv',
        ...$attributes,
    ]);
    $schedule->panel = 'admin';
    $schedule->owner()->associate($owner);
    $schedule->save();

    return $schedule;
}

it('creates a schedule for a report, starting from the report\'s page', function (): void {
    livewire(RunReport::class, ['record' => $this->report->getRouteKey()])
        ->assertActionVisible('schedule');

    $colleague = createUser();

    livewire(CreateSchedule::class, ['report' => (string) $this->report->getKey()])
        ->assertSchemaStateSet(['report_id' => $this->report->getKey(), 'name' => 'Popular posts', 'parameters' => ['min_views' => 0]])
        ->assertSee('Minimum views')
        ->fillForm([
            'frequency' => 'weekly',
            'day_of_week' => 5,
            'time' => '07:30',
            'timezone' => 'Europe/Athens',
            'format' => 'xlsx',
            'parameters' => ['min_views' => 60],
            'condition' => ['type' => 'total', 'column' => 'c1', 'operator' => 'greater_than', 'value' => 100],
            'recipients' => ['users' => [$colleague->getKey()]],
            'webhook_secret' => 'shh',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $schedule = ReportSchedule::query()->sole();

    expect($schedule->isOwnedBy($this->user))->toBeTrue()
        ->and($schedule->panel)->toBe('admin')
        ->and($schedule->parameters)->toBe(['min_views' => 60])
        ->and($schedule->scheduleCondition()->column)->toBe('c1')
        ->and($schedule->recipientUserKeys())->toBe([$colleague->getKey()])
        ->and($schedule->webhook_secret)->toBe('shh')
        ->and($schedule->next_run_at)->not->toBeNull();
});

it('only offers alerts on columns with totals', function (): void {
    livewire(CreateSchedule::class, ['report' => (string) $this->report->getKey()])
        ->fillForm(['condition' => ['type' => 'total']])
        ->assertFormFieldExists('condition.column', fn ($field): bool => $field->getOptions() === ['c1' => 'Views']);
});

it('validates recipients, webhooks and cron expressions', function (): void {
    config()->set('filament-report-suite.scheduling.allowed_email_domains', ['partner.test']);

    livewire(CreateSchedule::class)
        ->fillForm([
            'report_id' => $this->report->getKey(),
            'name' => 'Bad',
            'frequency' => 'custom',
            'cron' => 'every day',
            'recipients' => ['emails' => ['ok@partner.test', 'leak@elsewhere.test']],
            'webhook_url' => 'https://127.0.0.1/hook',
            'slack_webhook_url' => 'http://hooks.slack.com/services/x',
        ])
        ->call('create')
        ->assertHasFormErrors(['cron', 'recipients.emails.1', 'webhook_url', 'slack_webhook_url'])
        ->assertHasNoFormErrors(['recipients.emails.0']);

    expect(ReportSchedule::query()->count())->toBe(0);
});

it('hides external email addresses when no domains are allowed', function (): void {
    livewire(CreateSchedule::class)->assertFormFieldHidden('recipients.emails');
});

it('only offers reports the user can view', function (): void {
    $someoneElses = createReport(createUser());

    livewire(CreateSchedule::class)
        ->fillForm(['report_id' => $someoneElses->getKey(), 'name' => 'Sneaky'])
        ->call('create')
        ->assertHasFormErrors(['report_id']);
});

it('keeps the webhook secret when it is left empty', function (): void {
    $schedule = scheduleFor($this->user, $this->report, ['webhook_secret' => 'original']);

    livewire(EditSchedule::class, ['record' => $schedule->getRouteKey()])
        ->assertSchemaStateSet(['webhook_secret' => null])
        ->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($schedule->refresh()->name)->toBe('Renamed')
        ->and($schedule->webhook_secret)->toBe('original');
});

it('lists only the user\'s own schedules', function (): void {
    $own = scheduleFor($this->user, $this->report);
    $other = scheduleFor($someone = createUser(), createReport($someone));

    livewire(ListSchedules::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other]);

    livewire(ViewSchedule::class, ['record' => $other->getRouteKey()])->assertNotFound();
});

it('sends a schedule now', function (): void {
    Queue::fake();
    $schedule = scheduleFor($this->user, $this->report);

    livewire(ViewSchedule::class, ['record' => $schedule->getRouteKey()])
        ->callAction(TestAction::make('runNow'))
        ->assertNotified();

    Queue::assertPushed(RunScheduledReport::class, fn (RunScheduledReport $job): bool => $job->scheduleId === $schedule->getKey());
});

it('shows the run history with downloads for the owner and recipients only', function (): void {
    $recipient = createUser();
    $stranger = createUser();
    $schedule = scheduleFor($this->user, $this->report, ['recipients' => ['users' => [$recipient->getKey()]]]);
    $run = app(ScheduledReportRunner::class)->run($schedule);

    livewire(RunsRelationManager::class, ['ownerRecord' => $schedule, 'pageClass' => ViewSchedule::class])
        ->assertCanSeeTableRecords([$run])
        ->assertTableActionVisible('download', $run)
        ->assertSee('Sent');

    $url = route('filament.admin.report-suite.runs.download', ['run' => $run]);

    $this->get($url)->assertOk()->assertDownload($run->filename);

    $this->actingAs($recipient)->get($url)->assertOk();
    $this->actingAs($stranger)->get($url)->assertNotFound();
});

it('renders the schedule pages in Greek', function (): void {
    app()->setLocale('el');
    $schedule = scheduleFor($this->user, $this->report);

    livewire(ListSchedules::class)->assertSee('Προγραμματισμοί');
    livewire(CreateSchedule::class)->assertSee(['Πότε', 'Αποστολή σε']);
    livewire(ViewSchedule::class, ['record' => $schedule->getRouteKey()])->assertSee('Κάθε ημέρα στις 08:00');

    expect(ScheduleResource::getNavigationGroup())->toBe('Αναφορές');
});

it('labels the report pickers with a capitalised name', function (): void {
    $schedule = scheduleFor($this->user, $this->report);

    livewire(CreateSchedule::class)->assertSee('Report')->assertDontSee('>report<', false);
    livewire(ViewSchedule::class, ['record' => $schedule->getRouteKey()])->assertSee('Report')->assertDontSee('>report<', false);
});
