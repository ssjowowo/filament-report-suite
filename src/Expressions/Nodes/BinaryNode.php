<?php

namespace Ssjowowo\FilamentReportSuite\Expressions\Nodes;

final readonly class BinaryNode implements Node
{
    public function __construct(
        public string $operator,
        public Node $left,
        public Node $right,
    ) {}
}
