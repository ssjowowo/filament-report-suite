<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class GroupDefinition
{
    public function __construct(
        public string $field,
        public ?DateBucket $bucket = null,
        public ?string $label = null,
        public string $key = '',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, int $index = 0, string $keyPrefix = 'g'): self
    {
        return new self(
            field: (string) $data['field'],
            bucket: DateBucket::tryFrom((string) ($data['bucket'] ?? '')),
            label: filled($data['label'] ?? null) ? (string) $data['label'] : null,
            key: filled($data['key'] ?? null) ? (string) $data['key'] : "{$keyPrefix}{$index}",
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'field' => $this->field, 'bucket' => $this->bucket?->value, 'label' => $this->label];
    }
}
