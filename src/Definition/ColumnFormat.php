<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

/**
 * How a numeric column is displayed: decimal places and text around the number (e.g. "€", "%").
 */
final readonly class ColumnFormat
{
    public function __construct(
        public ?int $decimals = null,
        public ?string $prefix = null,
        public ?string $suffix = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            decimals: filled($data['decimals'] ?? null) ? max(0, min(10, (int) $data['decimals'])) : null,
            prefix: filled($data['prefix'] ?? null) ? (string) $data['prefix'] : null,
            suffix: filled($data['suffix'] ?? null) ? (string) $data['suffix'] : null,
        );
    }

    /**
     * @return array{decimals: int|null, prefix: string|null, suffix: string|null}
     */
    public function toArray(): array
    {
        return ['decimals' => $this->decimals, 'prefix' => $this->prefix, 'suffix' => $this->suffix];
    }
}
