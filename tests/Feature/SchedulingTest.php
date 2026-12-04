<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Ssjowowo\FilamentReportSuite\Exports\Pdf\PdfRenderer;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Jobs\RunScheduledReport;
use Ssjowowo\FilamentReportSuite\Mail\ScheduledReportMail;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;
use Ssjowowo\FilamentReportSuite\Scheduling\EmailRecipients;
use Ssjowowo\FilamentReportSuite\Scheduling\RunStatus;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduledReportRunner;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleTiming;
use Ssjowowo\FilamentReportSuite\Scheduling\UrlGuard;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\User;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Policies\CountryPolicy;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    Carbon::setTestNow('2026-03-04 10:00:00');

    $this->owner = createUser(['name' => 'Olivia Owner', 'email' => 'olivia@example.com']);
    $this->colleague = createUser(['name' => 'Colin Colleague', 'email' => 'colin@example.com']);

    seedBlog();

    $this->report = createReport($this->owner, [
        'type' => 'summary',
        'columns' => [],
        'groups' => [['key' => 'status', 'field' => 'status']],
        'aggregates' => [['key' => 'views', 'function' => 'sum', 'field' => 'views', 'label' => 'Total views']],
        'sorts' => [['field' => 'status']],
    ], ['name' => 'Views by status']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function createSchedule(User $owner, Report $report, array $attributes = []): ReportSchedule
{
    $schedule = new ReportSchedule([
        'report_id' => $report->getKey(),
        'name' => 'Weekly views',
        'frequency' => 'weekly',
        'time' => '08:00',
        'day_of_week' => 1,
        'timezone' => 'Europe/Athens',
        'format' => 'csv',
        'notify_in_app' => false,
        ...$attributes,
    ]);
    $schedule->panel = 'admin';
    $schedule->owner()->associate($owner);
    $schedule->save();

    return $schedule;
}

function runSchedule(ReportSchedule $schedule): ScheduleRun
{
    return app(ScheduledReportRunner::class)->run($schedule->refresh());
}

it('works out when schedules next run, in their time zone', function (array $attributes, string $expected): void {
    $schedule = createSchedule($this->owner, $this->report, $attributes);

    expect($schedule->next_run_at->toDateTimeString())->toBe($expected);
})->with([
    'hourly' => [['frequency' => 'hourly'], '2026-03-04 11:00:00'],
    'daily, later today' => [['frequency' => 'daily', 'time' => '18:30'], '2026-03-04 16:30:00'],
    'daily, tomorrow' => [['frequency' => 'daily', 'time' => '09:00'], '2026-03-05 07:00:00'],
    'weekdays' => [['frequency' => 'weekdays', 'time' => '08:00'], '2026-03-05 06:00:00'],
    'weekly on Monday' => [['frequency' => 'weekly', 'time' => '08:00', 'day_of_week' => 1], '2026-03-09 06:00:00'],
    'weekly on Sunday' => [['frequency' => 'weekly', 'time' => '08:00', 'day_of_week' => 0], '2026-03-08 06:00:00'],
    'monthly' => [['frequency' => 'monthly', 'time' => '07:00', 'day_of_month' => 1], '2026-04-01 04:00:00'],
    'custom cron' => [['frequency' => 'custom', 'cron' => '15 12 * * *', 'timezone' => 'UTC'], '2026-03-04 12:15:00'],
]);

it('does not schedule inactive schedules or invalid cron expressions', function (): void {
    expect(createSchedule($this->owner, $this->report, ['is_active' => false])->next_run_at)->toBeNull()
        ->and(createSchedule($this->owner, $this->report, ['frequency' => 'custom', 'cron' => 'nonsense'])->next_run_at)->toBeNull()
        ->and(ScheduleTiming::isValidCron('0 8 * * 1-5'))->toBeTrue()
        ->and(ScheduleTiming::isValidCron('61 8 * * *'))->toBeFalse();
});

it('queues due schedules once and moves them to their next run', function (): void {
    Queue::fake();

    $due = createSchedule($this->owner, $this->report, ['frequency' => 'hourly']);
    $notDue = createSchedule($this->owner, $this->report, ['frequency' => 'daily', 'time' => '20:00']);
    $inactive = createSchedule($this->owner, $this->report, ['frequency' => 'hourly', 'is_active' => false]);

    Carbon::setTestNow('2026-03-04 11:00:30');

    $this->artisan('report-suite:run-schedules')->assertSuccessful();
    $this->artisan('report-suite:run-schedules')->assertSuccessful();

    Queue::assertPushed(RunScheduledReport::class, 1);
    Queue::assertPushed(RunScheduledReport::class, fn (RunScheduledReport $job): bool => $job->scheduleId === $due->getKey());

    expect($due->refresh()->next_run_at->toDateTimeString())->toBe('2026-03-04 12:00:00')
        ->and($notDue->refresh()->next_run_at->toDateTimeString())->toBe('2026-03-04 18:00:00')
        ->and($inactive->refresh()->next_run_at)->toBeNull();
});

it('runs the report, archives the file and emails it to users and allowed addresses', function (): void {
    config()->set('filament-report-suite.scheduling.allowed_email_domains', ['partner.test']);

    $schedule = createSchedule($this->owner, $this->report, [
        'recipients' => [
            'users' => [$this->colleague->getKey()],
            'emails' => ['someone@partner.test', 'leak@elsewhere.test'],
        ],
    ]);

    $run = runSchedule($schedule);

    expect($run->status)->toBe(RunStatus::Sent)
        ->and($run->row_count)->toBe(2)
        ->and($run->filename)->toBe('views-by-status-2026-03-04-1200.csv')
        ->and($run->hasFile())->toBeTrue()
        ->and(Storage::disk('local')->get($run->path))->toContain('Total views')
        ->and($schedule->refresh()->last_run_at)->not->toBeNull();

    Mail::assertSent(ScheduledReportMail::class, 2);
    Mail::assertSent(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('colin@example.com') && $mail->url !== null);
    Mail::assertSent(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('someone@partner.test') && $mail->url === null);
    Mail::assertNotSent(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('leak@elsewhere.test'));
});

it('renders the email with the totals and the file attached', function (): void {
    $schedule = createSchedule($this->owner, $this->report, ['recipients' => ['users' => [$this->colleague->getKey()]]]);
    $run = runSchedule($schedule);

    $mail = new ScheduledReportMail($schedule, $run, ['rows' => 2, 'totals' => ['Total views' => '470']], 'https://crm.test/schedule');

    $mail->assertSeeInHtml('Views by status')
        ->assertSeeInHtml('Total views')
        ->assertSeeInHtml('470')
        ->assertHasSubject('Report: Views by status');

    expect($mail->attachments())->toHaveCount(1)
        ->and($mail->attachments()[0]->as)->toBe($run->filename);
});

it('runs reports with the owner\'s access', function (): void {
    $report = createReport($this->owner, ['columns' => [['field' => 'name'], ['field' => 'country.name']]], ['source' => 'author']);
    $schedule = createSchedule($this->owner, $report);

    CountryPolicy::$canViewAny = false;
    $run = runSchedule($schedule);

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->message)->toContain('You don\'t have access to the field')
        ->and($run->hasFile())->toBeFalse();
});

