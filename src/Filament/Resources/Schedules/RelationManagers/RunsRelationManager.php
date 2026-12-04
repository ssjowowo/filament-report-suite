<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\RelationManagers;

use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;

class RunsRelationManager extends RelationManager
{
    protected static string $relationship = 'runs';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('filament-report-suite::reports.schedules.runs');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('filament-report-suite::reports.schedules.run_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('filament-report-suite::reports.schedules.status'))
                    ->badge(),
                TextColumn::make('row_count')
                    ->label(__('filament-report-suite::reports.dashboards.rows'))
                    ->numeric()
                    ->placeholder('—'),
                TextColumn::make('message')
                    ->label(__('filament-report-suite::reports.schedules.message'))
                    ->wrap()
                    ->limit(200)
                    ->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('download')
                    ->label(__('filament-report-suite::reports.schedules.download'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (ScheduleRun $record): string => route('filament.'.$this->getOwnerRecord()->getAttribute('panel').'.report-suite.runs.download', ['run' => $record]))
                    ->visible(fn (ScheduleRun $record): bool => $record->hasFile()),
            ])
            ->emptyStateHeading(__('filament-report-suite::reports.schedules.no_runs'));
    }
}
