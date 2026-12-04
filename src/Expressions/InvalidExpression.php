<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

use InvalidArgumentException;

class InvalidExpression extends InvalidArgumentException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__("filament-report-suite::reports.expressions.{$key}", $replace));
    }
}
