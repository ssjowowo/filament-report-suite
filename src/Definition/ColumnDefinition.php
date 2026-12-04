<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class ColumnDefinition
{
    public function __construct(
        public string $field,
        public ?string $label = null,
        public string $key = '',
        public ColumnFormat $format = new ColumnFormat,
        public ?AggregateFunction $total = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, int $index = 0): self
    {
        return new self(
            field: (string) $data['field'],
            label: filled($data['label'] ?? null) ? (string) $data['label'] : null,
            key: filled($data['key'] ?? null) ? (string) $data['key'] : "c{$index}",
            format: ColumnFormat::fromArray($data['format'] ?? []),
            total: AggregateFunction::tryFrom((string) ($data['total'] ?? '')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'field' => $this->field,
            'label' => $this->label,
            'format' => $this->format->toArray(),
            'total' => $this->total?->value,
        ];
    }
}
