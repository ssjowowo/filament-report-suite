<?php

namespace Ssjowowo\FilamentReportSuite\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Ssjowowo\FilamentReportSuite\Exports\ExportFormat;
use Ssjowowo\FilamentReportSuite\Scheduling\Frequency;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleCondition;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleTiming;

/**
 * A report sent on a schedule. It runs with its owner's access, whoever receives it.
 *
 * @property int $id
 * @property int $report_id
 * @property string $owner_type
 * @property int|string $owner_id
 * @property string $panel
 * @property string $name
 * @property bool $is_active
 * @property Frequency $frequency
 * @property string|null $time
 * @property int|null $day_of_week
 * @property int|null $day_of_month
 * @property string|null $cron
 * @property string $timezone
 * @property ExportFormat $format
 * @property array<string, mixed>|null $parameters
 * @property array<string, mixed>|null $condition
 * @property array<string, mixed>|null $recipients
 * @property bool $notify_in_app
 * @property string|null $webhook_url
 * @property string|null $webhook_secret
 * @property string|null $slack_webhook_url
 * @property Carbon|null $next_run_at
 * @property Carbon|null $last_run_at
 * @property-read Report $report
 */
class ReportSchedule extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'notify_in_app' => true,
    ];

    protected $fillable = [
        'report_id',
        'name',
        'is_active',
        'frequency',
        'time',
        'day_of_week',
        'day_of_month',
        'cron',
        'timezone',
        'format',
        'parameters',
        'condition',
        'recipients',
        'notify_in_app',
        'webhook_url',
        'webhook_secret',
        'slack_webhook_url',
    ];

    public function getTable(): string
    {
        return config('filament-report-suite.table_prefix').'schedules';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'frequency' => Frequency::class,
            'format' => ExportFormat::class,
            'parameters' => 'array',
            'condition' => 'array',
            'recipients' => 'array',
            'notify_in_app' => 'boolean',
            'webhook_url' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'slack_webhook_url' => 'encrypted',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ReportSchedule $schedule): void {
            if ($schedule->isDirty(['frequency', 'time', 'day_of_week', 'day_of_month', 'cron', 'timezone', 'is_active']) || $schedule->next_run_at === null) {
                $schedule->next_run_at = $schedule->is_active ? app(ScheduleTiming::class)->nextRunAfter($schedule) : null;
            }
        });
    }

    /**
     * @return BelongsTo<Report, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<ScheduleRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ScheduleRun::class, 'schedule_id');
    }

    public function isOwnedBy(?Model $user): bool
    {
        return $user !== null
            && $this->owner_type === $user->getMorphClass()
            && (string) $this->owner_id === (string) $user->getKey();
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOwnedBy(Builder $query, ?Model $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('owner_type', $user->getMorphClass())->where('owner_id', $user->getKey());
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeDue(Builder $query, ?Carbon $at = null): Builder
    {
        return $query->where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', $at ?? now());
    }

    public function scheduleCondition(): ScheduleCondition
    {
        return ScheduleCondition::fromArray($this->condition);
    }

    /**
     * @return list<int|string>
     */
    public function recipientUserKeys(): array
    {
        return array_values(array_filter((array) ($this->recipients['users'] ?? []), fn (mixed $key): bool => is_int($key) || is_string($key)));
    }

    /**
     * @return list<string>
     */
    public function recipientEmails(): array
    {
        return array_values(array_filter((array) ($this->recipients['emails'] ?? []), is_string(...)));
    }

    public function hasDelivery(): bool
    {
        return $this->notify_in_app
            || $this->recipientUserKeys() !== []
            || $this->recipientEmails() !== []
            || filled($this->webhook_url)
            || filled($this->slack_webhook_url);
    }
}
