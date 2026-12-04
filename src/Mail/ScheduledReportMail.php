<?php

namespace Ssjowowo\FilamentReportSuite\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;

/**
 * A scheduled report, attached as a file, with its row count and totals.
 */
class ScheduledReportMail extends Mailable
{
    /**
     * @param  array{rows: int, totals: array<string, string>}  $summary
     * @param  string|null  $url  A link to the schedule, for recipients who can sign in.
     */
    public function __construct(
        public ReportSchedule $schedule,
        public ScheduleRun $run,
        public array $summary,
        public ?string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('filament-report-suite::reports.schedules.mail.subject', ['name' => $this->schedule->report->displayName()]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'filament-report-suite::mail.scheduled-report',
            with: [
                'reportName' => $this->schedule->report->displayName(),
                'description' => $this->schedule->report->displayDescription(),
                'scheduleName' => $this->schedule->name,
                'rows' => $this->summary['rows'],
                'totals' => $this->summary['totals'],
                'url' => $this->url,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->run->disk === null || $this->run->path === null) {
            return [];
        }

        return [
            Attachment::fromStorageDisk($this->run->disk, $this->run->path)->as((string) $this->run->filename),
        ];
    }
}
