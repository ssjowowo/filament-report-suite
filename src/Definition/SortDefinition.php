<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class SortDefinition
{
    public function __construct(
        public string $field,
        public SortDirection $direction = SortDirection::Asc,
    ) {}

    /**
     * @param  array{field: string, direction?: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            field: (string) $data['field'],
            direction: SortDirection::tryFrom((string) ($data['direction'] ?? '')) ?? SortDirection::Asc,
        );
    }

    /**
     * @return array{field: string, direction: string}
     */
    public function toArray(): array
    {
        return ['field' => $this->field, 'direction' => $this->direction->value];
    }
}
