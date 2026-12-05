<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Ssjowowo\FilamentReportSuite\Dashboards\DashboardWidget;
use Ssjowowo\FilamentReportSuite\Dashboards\WidgetDisplay;
use Ssjowowo\FilamentReportSuite\Filament\Support\VisibleReports;
use Ssjowowo\FilamentReportSuite\Models\Report;

class DashboardForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextInput::make('name')
                        ->label(__('filament-report-suite::reports.fields.name'))
                        ->required()
                        ->maxLength(255),
                    Textarea::make('description')
                        ->label(__('filament-report-suite::reports.fields.description'))
                        ->rows(2),
                ]),
            Repeater::make('widgets')
                ->label(__('filament-report-suite::reports.dashboards.widgets'))
                ->schema([
                    Select::make('report_id')
                        ->label(__('filament-report-suite::reports.schedules.sections.report'))
                        ->options(fn (): array => array_map(fn (Report $report): string => $report->displayName(), static::reports()))
                        ->in(fn (): array => array_keys(static::reports()))
                        ->searchable()
                        ->required()
                        ->live()
                        ->columnSpan(2),
                    Select::make('display')
                        ->label(__('filament-report-suite::reports.dashboards.display'))
                        ->options(fn (Get $get): array => static::displayOptions($get('report_id')))
                        ->in(fn (Get $get): array => array_keys(static::displayOptions($get('report_id'))))
                        ->default(WidgetDisplay::Table->value)
                        ->required()
                        ->live(),
                    Toggle::make('full_width')
                        ->label(__('filament-report-suite::reports.dashboards.full_width'))
                        ->inline(false),
                    TextInput::make('heading')
                        ->label(__('filament-report-suite::reports.dashboards.heading'))
                        ->placeholder(fn (Get $get): ?string => (static::reports()[(int) $get('report_id')] ?? null)?->displayName())
                        ->columnSpan(2),
                    TextInput::make('rows')
                        ->label(__('filament-report-suite::reports.dashboards.rows'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(DashboardWidget::DEFAULT_ROWS)
                        ->visible(fn (Get $get): bool => $get('display') === WidgetDisplay::Table->value),
                ])
                ->columns(4)
                ->defaultItems(0)
                ->reorderable()
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => filled($state['heading'] ?? null)
                    ? $state['heading']
                    : (static::reports()[(int) ($state['report_id'] ?? 0)] ?? null)?->displayName())
                ->addActionLabel(__('filament-report-suite::reports.dashboards.add_widget'))
                ->columnSpanFull(),
        ]);
    }

    /**
     * @return array<int, Report>
     */
    protected static function reports(): array
    {
        return VisibleReports::all();
    }

    /**
     * Ways the report can be shown: as a chart only when it has one.
     *
     * @return array<string, string>
     */
    protected static function displayOptions(mixed $reportId): array
    {
        $report = static::reports()[(int) $reportId] ?? null;

        return collect(WidgetDisplay::cases())
            ->reject(fn (WidgetDisplay $display): bool => $display === WidgetDisplay::Chart && $report?->reportDefinition()->chart === null)
            ->mapWithKeys(fn (WidgetDisplay $display): array => [$display->value => $display->getLabel()])
            ->all();
    }
}
