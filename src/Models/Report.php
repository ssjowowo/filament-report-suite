<?php

namespace Ssjowowo\FilamentReportSuite\Models;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Models\Concerns\IsShareable;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReport;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReportRegistry;

/**
 * @property int $id
 * @property string $panel
 * @property string|null $system_key
 * @property string $name
 * @property string|null $description
 * @property string $source
 * @property array<string, mixed> $definition
 */
class Report extends Model
{
    use IsShareable {
        scopeVisibleTo as scopeVisibleToOwnerOrRecipient;
    }

    protected $fillable = [
        'panel',
        'name',
        'description',
        'source',
        'definition',
    ];

    public function getTable(): string
    {
        return config('filament-report-suite.table_prefix').'reports';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'is_global' => 'boolean',
        ];
    }

    public function reportDefinition(): ReportDefinition
    {
        return ReportDefinition::fromArray([...$this->definition ?? [], 'source' => $this->source]);
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /**
     * The code-defined report this record was synced from, if it's still registered.
     */
    public function systemReport(): ?SystemReport
    {
        return $this->isSystem() ? app(SystemReportRegistry::class)->find($this->panel, (string) $this->system_key) : null;
    }

    /**
     * The name in the current language: system reports translate theirs.
     */
    public function displayName(): string
    {
        return $this->systemReport()?->name() ?? $this->name;
    }

    public function displayDescription(): ?string
    {
        return $this->isSystem() ? $this->systemReport()?->description() : $this->description;
    }

    /**
     * Reports the user owns, that are global or shared with them, and the system reports they may view.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, ?Model $user, ?string $panel = null): Builder
    {
        $panel ??= Filament::getCurrentOrDefaultPanel()->getId();
        $systemKeys = app(SystemReportRegistry::class)->visibleKeys($panel, $user);

        return $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $this->scopeVisibleToOwnerOrRecipient($query->whereNull($this->qualifyColumn('system_key')), $user))
            ->orWhere(fn (Builder $query) => $query
                ->where($this->qualifyColumn('panel'), $panel)
                ->whereIn($this->qualifyColumn('system_key'), $systemKeys)));
    }

    public function isVisibleTo(?Model $user): bool
    {
        if ($this->isSystem()) {
            $systemReport = $this->systemReport();

            return $user !== null && $systemReport !== null && $systemReport->canView($user);
        }

        return $this->isOwnedBy($user) || $this->is_global || ($user !== null && $this->shareFor($user) !== null);
    }

    public function isEditableBy(?Model $user): bool
    {
        return ! $this->isSystem() && $user !== null && ($this->isOwnedBy($user) || (bool) $this->shareFor($user)?->can_edit);
    }
}
