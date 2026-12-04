<?php

namespace Ssjowowo\FilamentReportSuite\Sharing;

use Filament\Facades\Filament;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;

/**
 * The users and roles that reports and dashboards can be shared with.
 */
class ShareRecipients
{
    /**
     * Memoized role keys of users, keyed by morph class and key.
     *
     * @var array<string, list<int|string>>
     */
    protected array $roleKeys = [];

    /**
     * @return class-string<Model>
     */
    public function userModel(): string
    {
        $model = config('filament-report-suite.sharing.user_model');

        if (is_string($model) && is_a($model, Model::class, true)) {
            return $model;
        }

        $provider = config('auth.guards.'.Filament::getAuthGuard().'.provider');
        $model = is_string($provider) ? config("auth.providers.{$provider}.model") : null;

        if (is_string($model) && is_a($model, Model::class, true)) {
            return $model;
        }

        throw new LogicException('Set `filament-report-suite.sharing.user_model` to share reports with users.');
    }

    /**
     * The role model, or null when sharing with roles isn't available.
     *
     * @return class-string<Model>|null
     */
    public function roleModel(): ?string
    {
        $model = config('filament-report-suite.sharing.role_model', 'auto');

        if ($model === 'auto') {
            $model = 'Spatie\\Permission\\Models\\Role';
        }

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            return null;
        }

        return method_exists($this->userModel(), $this->roleRelationship()) ? $model : null;
    }

    public function supportsRoles(): bool
    {
        return $this->roleModel() !== null;
    }

    public function roleRelationship(): string
    {
        return (string) config('filament-report-suite.sharing.role_relationship', 'roles');
    }

    /**
     * Keys of the roles the user has.
     *
     * @return list<int|string>
     */
    public function roleKeysFor(Model $user): array
    {
        if (! $this->supportsRoles()) {
            return [];
        }

        $cacheKey = $user->getMorphClass().':'.$user->getKey();

        if (array_key_exists($cacheKey, $this->roleKeys)) {
            return $this->roleKeys[$cacheKey];
        }

        $relation = $user->{$this->roleRelationship()}();

        if (! $relation instanceof Relation) {
            return $this->roleKeys[$cacheKey] = [];
        }

        $related = $relation->getRelated();

        return $this->roleKeys[$cacheKey] = $relation->pluck($related->getQualifiedKeyName())->values()->all();
    }

    /**
     * @return array<int|string, string>
     */
    public function searchUsers(string $search, ?Model $except = null): array
    {
        $model = $this->userModel();
        $query = $model::query();
        $columns = (array) config('filament-report-suite.sharing.user_search_columns', ['name', 'email']);

        $query->where(function ($query) use ($columns, $search): void {
            foreach ($columns as $column) {
                $query->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%');
            }
        });

        if ($except !== null) {
            $query->whereKeyNot($except->getKey());
        }

        return $query->limit(50)->get()->mapWithKeys(fn (Model $user): array => [$user->getKey() => $this->userLabel($user)])->all();
    }

    /**
     * @param  array<int|string>  $keys
     * @return array<int|string, string>
     */
    public function userLabels(array $keys): array
    {
        $model = $this->userModel();

        return $model::query()->whereKey($keys)->get()->mapWithKeys(fn (Model $user): array => [$user->getKey() => $this->userLabel($user)])->all();
    }

    public function userLabel(Model $user): string
    {
        if ($user instanceof HasName) {
            return $user->getFilamentName();
        }

        return (string) ($user->getAttribute('name') ?? $user->getAttribute('email') ?? $user->getKey());
    }

    /**
     * @return array<int|string, string>
     */
    public function roleOptions(): array
    {
        $model = $this->roleModel();

        if ($model === null) {
            return [];
        }

        $label = (string) config('filament-report-suite.sharing.role_label_attribute', 'name');

        return $model::query()->orderBy($label)->get()->mapWithKeys(fn (Model $role): array => [$role->getKey() => (string) $role->getAttribute($label)])->all();
    }

    public function flush(): void
    {
        $this->roleKeys = [];
    }
}