it('fails when the owner can no longer see the report', function (): void {
    $colleaguesReport = createReport($this->colleague);
    $this->actingAs($this->colleague);
    ShareAction::share($colleaguesReport, ['recipients' => [['type' => 'user', 'recipient' => $this->owner->getKey()]]]);

    $schedule = createSchedule($this->owner, $colleaguesReport);

    expect(runSchedule($schedule)->status)->toBe(RunStatus::Sent);

    ShareAction::share($colleaguesReport, ['recipients' => []]);

    $run = runSchedule($schedule);

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->message)->toBe('The schedule\'s owner no longer has access to the report.')
        ->and($this->owner->notifications()->count())->toBe(1);
});

it('only sends alerts when their condition is met', function (array $condition, RunStatus $expected): void {
    $schedule = createSchedule($this->owner, $this->report, [
        'condition' => $condition,
        'recipients' => ['users' => [$this->colleague->getKey()]],
    ]);

    $run = runSchedule($schedule);

    expect($run->status)->toBe($expected);

    $expected === RunStatus::Sent ? Mail::assertSent(ScheduledReportMail::class) : Mail::assertNothingSent();
})->with([
    'always' => [['type' => 'always'], RunStatus::Sent],
    'rows above, met' => [['type' => 'row_count', 'operator' => 'greater_than', 'value' => 1], RunStatus::Sent],
    'rows above, not met' => [['type' => 'row_count', 'operator' => 'greater_than', 'value' => 5], RunStatus::Skipped],
    'total at least, met' => [['type' => 'total', 'column' => 'views', 'operator' => 'greater_than_or_equal', 'value' => 470], RunStatus::Sent],
    'total below, not met' => [['type' => 'total', 'column' => 'views', 'operator' => 'less_than', 'value' => 100], RunStatus::Skipped],
]);

it('runs with the schedule\'s parameter values', function (): void {
    $report = createReport($this->owner, [
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [['field' => 'views', 'operator' => 'greater_than', 'value' => 0, 'parameter' => 'min_views']]],
    ]);

    $run = runSchedule(createSchedule($this->owner, $report, ['parameters' => ['min_views' => 60]]));

    expect($run->row_count)->toBe(2);
});

it('notifies the owner and user recipients in the app, in their language', function (): void {
    $this->colleague->forceFill(['locale' => 'el'])->save();

    runSchedule(createSchedule($this->owner, $this->report, [
        'notify_in_app' => true,
        'recipients' => ['users' => [$this->colleague->getKey()]],
    ]));

    expect($this->owner->notifications()->sole()->data['title'])->toBe('Scheduled report: Views by status')
        ->and($this->colleague->notifications()->sole()->data['title'])->toBe('Προγραμματισμένη αναφορά: Views by status');
});

