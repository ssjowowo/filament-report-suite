<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Illuminate\Support\Carbon;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;

/**
 * Describes a schedule in words, for lists and summaries.
 */
class ScheduleDescription
{
    public static function timing(ReportSchedule $schedule): string
    {
        $time = substr((string) $schedule->time, 0, 5);

        return match ($schedule->frequency) {
            Frequency::Hourly => __('filament-report-suite::reports.schedules.descriptions.hourly'),
            Frequency::Daily => __('filament-report-suite::reports.schedules.descriptions.daily', ['time' => $time]),
            Frequency::Weekdays => __('filament-report-suite::reports.schedules.descriptions.weekdays', ['time' => $time]),
            Frequency::Weekly => __('filament-report-suite::reports.schedules.descriptions.weekly', [
                'day' => Carbon::now()->startOfWeek()->addDays(((int) $schedule->day_of_week + 6) % 7)->translatedFormat('l'),
                'time' => $time,
            ]),
            Frequency::Monthly => __('filament-report-suite::reports.schedules.descriptions.monthly', ['day' => (int) $schedule->day_of_month, 'time' => $time]),
            Frequency::Custom => __('filament-report-suite::reports.schedules.descriptions.custom', ['cron' => (string) $schedule->cron]),
        }.' ('.$schedule->timezone.')';
    }

    public static function condition(ReportSchedule $schedule): string
    {
        $condition = $schedule->scheduleCondition();

        if ($condition->type === ConditionType::Always) {
            return ConditionType::Always->getLabel();
        }

        return $condition->type->getLabel().' '.$condition->operator->getLabel().' '.rtrim(rtrim(number_format($condition->value, 4, '.', ''), '0'), '.');
    }

    public static function delivery(ReportSchedule $schedule): string
    {
        $parts = [];
        $people = count($schedule->recipientUserKeys()) + count($schedule->recipientEmails());

        if ($people > 0) {
            $parts[] = trans_choice('filament-report-suite::reports.schedules.descriptions.emails', $people, ['count' => $people]);
        }

        if ($schedule->notify_in_app) {
            $parts[] = __('filament-report-suite::reports.schedules.channels.in_app');
        }

        if (filled($schedule->webhook_url)) {
            $parts[] = __('filament-report-suite::reports.schedules.channels.webhook');
        }

        if (filled($schedule->slack_webhook_url)) {
            $parts[] = __('filament-report-suite::reports.schedules.channels.slack');
        }

        return $parts === [] ? __('filament-report-suite::reports.schedules.descriptions.archive_only') : implode(', ', $parts);
    }
}
