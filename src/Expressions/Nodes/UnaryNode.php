<?php

namespace Ssjowowo\FilamentReportSuite\Expressions\Nodes;

final readonly class UnaryNode implements Node
{
    /**
     * @param  '-'|'NOT'  $operator
     */
    public function __construct(
        public string $operator,
        public Node $operand,
    ) {}
}
