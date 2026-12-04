<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class AggregateDefinition
{
    public function __construct(
        public AggregateFunction $function,
        public ?string $field = null,
        public ?string $label = null,
        public string $key = '',
        public ColumnFormat $format = new ColumnFormat,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, int $index = 0): self
    {
        $function = AggregateFunction::tryFrom((string) ($data['function'] ?? ''))
            ?? throw InvalidReportDefinition::unknownAggregate((string) ($data['function'] ?? ''));

        return new self(
            function: $function,
            field: filled($data['field'] ?? null) ? (string) $data['field'] : null,
            label: filled($data['label'] ?? null) ? (string) $data['label'] : null,
            key: filled($data['key'] ?? null) ? (string) $data['key'] : "a{$index}",
            format: ColumnFormat::fromArray($data['format'] ?? []),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'function' => $this->function->value,
            'field' => $this->field,
            'label' => $this->label,
            'format' => $this->format->toArray(),
        ];
    }
}
