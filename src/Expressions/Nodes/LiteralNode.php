<?php

namespace Ssjowowo\FilamentReportSuite\Expressions\Nodes;

/**
 * A number, string, boolean or null written in the formula.
 */
final readonly class LiteralNode implements Node
{
    public function __construct(public string|int|float|bool|null $value) {}
}
