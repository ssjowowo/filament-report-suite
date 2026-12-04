<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Cron\CronExpression;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;

/**
 * Turns a schedule's frequency into a cron expression and works out when it next runs.
 */
class ScheduleTiming
{
    public function cron(ReportSchedule $schedule): string
    {
        [$hour, $minute] = $this->time($schedule->time);

        return match ($schedule->frequency) {
            Frequency::Hourly => "{$minute} * * * *",
            Frequency::Daily => "{$minute} {$hour} * * *",
            Frequency::Weekdays => "{$minute} {$hour} * * 1-5",
            Frequency::Weekly => "{$minute} {$hour} * * ".((int) ($schedule->day_of_week ?? 1) % 7),
            Frequency::Monthly => "{$minute} {$hour} ".max(1, min(31, (int) ($schedule->day_of_month ?? 1))).' * *',
            Frequency::Custom => (string) $schedule->cron,
        };
    }

    public static function isValidCron(?string $expression): bool
    {
        return filled($expression) && CronExpression::isValidExpression((string) $expression);
    }

    /**
     * The next time the schedule runs after the given moment, in UTC, or null if its cron expression is invalid.
     */
    public function nextRunAfter(ReportSchedule $schedule, ?DateTimeInterface $after = null): ?Carbon
    {
        $expression = $this->cron($schedule);

        if (! static::isValidCron($expression)) {
            return null;
        }

        $after = Carbon::instance($after ?? now())->setTimezone($schedule->timezone);

        return Carbon::instance((new CronExpression($expression))->getNextRunDate($after, 0, false, $schedule->timezone))->utc();
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function time(?string $time): array
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})/', $time, $matches)) {
            return [8, 0];
        }

        return [min(23, (int) $matches[1]), min(59, (int) $matches[2])];
    }
}
