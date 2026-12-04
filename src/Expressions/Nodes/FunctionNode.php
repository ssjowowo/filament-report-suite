<?php

namespace Ssjowowo\FilamentReportSuite\Expressions\Nodes;

final readonly class FunctionNode implements Node
{
    /**
     * @param  list<Node>  $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments,
    ) {}
}
