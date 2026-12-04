<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

enum RelationType: string
{
    case BelongsTo = 'belongs_to';
    case HasOne = 'has_one';
}
