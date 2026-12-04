<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

enum FilterValueKind
{
    /** The operator takes no value (e.g. "is empty"). */
    case None;

    /** A single value. */
    case Single;

    /** A `[from, to]` pair. */
    case Range;

    /** A list of values. */
    case Multiple;

    /** A relative date range, see DatePeriod. */
    case Period;
}
