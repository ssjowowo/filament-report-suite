<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;

/**
 * The results of running a report, for tables, charts and exports.
 */
interface ReportResult
{
    public function definition(): ReportDefinition;

    /**
     * @return list<ResultColumn>
     */
    public function columns(): array;

    /**
     * Raw rows keyed by column alias, in the report's order.
     *
     * @return iterable<array<string, mixed>>
     */
    public function rows(?int $limit = null): iterable;

    public function count(): int;

    /**
     * Raw totals keyed by column alias, or null when the report shows no totals.
     *
     * @return array<string, mixed>|null
     */
    public function totals(): ?array;
}
