<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Support;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Models\Report;

/**
 * The reports on the current panel that the user can view, for choosing reports in forms.
 *
 * The reports are remembered for the current request only (the class is bound as a scoped singleton),
 * so long-running workers never offer reports a user has since lost access to.
 */
class VisibleReports
{
    /**
     * @var array<string, array<int, Report>>
     */
    protected array $reports = [];

    /**
     * @return array<int, Report>
     */
    public static function all(): array
    {
        $user = Filament::auth()->user();
        $user = $user instanceof Model ? $user : null;
        $panel = Filament::getCurrentOrDefaultPanel()->getId();
        $cacheKey = $panel.':'.($user?->getMorphClass()).':'.($user?->getKey());

        return app(static::class)->reports[$cacheKey] ??= Report::query()
            ->where('panel', $panel)
            ->visibleTo($user, $panel)
            ->orderBy('name')
            ->get()
            ->keyBy('id')
            ->all();
    }

    public static function find(mixed $id): ?Report
    {
        return is_numeric($id) ? (static::all()[(int) $id] ?? null) : null;
    }

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        return array_map(fn (Report $report): string => $report->displayName(), static::all());
    }

    public static function flush(): void
    {
        app(static::class)->reports = [];
    }
}
