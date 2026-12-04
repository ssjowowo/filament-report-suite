<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class FilterCondition
{
    /**
     * @param  scalar|list<scalar|null>|null  $value  A single value, a `[from, to]` pair or a list, depending on the operator.
     */
    public function __construct(
        public string $field,
        public FilterOperator $operator,
        public mixed $value = null,
        public ?string $parameter = null,
        public ?string $parameterLabel = null,
    ) {}

    /**
     * Whether the value is asked for when the report runs.
     */
    public function isParameter(): bool
    {
        return $this->parameter !== null;
    }

    public function withValue(mixed $value): self
    {
        return new self($this->field, $this->operator, $value, $this->parameter, $this->parameterLabel);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $operator = FilterOperator::tryFrom((string) $data['operator'])
            ?? throw InvalidReportDefinition::unsupportedOperator((string) $data['field'], (string) $data['operator']);

        return new self(
            field: (string) $data['field'],
            operator: $operator,
            value: $data['value'] ?? null,
            parameter: filled($data['parameter'] ?? null) ? (string) $data['parameter'] : null,
            parameterLabel: filled($data['parameter_label'] ?? null) ? (string) $data['parameter_label'] : null,
        );
    }

    /**
     * @return array{type: 'condition', field: string, operator: string, value: mixed, parameter: string|null, parameter_label: string|null}
     */
    public function toArray(): array
    {
        return [
            'type' => 'condition',
            'field' => $this->field,
            'operator' => $this->operator->value,
            'value' => $this->value,
            'parameter' => $this->parameter,
            'parameter_label' => $this->parameterLabel,
        ];
    }
}
