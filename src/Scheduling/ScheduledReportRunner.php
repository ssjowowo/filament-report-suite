<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Ssjowowo\FilamentReportSuite\Exports\ExportFormat;
use Ssjowowo\FilamentReportSuite\Exports\ReportExporter;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;
use Ssjowowo\FilamentReportSuite\Mail\ScheduledReportMail;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Throwable;

/**
 * Runs a scheduled report with its owner's access, archives the file and delivers it.
 */
class ScheduledReportRunner
{
    public function __construct(
        protected RunsAsUser $runsAsUser,
        protected ReportCompiler $compiler,
        protected ReportExporter $exporter,
        protected EmailRecipients $emailRecipients,
        protected UrlGuard $urlGuard,
    ) {}

    public function run(ReportSchedule $schedule): ScheduleRun
    {
        /** @var ScheduleRun $run */
        $run = $schedule->runs()->create(['status' => RunStatus::Running, 'started_at' => now()]);
        $owner = $schedule->owner;

        try {
            if (! $owner instanceof Model) {
                throw new RuntimeException(__('filament-report-suite::reports.schedules.errors.owner_missing'));
            }

            $this->runsAsUser->run($schedule->panel, $owner, fn () => $this->runAsOwner($schedule, $run, $owner));
        } catch (Throwable $exception) {
            $run->forceFill([
                'status' => RunStatus::Failed,
                'message' => Str::limit($exception->getMessage(), 1000),
                'finished_at' => now(),
            ])->save();

            if ($owner instanceof Model) {
                $this->runsAsUser->run($schedule->panel, $owner, fn () => $this->notifyOwnerOfFailure($schedule, $run, $owner));
            }

            if (! $exception instanceof RuntimeException) {
                report($exception);
            }
        }

        $schedule->forceFill(['last_run_at' => now()])->saveQuietly();

        return $run->refresh();
    }

    protected function runAsOwner(ReportSchedule $schedule, ScheduleRun $run, Model $owner): void
    {
        $report = $schedule->report;

        if (! Gate::forUser($owner)->allows('view', $report)) {
            throw new RuntimeException(__('filament-report-suite::reports.schedules.errors.no_access'));
        }

        $result = $this->compiler->compile($report->reportDefinition(), Filament::getPanel($schedule->panel), (array) ($schedule->parameters ?? []));
        $rowCount = $result->count();

        if (! $schedule->scheduleCondition()->matches($result)) {
            $run->forceFill([
                'status' => RunStatus::Skipped,
                'row_count' => $rowCount,
                'message' => __('filament-report-suite::reports.schedules.condition_not_met'),
                'finished_at' => now(),
            ])->save();

            return;
        }

        $format = $schedule->format === ExportFormat::Pdf && ! in_array(ExportFormat::Pdf, $this->exporter->availableFormats(), true)
            ? ExportFormat::Xlsx
            : $schedule->format;

        $this->storeFile($schedule, $run, $result, $format);
        $run->forceFill(['row_count' => $rowCount])->save();

        $errors = $this->deliver($schedule, $run, $result, $owner);

        $run->forceFill([
            'status' => RunStatus::Sent,
            'message' => $errors === [] ? null : Str::limit(implode("\n", $errors), 1000),
            'finished_at' => now(),
        ])->save();
    }

