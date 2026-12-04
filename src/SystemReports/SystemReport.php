<?php

namespace Ssjowowo\FilamentReportSuite\SystemReports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A report defined in code. Register it with the plugin's `systemReports()` method: it is listed
 * for every user who can view it, can be added to dashboards and scheduled, and can't be changed
 * (users can save a copy to change).
 *
 * Users still only see the records and fields they have access to when they run it.
 */
abstract class SystemReport
{
    /**
     * A stable identifier, unique on the panel.
     */
    public function key(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    /**
     * The report's name in the current language.
     */
    abstract public function name(): string;

    public function description(): ?string
    {
        return null;
    }

    /**
     * The report definition, as saved by the report builder, including its `source`.
     *
     * @return array<string, mixed>
     */
    abstract public function definition(): array;

    public function canView(Model $user): bool
    {
        return true;
    }
}
