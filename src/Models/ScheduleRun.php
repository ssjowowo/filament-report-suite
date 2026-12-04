<?php

namespace Ssjowowo\FilamentReportSuite\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Ssjowowo\FilamentReportSuite\Scheduling\RunStatus;

/**
 * A run of a scheduled report, with the file it produced, kept as an archive.
 *
 * @property int $id
 * @property int $schedule_id
 * @property RunStatus $status
 * @property int|null $row_count
 * @property string|null $disk
 * @property string|null $path
 * @property string|null $filename
 * @property string|null $message
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property-read ReportSchedule $schedule
 */
class ScheduleRun extends Model
{
    protected $fillable = [
        'status',
        'row_count',
        'disk',
        'path',
        'filename',
        'message',
        'started_at',
        'finished_at',
    ];

    public function getTable(): string
    {
        return config('filament-report-suite.table_prefix').'schedule_runs';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (ScheduleRun $run): void {
            $run->deleteFile();
        });
    }

    /**
     * @return BelongsTo<ReportSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ReportSchedule::class, 'schedule_id');
    }

    public function hasFile(): bool
    {
        return $this->disk !== null && $this->path !== null && Storage::disk($this->disk)->exists($this->path);
    }

    public function deleteFile(): void
    {
        if ($this->disk !== null && $this->path !== null) {
            Storage::disk($this->disk)->delete($this->path);
        }
    }

    /**
     * Whether the user may download the run's file: the schedule's owner and the users it's sent to.
     */
    public function isAvailableTo(?Model $user): bool
    {
        if ($user === null) {
            return false;
        }

        $schedule = $this->schedule;

        return $schedule->isOwnedBy($user)
            || ($user->getMorphClass() === $schedule->owner_type && in_array((string) $user->getKey(), array_map(strval(...), $schedule->recipientUserKeys()), true));
    }
}
