<?php

namespace Ssjowowo\FilamentReportSuite\Policies;

use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;

/**
 * Schedules belong to the user who created them: they run with that user's access.
 */
class SchedulePolicy
{
    public function viewAny(Model $user): bool
    {
        return true;
    }

    public function create(Model $user): bool
    {
        return true;
    }

    public function view(Model $user, ReportSchedule $schedule): bool
    {
        return $schedule->isOwnedBy($user);
    }

    public function update(Model $user, ReportSchedule $schedule): bool
    {
        return $schedule->isOwnedBy($user);
    }

    public function delete(Model $user, ReportSchedule $schedule): bool
    {
        return $schedule->isOwnedBy($user);
    }

    public function deleteAny(Model $user): bool
    {
        return true;
    }
}
