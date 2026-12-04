<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

use Ssjowowo\FilamentReportSuite\Sources\FieldType;

final readonly class CompiledExpression
{
    /**
     * @param  FieldType|null  $type  Null for a bare NULL literal.
     */
    public function __construct(
        public string $sql,
        public ?FieldType $type,
    ) {}
}
