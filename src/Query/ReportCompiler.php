<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Filament\Panel;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;

/**
 * Turns a report definition into results.
 *
 * Queries start from the source resource's `getEloquentQuery()`, so the resource's scoping
 * (tenancy, soft deletes, ownership) applies. Related models are joined as subqueries built from
 * their own resource's `getEloquentQuery()`, so a related record the user can't see shows as empty.
 */
class ReportCompiler
{
    public function __construct(protected SourceRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $parameters  Values for the report's parameters, keyed by parameter key.
     *
     * @throws InvalidReportDefinition
     */
    public function compile(ReportDefinition $definition, ?Panel $panel = null, array $parameters = []): ReportResult
    {
        $source = $this->registry->find($definition->source, $panel)
            ?? throw InvalidReportDefinition::unknownSource($definition->source);

        if (! $source->isAccessible()) {
            throw InvalidReportDefinition::forbiddenSource($definition->source);
        }

        return (new CompilationContext($this->registry, $source, $panel, $definition, $parameters))->compile();
    }

    /**
     * Resolves a field path (or calculated field) of a report, to find out its type and label.
     *
     * @throws InvalidReportDefinition
     */
    public function resolveField(ReportDefinition $definition, string $path, ?Panel $panel = null): FieldRef
    {
        $source = $this->registry->find($definition->source, $panel)
            ?? throw InvalidReportDefinition::unknownSource($definition->source);

        return (new CompilationContext($this->registry, $source, $panel, $definition, []))->prepare()->field($path);
    }
}
