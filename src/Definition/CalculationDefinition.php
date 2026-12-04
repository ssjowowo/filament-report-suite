<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

/**
 * A calculated field. Reports refer to it with the path `calc:{key}`.
 */
final readonly class CalculationDefinition
{
    public const string PATH_PREFIX = 'calc:';

    public function __construct(
        public string $key,
        public string $label,
        public string $expression,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, int $index = 0): self
    {
        return new self(
            key: filled($data['key'] ?? null) ? (string) $data['key'] : "calc{$index}",
            label: (string) ($data['label'] ?? ''),
            expression: (string) ($data['expression'] ?? ''),
        );
    }

    public function path(): string
    {
        return self::PATH_PREFIX.$this->key;
    }

    /**
     * @return array{key: string, label: string, expression: string}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'expression' => $this->expression];
    }
}
