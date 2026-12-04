<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * A model that reports can be built from, discovered from one of the panel's resources.
 */
final readonly class Source
{
    /**
     * @param  class-string<resource>  $resource
     * @param  class-string<Model>  $model
     * @param  array<string, Field>  $fields  Keyed by column name.
     * @param  array<string, RelationLink>  $relations  Keyed by relationship name.
     */
    public function __construct(
        public string $key,
        public string $resource,
        public string $model,
        public array $fields,
        public array $relations,
    ) {}

    public function label(): string
    {
        return ucfirst($this->resource::getPluralModelLabel());
    }

    public function singularLabel(): string
    {
        return ucfirst($this->resource::getModelLabel());
    }

    public function isAccessible(): bool
    {
        return $this->resource::canAccess();
    }

    public function newModel(): Model
    {
        return new $this->model;
    }
}
