<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

final readonly class Token
{
    public function __construct(
        public TokenType $type,
        public string $value,
        public int $position,
    ) {}

    public function is(TokenType $type, ?string $value = null): bool
    {
        return $this->type === $type && ($value === null || strcasecmp($this->value, $value) === 0);
    }
}
