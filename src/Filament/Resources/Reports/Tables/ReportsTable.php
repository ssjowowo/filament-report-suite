<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Definition\ReportType;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ReplicateReportAction;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;

class ReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['owner', 'shares']))
            ->columns([
                TextColumn::make('name')
                    ->label(__('filament-report-suite::reports.fields.name'))
                    ->formatStateUsing(fn (Report $record): string => $record->displayName())
                    ->description(fn (Report $record): ?string => $record->displayDescription())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('filament-report-suite::reports.fields.type'))
                    ->state(fn (Report $record): string => $record->reportDefinition()->type->getLabel()),
                TextColumn::make('source')
                    ->label(__('filament-report-suite::reports.fields.source'))
                    ->formatStateUsing(fn (string $state): string => app(SourceRegistry::class)->find($state)?->label() ?? $state),
                TextColumn::make('access')
                    ->label(__('filament-report-suite::reports.sharing.access'))
                    ->badge()
                    ->state(fn (Report $record): array => static::accessBadges($record))
                    ->color(fn (string $state): string => match ($state) {
                        __('filament-report-suite::reports.sharing.badges.system') => 'info',
                        __('filament-report-suite::reports.sharing.badges.global') => 'success',
                        __('filament-report-suite::reports.sharing.badges.shared') => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('owner')
                    ->label(__('filament-report-suite::reports.fields.owner'))
                    ->state(fn (Report $record): ?string => static::ownerLabel($record))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('filament-report-suite::reports.fields.updated_at'))
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('filament-report-suite::reports.fields.type'))
                    ->options(collect(ReportType::cases())->mapWithKeys(fn (ReportType $type): array => [$type->value => $type->getLabel()])->all())
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null)
                        ? ($data['value'] === ReportType::Table->value
                            ? $query->where(fn ($query) => $query->whereNull('definition->type')->orWhere('definition->type', ReportType::Table->value))
                            : $query->where('definition->type', $data['value']))
                        : $query),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (Report $record): string => ReportResource::getUrl('run', ['record' => $record]))
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    ShareAction::make(),
                    ReplicateReportAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('filament-report-suite::reports.list.empty_heading'))
            ->emptyStateDescription(__('filament-report-suite::reports.list.empty_description'));
    }

    /**
     * @return list<string>
     */
    protected static function accessBadges(Report $record): array
    {
        if ($record->isSystem()) {
            return [__('filament-report-suite::reports.sharing.badges.system')];
        }

        $user = Filament::auth()->user();
        $badges = [];

        if ($record->is_global) {
            $badges[] = __('filament-report-suite::reports.sharing.badges.global');
        }

        if ($record->shares->isNotEmpty()) {
            $badges[] = $record->isOwnedBy($user instanceof Model ? $user : null)
                ? __('filament-report-suite::reports.sharing.badges.shared')
                : __('filament-report-suite::reports.sharing.badges.shared_with_you');
        }

        return $badges === [] ? [__('filament-report-suite::reports.sharing.badges.private')] : $badges;
    }

    protected static function ownerLabel(Report $record): ?string
    {
        $owner = $record->owner;

        return $owner instanceof Model ? app(ShareRecipients::class)->userLabel($owner) : null;
    }
}
