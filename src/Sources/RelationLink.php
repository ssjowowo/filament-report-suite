<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

use Illuminate\Database\Eloquent\Model;

/**
 * A single-record relationship (belongs-to or has-one) that reports can join through.
 */
final readonly class RelationLink
{
    /**
     * @param  class-string<Model>  $relatedModel
     */
    public function __construct(
        public string $name,
        public string $label,
        public RelationType $type,
        public string $relatedModel,
        public string $foreignKey,
        public string $localKey,
    ) {}

    /**
     * The column on the joined (related) table and the column on the parent table that join them.
     *
     * @return array{0: string, 1: string}
     */
    public function joinColumns(): array
    {
        return match ($this->type) {
            RelationType::BelongsTo => [$this->localKey, $this->foreignKey],
            RelationType::HasOne => [$this->foreignKey, $this->localKey],
        };
    }
}
