<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * Reads a model's reportable columns and single-record relationships.
 */
class ModelInspector
{
    /**
     * Casts whose values are never exposed or can't be reported on as a single value.
     *
     * @var list<string>
     */
    protected const array UNSUPPORTED_CASTS = [
        'array', 'json', 'object', 'collection', 'hashed',
    ];

    /**
     * @return array<string, Field>
     */
    public function fields(Model $model): array
    {
        $hidden = $model->getHidden();
        $casts = $model->getCasts();

        $fields = [];

        foreach (Schema::connection($model->getConnectionName())->getColumns($model->getTable()) as $column) {
            $name = $column['name'];

            if (in_array($name, $hidden, true) || $this->isExcludedColumn($name)) {
                continue;
            }

            $cast = $casts[$name] ?? null;

            if (is_string($cast) && $this->isUnsupportedCast($cast)) {
                continue;
            }

            $enumClass = is_string($cast) && enum_exists($cast) && is_subclass_of($cast, BackedEnum::class) ? $cast : null;

            $type = $enumClass !== null
                ? FieldType::Enum
                : ($this->typeFromCast($cast) ?? $this->typeFromColumn($column['type_name'], $column['type']));

            if ($type === null) {
                continue;
            }

            $fields[$name] = new Field(
                column: $name,
                label: static::labelFor($name),
                type: $type,
                enumClass: $enumClass,
            );
        }

        return $fields;
    }

    /**
     * @return array<string, RelationLink>
     */
    public function relations(Model $model): array
    {
        $relations = [];

        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->getNumberOfRequiredParameters() > 0 || $method->getDeclaringClass()->getName() === Model::class) {
                continue;
            }

            $returnType = $method->getReturnType();

            if (! $returnType instanceof ReflectionNamedType || $returnType->isBuiltin()) {
                continue;
            }

            $returnClass = $returnType->getName();

            if (! is_a($returnClass, BelongsTo::class, true) && ! is_a($returnClass, HasOne::class, true)) {
                continue;
            }

            // Polymorphic relationships point at several tables, so they can't be joined.
            if (is_a($returnClass, MorphTo::class, true)) {
                continue;
            }

            try {
                /** @var Relation<Model, Model, mixed> $relation */
                $relation = $model->{$method->getName()}();
            } catch (Throwable) {
                continue;
            }

            $link = match (true) {
                $relation instanceof MorphTo => null,
                $relation instanceof BelongsTo => new RelationLink(
                    name: $method->getName(),
                    label: static::labelFor($method->getName()),
                    type: RelationType::BelongsTo,
                    relatedModel: $relation->getRelated()::class,
                    foreignKey: $relation->getForeignKeyName(),
                    localKey: $relation->getOwnerKeyName(),
                ),
                // "One of many" relationships need a subquery to pick the record, so they can't be joined directly.
                $relation instanceof HasOne && ! $relation->isOneOfMany() => new RelationLink(
                    name: $method->getName(),
                    label: static::labelFor($method->getName()),
                    type: RelationType::HasOne,
                    relatedModel: $relation->getRelated()::class,
                    foreignKey: $relation->getForeignKeyName(),
                    localKey: $relation->getLocalKeyName(),
                ),
                default => null,
            };

            if ($link !== null) {
                $relations[$link->name] = $link;
            }
        }

        ksort($relations);

        return $relations;
    }

    /**
     * Builds a label from an attribute or relationship name the same way Filament does
     * (`first_name` → "First name"), translated with the application's JSON translations.
     */
    public static function labelFor(string $name): string
    {
        return __((string) str($name)->snake()->replace(['-', '_'], ' ')->ucfirst());
    }

    protected function isExcludedColumn(string $column): bool
    {
        $patterns = config('filament-report-suite.discovery.excluded_columns', []);

        return Str::is($patterns, $column);
    }

    protected function isUnsupportedCast(string $cast): bool
    {
        $cast = Str::before($cast, ':');
        $name = strtolower($cast);

        if (str_starts_with($name, 'encrypted') || in_array($name, static::UNSUPPORTED_CASTS, true)) {
            return true;
        }

        // Custom cast classes (value objects, AsArrayObject, AsCollection...) don't map to a single column value.
        // Built-in cast names are checked first: `class_exists('datetime')` is true because class names are case-insensitive.
        return str_contains($cast, '\\') && class_exists($cast) && ! enum_exists($cast);
    }

    protected function typeFromCast(mixed $cast): ?FieldType
    {
        if (! is_string($cast)) {
            return null;
        }

        return match (strtolower(Str::before($cast, ':'))) {
            'bool', 'boolean' => FieldType::Boolean,
            'int', 'integer', 'timestamp' => FieldType::Integer,
            'float', 'double', 'real', 'decimal' => FieldType::Decimal,
            'date', 'immutable_date' => FieldType::Date,
            'datetime', 'immutable_datetime', 'custom_datetime', 'immutable_custom_datetime' => FieldType::DateTime,
            'string' => FieldType::String,
            default => null,
        };
    }

    protected function typeFromColumn(string $typeName, string $fullType): ?FieldType
    {
        $typeName = strtolower($typeName);

        if ($typeName === 'tinyint' && str_contains(strtolower($fullType), 'tinyint(1)')) {
            return FieldType::Boolean;
        }

        return match ($typeName) {
            'int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'int2', 'int4', 'int8', 'serial', 'bigserial' => FieldType::Integer,
            'decimal', 'numeric', 'float', 'double', 'real', 'float4', 'float8', 'double precision', 'money' => FieldType::Decimal,
            'bool', 'boolean' => FieldType::Boolean,
            'date' => FieldType::Date,
            'datetime', 'timestamp', 'timestamptz', 'timestamp without time zone', 'timestamp with time zone' => FieldType::DateTime,
            'json', 'jsonb', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary', 'bytea', 'geometry', 'point', 'polygon' => null,
            default => FieldType::String,
        };
    }
}
