<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Schemas;

use Closure;
use DateTimeZone;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Ssjowowo\FilamentReportSuite\Definition\FilterOperator;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportType;
use Ssjowowo\FilamentReportSuite\Exports\ExportFormat;
use Ssjowowo\FilamentReportSuite\Exports\ReportExporter;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ParameterFields;
use Ssjowowo\FilamentReportSuite\Filament\Support\VisibleReports;
use Ssjowowo\FilamentReportSuite\Query\CompiledReport;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;
use Ssjowowo\FilamentReportSuite\Scheduling\ConditionType;
use Ssjowowo\FilamentReportSuite\Scheduling\EmailRecipients;
use Ssjowowo\FilamentReportSuite\Scheduling\Frequency;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleCondition;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleTiming;
use Ssjowowo\FilamentReportSuite\Scheduling\UrlGuard;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;

class ScheduleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('filament-report-suite::reports.schedules.sections.report'))
                ->schema([
                    Select::make('report_id')
                        ->label(__('filament-report-suite::reports.schedules.sections.report'))
                        ->options(fn (): array => VisibleReports::options())
                        ->in(fn (): array => array_keys(VisibleReports::all()))
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                            $report = VisibleReports::find($state);

                            if ($report === null) {
                                return;
                            }

                            $set('parameters', ParameterFields::defaults($report->reportDefinition()));

                            if (blank($get('name'))) {
                                $set('name', $report->displayName());
                            }
                        }),
                    TextInput::make('name')
                        ->label(__('filament-report-suite::reports.fields.name'))
                        ->required()
                        ->maxLength(255),
                    Select::make('format')
                        ->label(__('filament-report-suite::reports.schedules.format'))
                        ->options(fn (): array => collect(app(ReportExporter::class)->availableFormats())->mapWithKeys(fn (ExportFormat $format): array => [$format->value => $format->getLabel()])->all())
                        ->default(ExportFormat::Xlsx->value)
                        ->required(),
                    Toggle::make('is_active')
                        ->label(__('filament-report-suite::reports.schedules.is_active'))
                        ->default(true)
                        ->inline(false),
                ])
                ->columns(2),
            Section::make(__('filament-report-suite::reports.run.parameters_heading'))
                ->schema(fn (Get $get): array => [
                    Group::make(static::parameterFields($get('report_id')))
                        ->statePath('parameters')
                        ->columns(2),
                ])
                ->visible(fn (Get $get): bool => static::parameterFields($get('report_id')) !== [])
                ->key('parameters-section'),
            Section::make(__('filament-report-suite::reports.schedules.sections.timing'))
                ->schema([
                    Select::make('frequency')
                        ->label(__('filament-report-suite::reports.schedules.frequency'))
                        ->options(collect(Frequency::cases())->mapWithKeys(fn (Frequency $frequency): array => [$frequency->value => $frequency->getLabel()])->all())
                        ->default(Frequency::Weekly->value)
                        ->required()
                        ->live(),
                    TimePicker::make('time')
                        ->label(__('filament-report-suite::reports.schedules.time'))
                        ->seconds(false)
                        ->default('08:00')
                        ->required(fn (Get $get): bool => static::frequency($get)?->needsTime() ?? false)
                        ->visible(fn (Get $get): bool => static::frequency($get)?->needsTime() ?? false),
                    Select::make('day_of_week')
                        ->label(__('filament-report-suite::reports.schedules.day_of_week'))
                        ->options(static::weekdayOptions())
                        ->default(1)
                        ->required(fn (Get $get): bool => static::frequency($get) === Frequency::Weekly)
                        ->visible(fn (Get $get): bool => static::frequency($get) === Frequency::Weekly),
                    Select::make('day_of_month')
                        ->label(__('filament-report-suite::reports.schedules.day_of_month'))
                        ->options(array_combine(range(1, 28), array_map(strval(...), range(1, 28))))
                        ->default(1)
                        ->required(fn (Get $get): bool => static::frequency($get) === Frequency::Monthly)
                        ->visible(fn (Get $get): bool => static::frequency($get) === Frequency::Monthly),
                    TextInput::make('cron')
                        ->label(__('filament-report-suite::reports.schedules.cron'))
                        ->helperText(__('filament-report-suite::reports.schedules.cron_help'))
                        ->placeholder('0 8 * * 1-5')
                        ->required(fn (Get $get): bool => static::frequency($get) === Frequency::Custom)
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && ! ScheduleTiming::isValidCron((string) $value)) {
                                $fail(__('filament-report-suite::reports.schedules.errors.invalid_cron'));
                            }
                        })
                        ->visible(fn (Get $get): bool => static::frequency($get) === Frequency::Custom),
                    Select::make('timezone')
                        ->label(__('filament-report-suite::reports.schedules.timezone'))
                        ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                        ->default(fn (): string => static::defaultTimezone())
                        ->searchable()
                        ->required(),
                ])
                ->columns(3),
            Section::make(__('filament-report-suite::reports.schedules.sections.condition'))
                ->description(__('filament-report-suite::reports.schedules.condition_help'))
                ->schema([
                    Select::make('condition.type')
                        ->label(__('filament-report-suite::reports.schedules.send'))
                        ->options(collect(ConditionType::cases())->mapWithKeys(fn (ConditionType $type): array => [$type->value => $type->getLabel()])->all())
                        ->default(ConditionType::Always->value)
                        ->formatStateUsing(fn (?string $state): string => $state ?? ConditionType::Always->value)
                        ->required()
                        ->live(),
                    Select::make('condition.column')
                        ->label(__('filament-report-suite::reports.fields.column'))
                        ->options(fn (Get $get): array => static::totalOptions($get('report_id')))
                        ->required(fn (Get $get): bool => $get('condition.type') === ConditionType::Total->value)
                        ->visible(fn (Get $get): bool => $get('condition.type') === ConditionType::Total->value),
                    Select::make('condition.operator')
                        ->label(__('filament-report-suite::reports.fields.operator'))
                        ->options(collect(ScheduleCondition::OPERATORS)->mapWithKeys(fn (FilterOperator $operator): array => [$operator->value => $operator->getLabel()])->all())
                        ->default(FilterOperator::GreaterThan->value)
                        ->required(fn (Get $get): bool => static::hasCondition($get))
                        ->visible(fn (Get $get): bool => static::hasCondition($get)),
                    TextInput::make('condition.value')
                        ->label(__('filament-report-suite::reports.fields.value'))
                        ->numeric()
                        ->required(fn (Get $get): bool => static::hasCondition($get))
                        ->visible(fn (Get $get): bool => static::hasCondition($get)),
                ])
                ->columns(4),
            Section::make(__('filament-report-suite::reports.schedules.sections.delivery'))
                ->description(__('filament-report-suite::reports.schedules.delivery_help'))
                ->schema([
                    Select::make('recipients.users')
                        ->label(__('filament-report-suite::reports.schedules.recipient_users'))
                        ->multiple()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => app(ShareRecipients::class)->searchUsers($search))
                        ->getOptionLabelsUsing(fn (array $values): array => app(ShareRecipients::class)->userLabels($values))
                        ->columnSpanFull(),
                    TagsInput::make('recipients.emails')
                        ->label(__('filament-report-suite::reports.schedules.recipient_emails'))
                        ->helperText(fn (): string => __('filament-report-suite::reports.schedules.recipient_emails_help', [
                            'domains' => implode(', ', app(EmailRecipients::class)->allowedDomains()),
                        ]))
                        ->placeholder('name@example.com')
                        ->nestedRecursiveRules([
                            fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (! is_string($value) || ! app(EmailRecipients::class)->isAllowedEmail($value)) {
                                    $fail(__('filament-report-suite::reports.schedules.errors.email_not_allowed', ['email' => (string) $value]));
                                }
                            },
                        ])
                        ->visible(fn (): bool => app(EmailRecipients::class)->allowsExternalEmails())
                        ->columnSpanFull(),
                    Toggle::make('notify_in_app')
                        ->label(__('filament-report-suite::reports.schedules.notify_in_app'))
                        ->helperText(__('filament-report-suite::reports.schedules.notify_in_app_help'))
                        ->default(true)
                        ->columnSpanFull(),
                    TextInput::make('webhook_url')
                        ->label(__('filament-report-suite::reports.schedules.webhook_url'))
                        ->url()
                        ->maxLength(2000)
                        ->rule(static::urlRule()),
                    TextInput::make('webhook_secret')
                        ->label(__('filament-report-suite::reports.schedules.webhook_secret'))
                        ->helperText(fn (?Model $record): string => filled($record?->getAttribute('webhook_secret'))
                            ? __('filament-report-suite::reports.schedules.webhook_secret_set')
                            : __('filament-report-suite::reports.schedules.webhook_secret_help'))
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        ->afterStateHydrated(fn (TextInput $component) => $component->state(null))
                        ->dehydrated(fn (mixed $state): bool => filled($state)),
                    TextInput::make('slack_webhook_url')
                        ->label(__('filament-report-suite::reports.schedules.slack_webhook_url'))
                        ->url()
                        ->maxLength(2000)
                        ->rule(static::urlRule())
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    /**
     * @return array<Component|Field>
     */
    protected static function parameterFields(mixed $reportId): array
    {
        $report = VisibleReports::find($reportId);

        return $report === null ? [] : ParameterFields::make($report->reportDefinition());
    }

    /**
     * Columns of the report with a total that alerts can check, keyed by column key.
     *
     * @return array<string, string>
     */
    protected static function totalOptions(mixed $reportId): array
    {
        $report = VisibleReports::find($reportId);

        if ($report === null) {
            return [];
        }

        $definition = $report->reportDefinition();

        if ($definition->type === ReportType::Pivot) {
            $aggregate = $definition->aggregates[0] ?? null;

            return $aggregate === null ? [] : [$aggregate->key => __('filament-report-suite::reports.values.total')];
        }

        try {
            $result = app(ReportCompiler::class)->compile($definition);
        } catch (InvalidReportDefinition) {
            return [];
        }

        $columns = array_filter($result->columns(), fn (ResultColumn $column): bool => $column->isNumeric() && match ($definition->type) {
            ReportType::Summary => str_starts_with($column->alias, 'a_'),
            default => $result instanceof CompiledReport && $column->total !== null,
        });

        return collect($columns)->mapWithKeys(fn (ResultColumn $column): array => [(string) $column->key => $column->label])->all();
    }

    protected static function frequency(Get $get): ?Frequency
    {
        $frequency = $get('frequency');

        return $frequency instanceof Frequency ? $frequency : Frequency::tryFrom((string) $frequency);
    }

    protected static function hasCondition(Get $get): bool
    {
        return in_array($get('condition.type'), [ConditionType::RowCount->value, ConditionType::Total->value], true);
    }

    /**
     * @return array<int, string>
     */
    protected static function weekdayOptions(): array
    {
        $options = [];

        foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
            $options[$day] = Carbon::now()->startOfWeek()->addDays(($day + 6) % 7)->translatedFormat('l');
        }

        return $options;
    }

    protected static function defaultTimezone(): string
    {
        $user = Filament::auth()->user();
        $timezone = $user instanceof Model ? $user->getAttribute('timezone') : null;

        return is_string($timezone) && in_array($timezone, DateTimeZone::listIdentifiers(), true) ? $timezone : (string) config('app.timezone', 'UTC');
    }

    protected static function urlRule(): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && ! app(UrlGuard::class)->isAllowed((string) $value)) {
                $fail(__('filament-report-suite::reports.schedules.errors.url_not_allowed'));
            }
        };
    }
}
