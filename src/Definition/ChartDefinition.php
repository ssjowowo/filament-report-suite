<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class ChartDefinition
{
    public function __construct(
        public ChartType $type = ChartType::Bar,
        public bool $stacked = false,
    ) {}

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fromArray(?array $data): ?self
    {
        $type = ChartType::tryFrom((string) ($data['type'] ?? ''));

        return $type === null ? null : new self($type, (bool) ($data['stacked'] ?? false));
    }

    /**
     * @return array{type: string, stacked: bool}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'stacked' => $this->stacked];
    }
}
