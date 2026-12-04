<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use Ssjowowo\FilamentReportSuite\Sources\Field;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;

/**
 * A field as it appears in a report's query: a joined column or a calculated field's SQL.
 */
final readonly class FieldRef
{
    /**
     * @param  string|Expression  $target  A column such as `rs_j1.name`, or the SQL of a calculated field.
     * @param  Field|null  $field  The underlying column, for enum labels. Null for calculated fields.
     */
    public function __construct(
        public string $path,
        public string $label,
        public FieldType $type,
        public string|Expression $target,
        public ?Field $field = null,
    ) {}

    public function sql(Grammar $grammar): string
    {
        return $this->target instanceof Expression
            ? (string) $this->target->getValue($grammar)
            : $grammar->wrap($this->target);
    }
}
