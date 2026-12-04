<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\DashboardResource;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;

class DashboardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('shares'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('filament-report-suite::reports.fields.name'))
                    ->description(fn (Dashboard $record): ?string => $record->description)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('widgets')
                    ->label(__('filament-report-suite::reports.dashboards.widgets'))
                    ->state(fn (Dashboard $record): int => count($record->dashboardWidgets())),
                TextColumn::make('access')
                    ->label(__('filament-report-suite::reports.sharing.access'))
                    ->badge()
                    ->state(fn (Dashboard $record): array => static::accessBadges($record))
                    ->color(fn (string $state): string => match ($state) {
                        __('filament-report-suite::reports.sharing.badges.global') => 'success',
                        __('filament-report-suite::reports.sharing.badges.shared'), __('filament-report-suite::reports.sharing.badges.shared_with_you') => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('updated_at')
                    ->label(__('filament-report-suite::reports.fields.updated_at'))
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->recordUrl(fn (Dashboard $record): string => DashboardResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    ShareAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('filament-report-suite::reports.dashboards.empty_heading'))
            ->emptyStateDescription(__('filament-report-suite::reports.dashboards.empty_description'));
    }

    /**
     * @return list<string>
     */
    protected static function accessBadges(Dashboard $record): array
    {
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
}
