<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

enum FieldType: string
{
    case String = 'string';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case DateTime = 'datetime';
    case Enum = 'enum';

    public function isNumeric(): bool
    {
        return in_array($this, [self::Integer, self::Decimal], true);
    }

    public function isTemporal(): bool
    {
        return in_array($this, [self::Date, self::DateTime], true);
    }
}
