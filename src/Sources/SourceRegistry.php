<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;
use Ssjowowo\FilamentReportSuite\Models\Share;

/**
 * Discovers report sources from a panel's resources and resolves field paths against them.
 */
class SourceRegistry
{
    /**
     * @var array<string, array<string, Source>>
     */
    protected array $sources = [];

    public function __construct(protected ModelInspector $inspector) {}

    /**
     * Every discovered source, keyed by source key, whether or not the current user can access it.
     *
     * @return array<string, Source>
     */
    public function all(?Panel $panel = null): array
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        return $this->sources[$panel->getId()] ??= $this->discover($panel);
    }

    /**
     * Sources the current user can access, sorted by label.
     *
     * @return array<string, Source>
     */
    public function accessible(?Panel $panel = null): array
    {
        return collect($this->all($panel))
            ->filter(fn (Source $source): bool => $source->isAccessible())
            ->sortBy(fn (Source $source): string => $source->label())
            ->all();
    }

    public function find(string $key, ?Panel $panel = null): ?Source
    {
        return $this->all($panel)[$key] ?? null;
    }

    /**
     * @param  class-string<Model>  $model
     */
    public function forModel(string $model, ?Panel $panel = null): ?Source
    {
        return collect($this->all($panel))->first(fn (Source $source): bool => $source->model === $model);
    }

    /**
     * Resolves a dotted field path (e.g. `seminar.instructor.name`) from a root source.
     *
     * @throws InvalidReportDefinition when the path doesn't exist or passes through a source the user can't access.
     */
    public function resolve(Source $root, string $path, ?Panel $panel = null): ResolvedField
    {
        $segments = explode('.', $path);
        $column = array_pop($segments);

        if (count($segments) > $this->maxRelationDepth()) {
            throw InvalidReportDefinition::unknownField($path);
        }

        $current = $root;
        $joins = [];

        foreach ($segments as $relationName) {
            $relation = $current->relations[$relationName] ?? null;
            $related = $relation === null ? null : $this->forModel($relation->relatedModel, $panel);

            if ($relation === null || $related === null) {
                throw InvalidReportDefinition::unknownField($path);
            }

            if (! $related->isAccessible()) {
                throw InvalidReportDefinition::forbiddenField($path);
            }

            $joins[] = ['relation' => $relation, 'source' => $related];
            $current = $related;
        }

        $field = $current->fields[$column] ?? null;

        if ($field === null) {
            throw InvalidReportDefinition::unknownField($path);
        }

        return new ResolvedField($path, $root, $joins, $field);
    }

    /**
     * Every field reachable from a source that the current user can access, keyed by path.
     *
     * @return array<string, ResolvedField>
     */
    public function reachableFields(Source $root, ?Panel $panel = null): array
    {
        $fields = [];

        $walk = function (Source $source, array $joins, array $visitedModels) use (&$walk, &$fields, $root, $panel): void {
            $prefix = collect($joins)->map(fn (array $join): string => $join['relation']->name)->implode('.');

            foreach ($source->fields as $field) {
                $path = ltrim("{$prefix}.{$field->column}", '.');
                $fields[$path] = new ResolvedField($path, $root, $joins, $field);
            }

            if (count($joins) >= $this->maxRelationDepth()) {
                return;
            }

            foreach ($source->relations as $relation) {
                $related = $this->forModel($relation->relatedModel, $panel);

                if ($related === null || in_array($related->model, $visitedModels, true) || ! $related->isAccessible()) {
                    continue;
                }

                $walk($related, [...$joins, ['relation' => $relation, 'source' => $related]], [...$visitedModels, $related->model]);
            }
        };

        $walk($root, [], [$root->model]);

        return $fields;
    }

    /**
     * Select options for the fields reachable from a source, grouped by the relationship they come from.
     *
     * @return array<string, array<string, string>>
     */
    public function fieldOptions(Source $root, ?Panel $panel = null): array
    {
        return collect($this->reachableFields($root, $panel))
            ->groupBy(fn (ResolvedField $field): string => $field->joins === []
                ? $root->label()
                : collect($field->joins)->map(fn (array $join): string => $join['relation']->label)->implode(' › '))
            ->map(fn ($fields): array => $fields->mapWithKeys(fn (ResolvedField $field): array => [$field->path => $field->field->label])->all())
            ->all();
    }

    public function flush(): void
    {
        $this->sources = [];
    }

    /**
     * @return array<string, Source>
     */
    protected function discover(Panel $panel): array
    {
        $excludedModels = [Report::class, Dashboard::class, Share::class, ReportSchedule::class, ScheduleRun::class, ...config('filament-report-suite.discovery.excluded_models', [])];

        $sources = [];

        foreach ($panel->getResources() as $resource) {
            /** @var class-string<resource> $resource */
            $model = $resource::getModel();

            if (in_array($model, $excludedModels, true)) {
                continue;
            }

            $key = Str::snake(class_basename($model));

            if (isset($sources[$key])) {
                continue;
            }

            $instance = new $model;
            $fields = $this->inspector->fields($instance);

            // No fields usually means the model's table doesn't exist (yet), e.g. a plugin whose migrations haven't run.
            if ($fields === []) {
                continue;
            }

            $relations = $this->inspector->relations($instance);

            $sources[$key] = new Source(
                key: $key,
                resource: $resource,
                model: $model,
                fields: $this->withoutJoinableForeignKeys($fields, $relations, $panel),
                relations: $relations,
            );
        }

        return $sources;
    }

    /**
     * Foreign keys of relationships that can be joined are left out: users pick the related record's fields instead.
     *
     * @param  array<string, Field>  $fields
     * @param  array<string, RelationLink>  $relations
     * @return array<string, Field>
     */
    protected function withoutJoinableForeignKeys(array $fields, array $relations, Panel $panel): array
    {
        $resourceModels = collect($panel->getResources())->map(fn (string $resource): string => $resource::getModel());

        foreach ($relations as $relation) {
            if ($relation->type === RelationType::BelongsTo && $resourceModels->contains($relation->relatedModel)) {
                unset($fields[$relation->foreignKey]);
            }
        }

        return $fields;
    }

    protected function maxRelationDepth(): int
    {
        return (int) config('filament-report-suite.discovery.max_relation_depth', 2);
    }
}