    protected function storeFile(ReportSchedule $schedule, ScheduleRun $run, ReportResult $result, ExportFormat $format): void
    {
        $report = $schedule->report;
        $filename = Str::slug($report->displayName() ?: 'report').'-'.now($schedule->timezone)->format('Y-m-d-Hi').'.'.$format->value;
        $temporary = tempnam(sys_get_temp_dir(), 'report-suite');

        try {
            match ($format) {
                ExportFormat::Csv => $this->exporter->writeCsv($result, $temporary),
                ExportFormat::Xlsx => $this->exporter->writeXlsx($result, $temporary),
                ExportFormat::Pdf => file_put_contents($temporary, $this->exporter->renderPdf($result, $report->displayName(), $report->displayDescription())),
            };

            $disk = (string) config('filament-report-suite.scheduling.disk', 'local');
            $path = trim((string) config('filament-report-suite.scheduling.directory', 'report-suite/runs'), '/')."/{$run->getKey()}/{$filename}";

            $stream = fopen($temporary, 'r');
            Storage::disk($disk)->put($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            $run->forceFill(['disk' => $disk, 'path' => $path, 'filename' => $filename])->save();
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * Sends the run through each of the schedule's channels, returning the errors of those that failed.
     *
     * @return list<string>
     */
    protected function deliver(ReportSchedule $schedule, ScheduleRun $run, ReportResult $result, Model $owner): array
    {
        $summary = $this->summary($result);
        $errors = [];

        $channels = [
            'email' => fn () => $this->sendEmails($schedule, $run, $summary, $owner),
            'in_app' => fn () => $this->notifyInApp($schedule, $run, $summary, $owner),
            'webhook' => fn () => $this->sendWebhook($schedule, $run, $summary),
            'slack' => fn () => $this->sendSlack($schedule, $run, $summary),
        ];

        foreach ($channels as $channel => $send) {
            try {
                $send();
            } catch (Throwable $exception) {
                report($exception);
                $errors[] = __("filament-report-suite::reports.schedules.channels.{$channel}").': '.$exception->getMessage();
            }
        }

        return $errors;
    }

    /**
     * @param  array{rows: int, totals: array<string, string>}  $summary
     */
    protected function sendEmails(ReportSchedule $schedule, ScheduleRun $run, array $summary, Model $owner): void
    {
        $sent = [];

        foreach ($this->emailRecipients->users($schedule->recipientUserKeys()) as $user) {
            $email = $this->emailRecipients->emailOf($user);

            if ($email === null || isset($sent[Str::lower($email)])) {
                continue;
            }

            $sent[Str::lower($email)] = true;
            Mail::to($email)
                ->locale($this->runsAsUser->localeOf($user) ?? app()->getLocale())
                ->send(new ScheduledReportMail($schedule, $run, $summary, $this->runUrl($schedule)));
        }

        foreach ($schedule->recipientEmails() as $email) {
            // Checked again when sending, in case the allowed domains changed since the schedule was saved.
            if (isset($sent[Str::lower($email)]) || ! $this->emailRecipients->isAllowedEmail($email)) {
                continue;
            }

            $sent[Str::lower($email)] = true;
            Mail::to($email)->send(new ScheduledReportMail($schedule, $run, $summary, null));
        }
    }

    /**
     * @param  array{rows: int, totals: array<string, string>}  $summary
     */
    protected function notifyInApp(ReportSchedule $schedule, ScheduleRun $run, array $summary, Model $owner): void
    {
        if (! $schedule->notify_in_app || ! $this->hasNotificationsTable()) {
            return;
        }

        $users = [$owner, ...$this->emailRecipients->users($schedule->recipientUserKeys())];
        $notified = [];

        foreach ($users as $user) {
            if (isset($notified[$user->getKey()])) {
                continue;
            }

            $notified[$user->getKey()] = true;
            $locale = app()->getLocale();
            app()->setLocale($this->runsAsUser->localeOf($user) ?? $locale);

            Notification::make()
                ->title(__('filament-report-suite::reports.schedules.notification.title', ['name' => $schedule->report->displayName()]))
                ->body(trans_choice('filament-report-suite::reports.schedules.notification.body', $summary['rows'], ['count' => $summary['rows']]))
                ->icon('heroicon-o-document-chart-bar')
                ->actions([
                    Action::make('download')
                        ->label(__('filament-report-suite::reports.schedules.download'))
                        ->url($this->downloadUrl($schedule, $run)),
                ])
                ->sendToDatabase($user);

            app()->setLocale($locale);
        }
    }

    /**
     * @param  array{rows: int, totals: array<string, string>}  $summary
     */
    protected function sendWebhook(ReportSchedule $schedule, ScheduleRun $run, array $summary): void
    {
        if (blank($schedule->webhook_url)) {
            return;
        }

        $options = $this->urlGuard->requestOptions($schedule->webhook_url)
            ?? throw new RuntimeException(__('filament-report-suite::reports.schedules.errors.url_not_allowed'));

        $body = json_encode([
            'event' => 'report.delivered',
            'schedule' => ['id' => $schedule->getKey(), 'name' => $schedule->name],
            'report' => ['id' => $schedule->report_id, 'name' => $schedule->report->displayName()],
            'run' => [
                'id' => $run->getKey(),
                'rows' => $summary['rows'],
                'totals' => $summary['totals'],
                'file' => $run->filename,
                'generated_at' => now()->toIso8601String(),
            ],
            'url' => $this->runUrl($schedule),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $headers = ['X-Report-Suite-Event' => 'report.delivered'];

        if (filled($schedule->webhook_secret)) {
            $headers['X-Report-Suite-Signature'] = 'sha256='.hash_hmac('sha256', $body, (string) $schedule->webhook_secret);
        }

        Http::withOptions($options)
            ->withHeaders($headers)
            ->withBody($body, 'application/json')
            ->post((string) $schedule->webhook_url)
            ->throw();
    }

    /**
     * @param  array{rows: int, totals: array<string, string>}  $summary
     */
    protected function sendSlack(ReportSchedule $schedule, ScheduleRun $run, array $summary): void
    {
        if (blank($schedule->slack_webhook_url)) {
            return;
        }

        $options = $this->urlGuard->requestOptions($schedule->slack_webhook_url)
            ?? throw new RuntimeException(__('filament-report-suite::reports.schedules.errors.url_not_allowed'));

        $lines = [
            '*'.$schedule->report->displayName().'*',
            trans_choice('filament-report-suite::reports.schedules.notification.body', $summary['rows'], ['count' => $summary['rows']]),
            ...array_map(fn (string $label, string $value): string => "{$label}: {$value}", array_keys($summary['totals']), $summary['totals']),
            '<'.$this->runUrl($schedule).'|'.__('filament-report-suite::reports.schedules.open').'>',
        ];

        Http::withOptions($options)
            ->post((string) $schedule->slack_webhook_url, ['text' => implode("\n", $lines)])
            ->throw();
    }

    protected function notifyOwnerOfFailure(ReportSchedule $schedule, ScheduleRun $run, Model $owner): void
    {
        if (! $this->hasNotificationsTable()) {
            return;
        }

        Notification::make()
            ->title(__('filament-report-suite::reports.schedules.failed_notification', ['name' => $schedule->name]))
            ->body($run->message)
            ->danger()
            ->actions([
                Action::make('view')
                    ->label(__('filament-report-suite::reports.schedules.open'))
                    ->url($this->runUrl($schedule)),
            ])
            ->sendToDatabase($owner);
    }

    /**
     * The row count and totals, formatted, keyed by column heading.
     *
     * @return array{rows: int, totals: array<string, string>}
     */
    protected function summary(ReportResult $result): array
    {
        $totals = $result->totals() ?? [];
        $formatted = [];

        foreach ($result->columns() as $column) {
            if (array_key_exists($column->alias, $totals) && $column->isNumeric() && ! str_starts_with($column->alias, 'g_')) {
                $formatted[$column->label] = (string) $column->display($totals[$column->alias]);
            }
        }

        return ['rows' => $result->count(), 'totals' => array_slice($formatted, 0, 10, true)];
    }

    protected function runUrl(ReportSchedule $schedule): string
    {
        return ScheduleResource::getUrl('view', ['record' => $schedule], panel: $schedule->panel);
    }

    protected function downloadUrl(ReportSchedule $schedule, ScheduleRun $run): string
    {
        return route("filament.{$schedule->panel}.report-suite.runs.download", ['run' => $run]);
    }

    protected function hasNotificationsTable(): bool
    {
        static $exists = null;

        return $exists ??= Schema::hasTable((string) config('filament-report-suite.scheduling.notifications_table', 'notifications'));
    }
}
