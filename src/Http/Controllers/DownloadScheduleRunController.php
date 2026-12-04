<?php

namespace Ssjowowo\FilamentReportSuite\Http\Controllers;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads the file of a scheduled report run, for the schedule's owner and the users it's sent to.
 */
class DownloadScheduleRunController
{
    /**
     * The run is looked up here rather than through route model binding, which panels may not have middleware for.
     */
    public function __invoke(string $run): StreamedResponse
    {
        $user = Filament::auth()->user();
        $run = ScheduleRun::query()->with('schedule')->find($run);

        abort_if($run === null, 404);

        abort_unless($user instanceof Model && $run->isAvailableTo($user), 404);
        abort_unless($run->schedule->panel === Filament::getCurrentOrDefaultPanel()->getId(), 404);
        abort_unless($run->hasFile(), 404);

        return Storage::disk((string) $run->disk)->download((string) $run->path, $run->filename);
    }
}
