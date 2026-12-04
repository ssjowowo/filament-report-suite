<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Actions\RunScheduleAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleDescription;

class SchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['report', 'runs' => fn ($query) => $query->latest()->limit(1)]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('filament-report-suite::reports.fields.name'))
                    ->description(fn (ReportSchedule $record): string => $record->report->displayName())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('frequency')
                    ->label(__('filament-report-suite::reports.schedules.frequency'))
                    ->state(fn (ReportSchedule $record): string => ScheduleDescription::timing($record)),
                TextColumn::make('delivery')
                    ->label(__('filament-report-suite::reports.schedules.sections.delivery'))
                    ->state(fn (ReportSchedule $record): string => ScheduleDescription::delivery($record))
                    ->toggleable(),
                TextColumn::make('last_status')
                    ->label(__('filament-report-suite::reports.schedules.last_run'))
                    ->badge()
                    ->state(fn (ReportSchedule $record) => $record->runs->first()?->status)
                    ->placeholder('—'),
                TextColumn::make('next_run_at')
                    ->label(__('filament-report-suite::reports.schedules.next_run_at'))
                    ->since()
                    ->sortable()
                    ->placeholder('—'),
                ToggleColumn::make('is_active')
                    ->label(__('filament-report-suite::reports.schedules.is_active')),
            ])
            ->defaultSort('next_run_at')
            ->recordUrl(fn (ReportSchedule $record): string => ScheduleResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    RunScheduleAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('filament-report-suite::reports.schedules.empty_heading'))
            ->emptyStateDescription(__('filament-report-suite::reports.schedules.empty_description'));
    }
}
