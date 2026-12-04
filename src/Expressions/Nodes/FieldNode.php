<?php

namespace Ssjowowo\FilamentReportSuite\Expressions\Nodes;

/**
 * A field reference such as `{author.name}`.
 */
final readonly class FieldNode implements Node
{
    public function __construct(public string $path) {}
}
