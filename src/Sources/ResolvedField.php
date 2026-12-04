<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

/**
 * A field path such as `seminar.instructor.name`, resolved to the relationships it passes through.
 */
final readonly class ResolvedField
{
    /**
     * @param  list<array{relation: RelationLink, source: Source}>  $joins
     */
    public function __construct(
        public string $path,
        public Source $root,
        public array $joins,
        public Field $field,
    ) {}

    public function label(): string
    {
        return collect($this->joins)
            ->map(fn (array $join): string => $join['relation']->label)
            ->push($this->field->label)
            ->implode(' › ');
    }

    /**
     * The relationship path the field is reached through, e.g. `seminar.instructor`, or an empty string for root fields.
     */
    public function relationPath(): string
    {
        return collect($this->joins)
            ->map(fn (array $join): string => $join['relation']->name)
            ->implode('.');
    }
}