it('posts signed webhooks and Slack messages', function (): void {
    config()->set('filament-report-suite.scheduling.webhooks.allow_private_hosts', true);
    Http::fake();

    runSchedule(createSchedule($this->owner, $this->report, [
        'webhook_url' => 'https://hooks.example.com/reports',
        'webhook_secret' => 'top-secret',
        'slack_webhook_url' => 'https://hooks.slack.com/services/T000/B000/XXX',
    ]));

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== 'https://hooks.example.com/reports') {
            return false;
        }

        $payload = $request->data();

        return $request->header('X-Report-Suite-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), 'top-secret')
            && $payload['report']['name'] === 'Views by status'
            && $payload['run']['rows'] === 2
            && $payload['run']['totals'] === ['Total views' => '470'];
    });

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://hooks.slack.com/')
        && str_contains($request['text'], '*Views by status*')
        && str_contains($request['text'], 'Total views: 470'));
});

it('keeps sending to other channels when one fails', function (): void {
    config()->set('filament-report-suite.scheduling.webhooks.allow_private_hosts', true);
    Http::fake(['*' => Http::response('Nope', 500)]);

    $run = runSchedule(createSchedule($this->owner, $this->report, [
        'webhook_url' => 'https://hooks.example.com/reports',
        'recipients' => ['users' => [$this->colleague->getKey()]],
    ]));

    expect($run->status)->toBe(RunStatus::Sent)
        ->and($run->message)->toContain('Webhook');

    Mail::assertSent(ScheduledReportMail::class);
});

it('refuses webhook URLs on private networks', function (string $url, bool $allowed): void {
    expect(app(UrlGuard::class)->isAllowed($url))->toBe($allowed);
})->with([
    'public IP over HTTPS' => ['https://8.8.8.8/hook', true],
    'plain HTTP' => ['http://8.8.8.8/hook', false],
    'loopback' => ['https://127.0.0.1/hook', false],
    'private network' => ['https://10.1.2.3/hook', false],
    'link-local metadata service' => ['https://169.254.169.254/latest', false],
    'IPv6 loopback' => ['https://[::1]/hook', false],
    'credentials in URL' => ['https://user:pass@8.8.8.8/hook', false],
    'other scheme' => ['ftp://8.8.8.8/hook', false],
    'not a URL' => ['hooks', false],
]);

it('does not call webhooks on private networks', function (): void {
    Http::fake();

    $run = runSchedule(createSchedule($this->owner, $this->report, ['webhook_url' => 'https://127.0.0.1/hook']));

    expect($run->message)->toContain('Use an HTTPS address on the public internet.');
    Http::assertNothingSent();
});

it('allows external email addresses only at allowed domains', function (): void {
    config()->set('filament-report-suite.scheduling.allowed_email_domains', ['example.com', '*.partner.test', '@Upper.Test']);

    $recipients = app(EmailRecipients::class);

    expect($recipients->isAllowedEmail('a@example.com'))->toBeTrue()
        ->and($recipients->isAllowedEmail('a@EXAMPLE.com'))->toBeTrue()
        ->and($recipients->isAllowedEmail('a@sales.partner.test'))->toBeTrue()
        ->and($recipients->isAllowedEmail('a@upper.test'))->toBeTrue()
        ->and($recipients->isAllowedEmail('a@partner.test'))->toBeFalse()
        ->and($recipients->isAllowedEmail('a@example.com.evil.test'))->toBeFalse()
        ->and($recipients->isAllowedEmail('not-an-email'))->toBeFalse();

    config()->set('filament-report-suite.scheduling.allowed_email_domains', []);

    expect($recipients->isAllowedEmail('a@example.com'))->toBeFalse()
        ->and($recipients->allowsExternalEmails())->toBeFalse();
});

it('prunes old runs and their files', function (): void {
    $schedule = createSchedule($this->owner, $this->report);
    $old = runSchedule($schedule);
    $old->forceFill(['created_at' => now()->subDays(100)])->save();
    $recent = runSchedule($schedule);

    $this->artisan('report-suite:prune-runs')->assertSuccessful();

    expect(ScheduleRun::query()->pluck('id')->all())->toBe([$recent->getKey()])
        ->and(Storage::disk('local')->exists($old->path))->toBeFalse()
        ->and(Storage::disk('local')->exists($recent->path))->toBeTrue();
});

it('falls back to XLSX when PDF exports are not available', function (): void {
    config()->set('filament-report-suite.pdf.renderer', UnavailablePdfRenderer::class);

    $run = runSchedule(createSchedule($this->owner, $this->report, ['format' => 'pdf']));

    expect($run->filename)->toEndWith('.xlsx');
});

class UnavailablePdfRenderer implements PdfRenderer
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function render(string $html, bool $landscape = false): string
    {
        return '';
    }
}
