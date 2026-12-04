<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

/**
 * A filter value that is asked for when the report runs. Its condition's saved value is the default.
 */
final readonly class ReportParameter
{
    public function __construct(
        public string $key,
        public string $label,
        public FilterCondition $condition,
    ) {}
}
