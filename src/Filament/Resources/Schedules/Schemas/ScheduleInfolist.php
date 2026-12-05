<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleDescription;

class ScheduleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextEntry::make('report.name')
                        ->label(__('filament-report-suite::reports.schedules.sections.report'))
                        ->state(fn (ReportSchedule $record): string => $record->report->displayName())
                        ->url(fn (ReportSchedule $record): string => ReportResource::getUrl('run', ['record' => $record->report])),
                    TextEntry::make('frequency')
                        ->label(__('filament-report-suite::reports.schedules.frequency'))
                        ->state(fn (ReportSchedule $record): string => ScheduleDescription::timing($record)),
                    TextEntry::make('condition')
                        ->label(__('filament-report-suite::reports.schedules.send'))
                        ->state(fn (ReportSchedule $record): string => ScheduleDescription::condition($record)),
                    TextEntry::make('recipients')
                        ->label(__('filament-report-suite::reports.schedules.sections.delivery'))
                        ->state(fn (ReportSchedule $record): string => ScheduleDescription::delivery($record)),
                    TextEntry::make('next_run_at')
                        ->label(__('filament-report-suite::reports.schedules.next_run_at'))
                        ->dateTime(timezone: fn (ReportSchedule $record): string => $record->timezone)
                        ->placeholder('—'),
                    IconEntry::make('is_active')
                        ->label(__('filament-report-suite::reports.schedules.is_active'))
                        ->boolean(),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ]);
    }
}
