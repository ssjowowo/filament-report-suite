<?php

namespace Ssjowowo\FilamentReportSuite\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Ssjowowo\FilamentReportSuite\Models\Share;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;

/**
 * Ownership and sharing of reports and dashboards: private to the owner unless global or shared with users or roles.
 *
 * @property string|null $owner_type
 * @property int|string|null $owner_id
 * @property bool $is_global
 */
trait IsShareable
{
    /**
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphMany<Share, $this>
     */
    public function shares(): MorphMany
    {
        return $this->morphMany(Share::class, 'shareable');
    }

    public function isOwnedBy(?Model $user): bool
    {
        return $user !== null
            && $this->owner_type === $user->getMorphClass()
            && (string) $this->owner_id === (string) $user->getKey();
    }

    /**
     * Records the user owns, that are global, or that are shared with them or one of their roles.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, ?Model $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query
                ->where(fn (Builder $query) => $this->whereOwnedBy($query, $user))
                ->orWhere($this->qualifyColumn('is_global'), true)
                ->orWhereHas('shares', fn (Builder $query) => $this->whereSharedWith($query, $user));
        });
    }

    /**
     * Records the user may change: their own and those shared with them for editing.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeEditableBy(Builder $query, ?Model $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query
                ->where(fn (Builder $query) => $this->whereOwnedBy($query, $user))
                ->orWhereHas('shares', fn (Builder $query) => $this->whereSharedWith($query, $user)->where('can_edit', true));
        });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOwnedBy(Builder $query, ?Model $user): Builder
    {
        return $user === null ? $query->whereRaw('1 = 0') : $this->whereOwnedBy($query, $user);
    }

    /**
     * Records shared with the user or one of their roles, that they don't own.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSharedWith(Builder $query, ?Model $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereNot(fn (Builder $query) => $this->whereOwnedBy($query, $user))
            ->whereHas('shares', fn (Builder $query) => $this->whereSharedWith($query, $user));
    }

    public function isVisibleTo(?Model $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->isOwnedBy($user) || $this->is_global || $this->shareFor($user) !== null;
    }

    public function isEditableBy(?Model $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->isOwnedBy($user) || (bool) $this->shareFor($user)?->can_edit;
    }

    /**
     * The share that gives the user the most access, if any.
     */
    public function shareFor(Model $user): ?Share
    {
        /** @var Share|null */
        return $this->whereSharedWith($this->shares()->getQuery(), $user)->orderByDesc('can_edit')->first();
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    protected function whereOwnedBy(Builder $query, Model $user): Builder
    {
        return $query
            ->where($this->qualifyColumn('owner_type'), $user->getMorphClass())
            ->where($this->qualifyColumn('owner_id'), $user->getKey());
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    protected function whereSharedWith(Builder $query, Model $user): Builder
    {
        $recipients = app(ShareRecipients::class);
        $roleModel = $recipients->roleModel();
        $roleKeys = $recipients->roleKeysFor($user);

        return $query->where(function (Builder $query) use ($user, $roleModel, $roleKeys): void {
            $query->where(fn (Builder $query) => $query
                ->where('recipient_type', $user->getMorphClass())
                ->where('recipient_id', $user->getKey()));

            if ($roleModel !== null && $roleKeys !== []) {
                $query->orWhere(fn (Builder $query) => $query
                    ->where('recipient_type', (new $roleModel)->getMorphClass())
                    ->whereIn('recipient_id', $roleKeys));
            }
        });
    }
}
