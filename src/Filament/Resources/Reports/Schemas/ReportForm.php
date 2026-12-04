<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas;

use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Component as LivewireComponent;
use Ssjowowo\FilamentReportSuite\Definition\AggregateFunction;
use Ssjowowo\FilamentReportSuite\Definition\CalculationDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ChartType;
use Ssjowowo\FilamentReportSuite\Definition\DateBucket;
use Ssjowowo\FilamentReportSuite\Definition\DatePeriod;
use Ssjowowo\FilamentReportSuite\Definition\FilterMatch;
use Ssjowowo\FilamentReportSuite\Definition\FilterOperator;
use Ssjowowo\FilamentReportSuite\Definition\FilterValueKind;
use Ssjowowo\FilamentReportSuite\Definition\FormattingRule;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportType;
use Ssjowowo\FilamentReportSuite\Definition\RuleColor;
use Ssjowowo\FilamentReportSuite\Definition\SortDirection;
use Ssjowowo\FilamentReportSuite\Expressions\FormulaFields;
use Ssjowowo\FilamentReportSuite\Expressions\FormulaSnippets;
use Ssjowowo\FilamentReportSuite\Expressions\InvalidExpression;
use Ssjowowo\FilamentReportSuite\Query\FieldRef;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;
use Ssjowowo\FilamentReportSuite\Sources\Source;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;

/**
 * The report builder: every setting on one page, beside a live preview of the results.
 */
class ReportForm
{
    /**
     * Resolved fields of the current request, keyed by source, calculations and path.
     *
     * @var array<string, FieldRef|null>
     */
    protected static array $resolvedFields = [];

    /**
     * @return list<Component>
     */
    public static function components(): array
    {
        return [
            Grid::make(['default' => 1, 'xl' => 12])
                ->schema([
                    Group::make([
                        static::detailsSection(),
                        static::layoutSection(),
                        static::filtersSection(),
                        static::sortingSection(),
                        static::calculationsSection(),
                        static::presentationSection(),
                    ])->columnSpan(['default' => 1, 'xl' => 5, '2xl' => 4]),
                    static::previewSection()
                        ->columnSpan(['default' => 1, 'xl' => 7, '2xl' => 8]),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Stays in view beside the settings on wide screens, and updates as they change.
     */
    protected static function previewSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.preview'))
            ->key('preview')
            ->icon(Heroicon::OutlinedEye)
            ->compact()
            ->afterHeader([
                Action::make('refreshPreview')
                    ->label(__('filament-report-suite::reports.preview.refresh'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->link()
                    ->action(fn (): null => null),
            ])
            ->schema([
                View::make('filament-report-suite::preview')
                    ->viewData(fn (LivewireComponent $livewire): array => [
                        'preview' => ReportPreview::fromFormData(static::formData($livewire)),
                    ]),
            ])
            ->extraAttributes(['style' => 'position: sticky; top: 5rem; max-height: calc(100vh - 11rem); overflow-y: auto;']);
    }

    protected static function detailsSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.details'))
            ->key('details')
            ->icon(Heroicon::OutlinedDocumentText)
            ->compact()
            ->collapsible()
            ->columns(2)
            ->schema([
                TextInput::make('name')
                    ->label(__('filament-report-suite::reports.fields.name'))
                    ->required()
                    ->maxLength(255),
                Textarea::make('description')
                    ->label(__('filament-report-suite::reports.fields.description'))
                    ->rows(2)
                    ->columnSpanFull(),
                Select::make('source')
                    ->label(__('filament-report-suite::reports.fields.source'))
                    ->helperText(__('filament-report-suite::reports.help.source'))
                    ->options(fn (): array => collect(static::registry()->accessible())->map(fn (Source $source): string => $source->label())->all())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        foreach (['calculations', 'columns', 'groups', 'aggregates', 'filters', 'sorts', 'formatting'] as $key) {
                            $set($key, []);
                        }

                        $set('pivot_column', ['field' => null, 'bucket' => null]);
                        $set('pivot_aggregate', ['function' => AggregateFunction::Count->value, 'field' => null]);
                    }),
                ToggleButtons::make('type')
                    ->label(__('filament-report-suite::reports.fields.type'))
                    ->options(collect(ReportType::cases())->mapWithKeys(fn (ReportType $type): array => [$type->value => $type->getLabel()])->all())
                    ->helperText(fn (Get $get): ?string => ReportType::tryFrom((string) $get('type'))?->getDescription())
                    ->default(ReportType::Table->value)
                    ->required()
                    ->inline()
                    ->grouped()
                    ->live()
                    ->columnSpanFull(),
            ]);
    }

    protected static function calculationsSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.calculations'))
            ->key('calculations')
            ->description(__('filament-report-suite::reports.help.calculations_step'))
            ->icon(Heroicon::OutlinedCalculator)
            ->compact()
            ->collapsible()
            ->collapsed(fn (Get $get): bool => blank($get('calculations')))
            ->schema([
                Section::make(__('filament-report-suite::reports.formulas.help_heading'))
                    ->key('formula-help')
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->compact()
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        View::make('filament-report-suite::formula-help'),
                    ]),
                Repeater::make('calculations')
                    ->hiddenLabel()
                    ->schema([
                        Hidden::make('key')->default(fn (): string => static::newKey()),
                        Hidden::make('cursor')->dehydrated(false),
                        TextInput::make('label')
                            ->label(__('filament-report-suite::reports.fields.name'))
                            ->required()
                            ->live(onBlur: true),
                        Grid::make(2)->schema([
                            Select::make('insert_formula')
                                ->label(__('filament-report-suite::reports.formulas.insert_formula'))
                                ->placeholder(__('filament-report-suite::reports.formulas.insert_formula_placeholder'))
                                ->options(fn (): array => FormulaSnippets::options())
                                ->searchable()
                                ->dehydrated(false)
                                ->live()
                                ->afterStateUpdated(fn (Set $set, Get $get, Component $component, ?string $state) => static::insertIntoFormula($set, $get, $component, 'insert_formula', $state === null ? null : FormulaSnippets::formula($state))),
                            Select::make('insert_field')
                                ->label(__('filament-report-suite::reports.formulas.insert_field'))
                                ->placeholder(__('filament-report-suite::reports.formulas.insert_field_placeholder'))
                                ->options(fn (Component $component): array => static::formulaFieldOptions($component))
                                ->searchable()
                                ->dehydrated(false)
                                ->live()
                                ->afterStateUpdated(fn (Set $set, Get $get, Component $component, ?string $state) => static::insertIntoFormula($set, $get, $component, 'insert_field', $state)),
                        ]),
                        Textarea::make('expression')
                            ->label(__('filament-report-suite::reports.fields.expression'))
                            ->helperText(__('filament-report-suite::reports.help.expression'))
                            ->placeholder(fn (): string => (string) FormulaSnippets::formula('multiply'))
                            ->rows(2)
                            ->required()
                            ->live(debounce: 700)
                            ->extraInputAttributes(fn (Component $component): array => static::formulaCursorAttributes($component))
                            ->rule(fn (Component $component): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($component): void {
                                $key = $component->getContainer()->getComponent(fn (Component $sibling): bool => $sibling instanceof Hidden)?->getState();
                                $error = static::calculationError($component, (string) $key, (string) $value);

                                if ($error !== null) {
                                    $fail($error);
                                }
                            }),
                        Text::make(fn (Get $get, Component $component): string => static::calculationSample($component, (string) $get('key'), (string) $get('expression'))['text'])
                            ->color(fn (Get $get, Component $component): string => static::calculationError($component, (string) $get('key'), (string) $get('expression')) === null ? 'gray' : 'danger')
                            ->visible(fn (Get $get): bool => filled($get('expression'))),
                    ])
                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                    ->collapsible()
                    ->defaultItems(0)
                    ->deleteAction(fn (Action $action): Action => $action
                        ->disabled(fn (array $arguments, Repeater $component): bool => static::calculationUsages($component, $arguments) !== [])
                        ->tooltip(fn (array $arguments, Repeater $component): ?string => ($usages = static::calculationUsages($component, $arguments)) === []
                            ? null
                            : __('filament-report-suite::reports.calculations.in_use', ['places' => implode(', ', $usages)])))
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_calculation')),
            ]);
    }

    /**
     * Where the report uses a calculated field, as the names of the parts of the form it's used in.
     * Only the parts that the report's current type uses count, so leftovers from another type don't
     * stop the calculated field from being deleted.
     *
     * @param  array<string, mixed>  $arguments  The repeater item action's arguments.
     * @return list<string>
     */
    protected static function calculationUsages(Repeater $repeater, array $arguments): array
    {
        $key = $repeater->getRawItemState((string) ($arguments['item'] ?? ''))['key'] ?? null;

        if (blank($key)) {
            return [];
        }

        $data = static::formData($repeater->getLivewire());
        $path = CalculationDefinition::PATH_PREFIX.$key;

        $places = match (ReportType::tryFrom((string) ($data['type'] ?? '')) ?? ReportType::Table) {
            ReportType::Table => ['columns' => 'fields.columns'],
            ReportType::Summary => ['groups' => 'fields.groups', 'aggregates' => 'fields.aggregates'],
            ReportType::Pivot => ['groups' => 'fields.rows', 'pivot_column' => 'fields.pivot_column', 'pivot_aggregate' => 'fields.pivot_value'],
        } + ['filters' => 'steps.filters', 'sorts' => 'steps.sorting'];

        $usages = [];

        foreach ($places as $field => $label) {
            $found = false;
            $state = $data[$field] ?? null;

            if (is_array($state)) {
                array_walk_recursive($state, function (mixed $value) use ($path, &$found): void {
                    $found = $found || $value === $path;
                });
            }

            if ($found) {
                $usages[] = __("filament-report-suite::reports.{$label}");
            }
        }

        return $usages;
    }

    /**
     * Fields to insert into a formula, grouped like the field pickers, keyed by how they're written in a formula.
     *
     * @return array<string, array<string, string>>
     */
    protected static function formulaFieldOptions(Component $component): array
    {
        $source = static::source($component);

        if ($source === null) {
            return [];
        }

        $fields = FormulaFields::forSource($source->key);
        $options = [];

        foreach (static::registry()->fieldOptions($source) as $group => $groupOptions) {
            foreach ($groupOptions as $path => $label) {
                $options[$group][$fields->reference($path)] = $label;
            }
        }

        return $options;
    }

    /**
     * Inserts text into the formula where the cursor is, then selects the next placeholder (or puts the
     * cursor after the text) in the browser, and clears the picker the text came from.
     */
    protected static function insertIntoFormula(Set $set, Get $get, Component $component, string $picker, ?string $text): void
    {
        if (blank($text)) {
            return;
        }

        [$start, $end] = array_pad(array_map(intval(...), array_filter(explode(',', (string) $get('cursor')), is_numeric(...))), 2, null);
        $source = static::formData($component->getLivewire())['source'] ?? null;

        $result = FormulaFields::forSource(is_string($source) ? $source : null)
            ->insert((string) $get('expression'), $text, $start, $end ?? $start);

        $set('expression', $result['expression']);
        $set('cursor', "{$result['start']},{$result['end']}");
        $set($picker, null);

        $component->getLivewire()->dispatch(
            'report-suite-formula-selection',
            path: $component->getContainer()->getStatePath().'.expression',
            start: $result['start'],
            end: $result['end'],
        );
    }

    /**
     * Keeps the formula's cursor position in the form state, so pickers insert where the cursor is,
     * selects a whole field name or placeholder when it's clicked, and moves the cursor when a picker
     * has inserted something.
     *
     * @return array<string, string>
     */
    protected static function formulaCursorAttributes(Component $component): array
    {
        $cursorPath = Js::from($component->getContainer()->getStatePath().'.cursor');
        $expressionPath = Js::from($component->getContainer()->getStatePath().'.expression');
        $remember = "\$wire.\$set({$cursorPath}, \$el.selectionStart + ',' + \$el.selectionEnd, false)";

        // Clicking inside a `[...]` reference selects all of it, so a picker replaces it as a whole.
        // The scripts can't contain double quotes, as the attributes are rendered without escaping (39 is a single quote).
        $selectReference = <<<'JS'
            (() => {
                const value = $el.value, position = $el.selectionStart;
                if (position !== $el.selectionEnd) return;
                let quoted = false;
                for (let index = 0; index < value.length; index++) {
                    if (value.charCodeAt(index) === 39) { quoted = ! quoted; continue; }
                    if (quoted || value[index] !== '[') continue;
                    const close = value.indexOf(']', index);
                    if (close === -1) return;
                    if (position > index && position <= close) { $el.setSelectionRange(index, close + 1); return; }
                    index = close;
                }
            })()
            JS;

        return [
            'x-on:keyup' => $remember,
            'x-on:click' => "{$selectReference}; {$remember}",
            'x-on:select' => $remember,
            'x-on:input' => $remember,
            'x-on:report-suite-formula-selection.window' => "if (\$event.detail.path === {$expressionPath}) { setTimeout(() => { \$el.focus(); \$el.setSelectionRange(\$event.detail.start, \$event.detail.end); {$remember} }, 50) }",
        ];
    }

    /**
     * The calculated field's first few values, or what's wrong with its formula.
     *
     * @return array{text: string, color: string}
     */
    protected static function calculationSample(Component $component, string $key, string $expression): array
    {
        $error = static::calculationError($component, $key, $expression);

        if ($error !== null) {
            return ['text' => $error, 'color' => 'danger'];
        }

        $definition = static::draftDefinition($component);

        if ($definition === null || blank($key)) {
            return ['text' => '', 'color' => 'gray'];
        }

        try {
            $result = app(ReportCompiler::class)->compile(ReportDefinition::fromArray([
                'source' => $definition->source,
                'calculations' => array_map(fn (CalculationDefinition $calculation): array => $calculation->toArray(), $definition->calculations),
                'columns' => [['field' => CalculationDefinition::PATH_PREFIX.$key]],
            ]));

            $column = $result->columns()[0];
            $values = [];

            foreach ($result->rows(3) as $row) {
                $values[] = $column->display($row[$column->alias] ?? null) ?? '—';
            }
        } catch (\Throwable $exception) {
            report($exception);

            return ['text' => __('filament-report-suite::reports.formulas.sample_failed'), 'color' => 'danger'];
        }

        return $values === []
            ? ['text' => __('filament-report-suite::reports.formulas.sample_empty'), 'color' => 'gray']
            : ['text' => __('filament-report-suite::reports.formulas.sample', ['values' => implode(' · ', $values)]), 'color' => 'gray'];
    }

    protected static function layoutSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.layout'))
            ->key('layout')
            ->icon(Heroicon::OutlinedTableCells)
            ->compact()
            ->collapsible()
            ->schema([
                Repeater::make('columns')
                    ->label(__('filament-report-suite::reports.fields.columns'))
                    ->schema([
                        Hidden::make('key')->default(fn (): string => static::newKey()),
                        static::fieldSelect('field')
                            ->label(__('filament-report-suite::reports.fields.field'))
                            ->live(),
                        TextInput::make('label')
                            ->label(__('filament-report-suite::reports.fields.column_label'))
                            ->placeholder(fn (Get $get, Component $component): ?string => static::field($component, $get('field'))?->label)
                            ->live(onBlur: true),
                        static::numberFormatFields(fn (Get $get, Component $component): bool => (bool) static::field($component, $get('field'))?->type->isNumeric()),
                        Select::make('total')
                            ->label(__('filament-report-suite::reports.fields.total'))
                            ->options(fn (Get $get, Component $component): array => collect(AggregateFunction::forTotals(static::field($component, $get('field'))->type ?? FieldType::String))
                                ->mapWithKeys(fn (AggregateFunction $function): array => [$function->value => $function->getLabel()])
                                ->all())
                            ->placeholder(__('filament-report-suite::reports.fields.no_total')),
                    ])
                    ->columns(2)
                    ->itemLabel(fn (array $state, Component $component): ?string => filled($state['label'] ?? null) ? $state['label'] : static::field($component, $state['field'] ?? null)?->label)
                    ->collapsible()
                    ->reorderable()
                    ->minItems(1)
                    ->required(fn (Get $get): bool => $get('type') === ReportType::Table->value)
                    ->visible(fn (Get $get): bool => $get('type') === ReportType::Table->value)
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_column')),
                Repeater::make('groups')
                    ->label(fn (Get $get): string => $get('type') === ReportType::Pivot->value
                        ? __('filament-report-suite::reports.fields.rows')
                        : __('filament-report-suite::reports.fields.groups'))
                    ->helperText(__('filament-report-suite::reports.help.groups'))
                    ->schema(static::groupFields())
                    ->columns(3)
                    ->reorderable()
                    ->minItems(1)
                    ->required(fn (Get $get): bool => $get('type') !== ReportType::Table->value)
                    ->visible(fn (Get $get): bool => $get('type') !== ReportType::Table->value)
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_group')),
                Repeater::make('aggregates')
                    ->label(__('filament-report-suite::reports.fields.aggregates'))
                    ->schema(static::aggregateFields())
                    ->columns(3)
                    ->reorderable()
                    ->minItems(1)
                    ->required(fn (Get $get): bool => $get('type') === ReportType::Summary->value)
                    ->visible(fn (Get $get): bool => $get('type') === ReportType::Summary->value)
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_aggregate')),
                Fieldset::make(__('filament-report-suite::reports.fields.pivot_column'))
                    ->schema(static::groupFields(withKey: false, withLabel: false))
                    ->statePath('pivot_column')
                    ->columns(3)
                    ->visible(fn (Get $get): bool => $get('type') === ReportType::Pivot->value),
                Fieldset::make(__('filament-report-suite::reports.fields.pivot_value'))
                    ->schema(static::aggregateFields())
                    ->statePath('pivot_aggregate')
                    ->columns(3)
                    ->visible(fn (Get $get): bool => $get('type') === ReportType::Pivot->value),
                Toggle::make('show_totals')
                    ->label(__('filament-report-suite::reports.fields.show_totals'))
                    ->default(true)
                    ->visible(fn (Get $get): bool => $get('type') !== ReportType::Table->value),
            ]);
    }

    /**
     * @return list<Component|Field>
     */
    protected static function groupFields(bool $withKey = true, bool $withLabel = true): array
    {
        return array_values(array_filter([
            $withKey ? Hidden::make('key')->default(fn (): string => static::newKey()) : null,
            static::fieldSelect('field')
                ->label(__('filament-report-suite::reports.fields.field'))
                ->live(),
            Select::make('bucket')
                ->label(__('filament-report-suite::reports.fields.bucket'))
                ->options(collect(DateBucket::cases())->mapWithKeys(fn (DateBucket $bucket): array => [$bucket->value => $bucket->getLabel()])->all())
                ->default(DateBucket::Month->value)
                ->required()
                ->visible(fn (Get $get, Component $component): bool => (bool) static::field($component, $get('field'))?->type->isTemporal()),
            $withLabel
                ? TextInput::make('label')
                    ->label(__('filament-report-suite::reports.fields.column_label'))
                    ->placeholder(fn (Get $get, Component $component): ?string => static::field($component, $get('field'))?->label)
                    ->live(onBlur: true)
                : null,
        ]));
    }

    /**
     * @return list<Component|Field>
     */
    protected static function aggregateFields(): array
    {
        return [
            Hidden::make('key')->default(fn (): string => static::newKey()),
            Select::make('function')
                ->label(__('filament-report-suite::reports.fields.function'))
                ->options(collect(AggregateFunction::cases())->mapWithKeys(fn (AggregateFunction $function): array => [$function->value => $function->getLabel()])->all())
                ->default(AggregateFunction::Count->value)
                ->required()
                ->live(),
            static::fieldSelect('field', fn (Get $get): ?AggregateFunction => AggregateFunction::tryFrom((string) $get('function')))
                ->label(__('filament-report-suite::reports.fields.field'))
                ->required(fn (Get $get): bool => AggregateFunction::tryFrom((string) $get('function'))?->requiresField() ?? true)
                ->placeholder(fn (Get $get): ?string => $get('function') === AggregateFunction::Count->value ? __('filament-report-suite::reports.aggregates.count_records') : null)
                ->live(),
            TextInput::make('label')
                ->label(__('filament-report-suite::reports.fields.column_label'))
                ->live(onBlur: true),
            static::numberFormatFields(fn (Get $get): bool => true),
        ];
    }

    protected static function numberFormatFields(\Closure $visible): Grid
    {
        return Grid::make(3)
            ->schema([
                TextInput::make('decimals')
                    ->label(__('filament-report-suite::reports.fields.decimals'))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(10),
                TextInput::make('prefix')
                    ->label(__('filament-report-suite::reports.fields.prefix'))
                    ->maxLength(10),
                TextInput::make('suffix')
                    ->label(__('filament-report-suite::reports.fields.suffix'))
                    ->maxLength(10),
            ])
            ->columnSpanFull()
            ->visible($visible);
    }

    protected static function filtersSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.filters'))
            ->key('filters')
            ->icon(Heroicon::OutlinedFunnel)
            ->compact()
            ->collapsible()
            ->schema([
                ToggleButtons::make('filter_match')
                    ->label(__('filament-report-suite::reports.filters.match.label'))
                    ->options(static::matchOptions())
                    ->default(FilterMatch::All->value)
                    ->inline()
                    ->grouped(),
                Builder::make('filters')
                    ->hiddenLabel()
                    ->blocks([
                        static::conditionBlock(),
                        Block::make('group')
                            ->label(__('filament-report-suite::reports.filters.group'))
                            ->schema([
                                ToggleButtons::make('match')
                                    ->label(__('filament-report-suite::reports.filters.match.label'))
                                    ->options(static::matchOptions())
                                    ->default(FilterMatch::Any->value)
                                    ->inline()
                                    ->grouped(),
                                Builder::make('conditions')
                                    ->hiddenLabel()
                                    ->blocks([static::conditionBlock()])
                                    ->minItems(1)
                                    ->blockNumbers(false)
                                    ->addActionLabel(__('filament-report-suite::reports.actions.add_condition')),
                            ]),
                    ])
                    ->blockNumbers(false)
                    ->collapsible()
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_filter')),
            ]);
    }

    protected static function conditionBlock(): Block
    {
        $isAsked = fn (Get $get): bool => (bool) $get('ask');

        return Block::make('condition')
            ->label(__('filament-report-suite::reports.filters.condition'))
            ->schema([
                Hidden::make('parameter'),
                Grid::make(3)->schema([
                    static::fieldSelect('field')
                        ->label(__('filament-report-suite::reports.fields.field'))
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('operator', null)),
                    Select::make('operator')
                        ->label(__('filament-report-suite::reports.fields.operator'))
                        ->options(fn (Get $get, Component $component): array => static::operatorOptions(static::field($component, $get('field'))))
                        ->required()
                        ->live(),
                    Grid::make(2)
                        ->schema([
                            Select::make('period')
                                ->label(__('filament-report-suite::reports.fields.period'))
                                ->options(DatePeriod::options())
                                ->required(fn (Get $get): bool => ! $isAsked($get))
                                ->columnSpanFull()
                                ->visible(fn (Get $get, Component $component): bool => static::showsInput($component, $get, [FilterValueKind::Period], enum: null)),
                            TextInput::make('value')
                                ->label(fn (Get $get): string => static::valueKind($get('operator')) === FilterValueKind::Range
                                    ? __('filament-report-suite::reports.fields.from')
                                    : __('filament-report-suite::reports.fields.value'))
                                ->type(fn (Get $get, Component $component): string => static::inputType(static::field($component, $get('field'))))
                                ->required(fn (Get $get): bool => ! $isAsked($get))
                                ->visible(fn (Get $get, Component $component): bool => static::showsInput($component, $get, [FilterValueKind::Single, FilterValueKind::Range], enum: false)),
                            TextInput::make('value_to')
                                ->label(__('filament-report-suite::reports.fields.to'))
                                ->type(fn (Get $get, Component $component): string => static::inputType(static::field($component, $get('field'))))
                                ->required(fn (Get $get): bool => ! $isAsked($get))
                                ->visible(fn (Get $get, Component $component): bool => static::showsInput($component, $get, [FilterValueKind::Range], enum: false)),
                            TagsInput::make('values')
                                ->label(__('filament-report-suite::reports.fields.values'))
                                ->required(fn (Get $get): bool => ! $isAsked($get))
                                ->columnSpanFull()
                                ->visible(fn (Get $get, Component $component): bool => static::showsInput($component, $get, [FilterValueKind::Multiple], enum: false)),
                            Select::make('option')
                                ->label(__('filament-report-suite::reports.fields.value'))
                                ->options(fn (Get $get, Component $component): array => static::field($component, $get('field'))?->field?->options() ?? [])
                                ->required(fn (Get $get): bool => ! $isAsked($get))
                                ->columnSpanFull()
                                ->visible(fn (Get $get, Component $component): bool => static::showsInput($component, $get, [FilterValueKind::Single], enum: true)),
                            Select::make('options')
                                ->label(__('filament-report-suite::reports.fields.values'))
                                ->options(fn (Get $get, Component $component): array => static::field($component, $get('field'))?->field?->options() ?? [])
                                ->multiple()
                                ->required(fn (Get $get): bool => ! $isAsked($get))
                                ->columnSpanFull()
                                ->visible(fn (Get $get, Component $component): bool => static::showsInput($component, $get, [FilterValueKind::Multiple], enum: true)),
                        ])
                        ->columnSpan(1),
                ]),
                Grid::make(3)
                    ->schema([
                        Toggle::make('ask')
                            ->label(__('filament-report-suite::reports.fields.ask'))
                            ->helperText(__('filament-report-suite::reports.help.ask'))
                            ->live(),
                        TextInput::make('ask_label')
                            ->label(__('filament-report-suite::reports.fields.ask_label'))
                            ->placeholder(fn (Get $get, Component $component): ?string => static::field($component, $get('field'))?->label)
                            ->columnSpan(2)
                            ->visible($isAsked),
                    ])
                    ->visible(fn (Get $get): bool => ! in_array(static::valueKind($get('operator')), [null, FilterValueKind::None], true)),
            ]);
    }

    protected static function sortingSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.sorting'))
            ->key('sorting')
            ->icon(Heroicon::OutlinedBarsArrowDown)
            ->compact()
            ->collapsible()
            ->collapsed(fn (Get $get): bool => blank($get('sorts')) && blank($get('limit')))
            ->schema([
                Repeater::make('sorts')
                    ->label(__('filament-report-suite::reports.fields.sorts'))
                    ->schema([
                        Select::make('field')
                            ->label(__('filament-report-suite::reports.fields.field'))
                            ->options(fn (Component $component): array => (static::formData($component->getLivewire())['type'] ?? null) === ReportType::Table->value
                                ? static::fieldOptions($component)
                                : static::outputColumnOptions($component, withRows: true))
                            ->searchable()
                            ->required(),
                        Select::make('direction')
                            ->label(__('filament-report-suite::reports.fields.direction'))
                            ->options(collect(SortDirection::cases())->mapWithKeys(fn (SortDirection $direction): array => [$direction->value => $direction->getLabel()])->all())
                            ->default(SortDirection::Asc->value)
                            ->required(),
                    ])
                    ->columns(2)
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_sort')),
                TextInput::make('limit')
                    ->label(__('filament-report-suite::reports.fields.limit'))
                    ->helperText(__('filament-report-suite::reports.help.limit'))
                    ->integer()
                    ->minValue(1),
            ]);
    }

    protected static function presentationSection(): Section
    {
        return Section::make(__('filament-report-suite::reports.steps.presentation'))
            ->key('presentation')
            ->icon(Heroicon::OutlinedPaintBrush)
            ->compact()
            ->collapsible()
            ->collapsed(fn (Get $get): bool => $get('type') === ReportType::Table->value && blank($get('formatting')))
            ->schema([
                Fieldset::make(__('filament-report-suite::reports.fields.chart'))
                    ->schema([
                        Select::make('chart_type')
                            ->label(__('filament-report-suite::reports.fields.chart_type'))
                            ->options(collect(ChartType::cases())->mapWithKeys(fn (ChartType $type): array => [$type->value => $type->getLabel()])->all())
                            ->placeholder(__('filament-report-suite::reports.charts.none'))
                            ->live(),
                        Toggle::make('chart_stacked')
                            ->label(__('filament-report-suite::reports.fields.chart_stacked'))
                            ->visible(fn (Get $get): bool => in_array($get('chart_type'), [ChartType::Bar->value, ChartType::Line->value], true)),
                    ])
                    ->columns(2)
                    ->visible(fn (Get $get): bool => $get('type') !== ReportType::Table->value),
                Repeater::make('formatting')
                    ->label(__('filament-report-suite::reports.fields.formatting'))
                    ->helperText(__('filament-report-suite::reports.help.formatting'))
                    ->schema([
                        Select::make('column')
                            ->label(__('filament-report-suite::reports.fields.column'))
                            ->options(fn (Component $component): array => static::outputColumnOptions($component, withRows: false))
                            ->required(),
                        Select::make('operator')
                            ->label(__('filament-report-suite::reports.fields.operator'))
                            ->options(collect(FormattingRule::OPERATORS)->mapWithKeys(fn (FilterOperator $operator): array => [$operator->value => $operator->getLabel()])->all())
                            ->required()
                            ->live(),
                        TextInput::make('value')
                            ->label(__('filament-report-suite::reports.fields.value'))
                            ->required()
                            ->visible(fn (Get $get): bool => static::valueKind($get('operator')) === FilterValueKind::Single),
                        Select::make('color')
                            ->label(__('filament-report-suite::reports.fields.color'))
                            ->options(collect(RuleColor::cases())->mapWithKeys(fn (RuleColor $color): array => [$color->value => $color->getLabel()])->all())
                            ->default(RuleColor::Danger->value)
                            ->required(),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->addActionLabel(__('filament-report-suite::reports.actions.add_rule')),
            ]);
    }

    protected static function fieldSelect(string $name, ?\Closure $aggregateFunction = null): Select
    {
        return Select::make($name)
            ->options(function (Component $component, Get $get) use ($aggregateFunction): array {
                $function = $aggregateFunction === null ? null : $component->evaluate($aggregateFunction, ['get' => $get]);

                return static::fieldOptions($component, $function);
            })
            ->searchable()
            ->required();
    }

    /**
     * Fields of the source and its related records, then the report's calculated fields.
     *
     * @return array<string, array<string, string>>
     */
    protected static function fieldOptions(Component $component, ?AggregateFunction $function = null): array
    {
        $source = static::source($component);

        if ($source === null) {
            return [];
        }

        $fields = collect(static::registry()->reachableFields($source));
        $options = [];

        foreach (static::registry()->fieldOptions($source) as $group => $groupOptions) {
            $options[$group] = $function === null
                ? $groupOptions
                : array_filter($groupOptions, fn (string $label, string $path): bool => $function->supports($fields[$path]->field->type), ARRAY_FILTER_USE_BOTH);
        }

        $calculations = [];

        foreach (static::formData($component->getLivewire())['calculations'] ?? [] as $calculation) {
            if (! is_array($calculation) || blank($calculation['key'] ?? null) || blank($calculation['label'] ?? null)) {
                continue;
            }

            $path = CalculationDefinition::PATH_PREFIX.$calculation['key'];
            $type = static::field($component, $path)?->type;

            if ($type !== null && ($function === null || $function->supports($type))) {
                $calculations[$path] = (string) $calculation['label'];
            }
        }

        if ($calculations !== []) {
            $options[__('filament-report-suite::reports.fields.calculations')] = $calculations;
        }

        return array_filter($options);
    }

    /**
     * Columns of the report's results, keyed by definition key, for sorting and formatting rules.
     *
     * @return array<string, string>
     */
    protected static function outputColumnOptions(Component $component, bool $withRows): array
    {
        $data = static::formData($component->getLivewire());
        $type = ReportType::tryFrom((string) ($data['type'] ?? '')) ?? ReportType::Table;
        $options = [];

        $add = function (mixed $item, ?string $fallback = null) use (&$options, $component): void {
            if (! is_array($item) || blank($item['key'] ?? null)) {
                return;
            }

            $label = filled($item['label'] ?? null) ? (string) $item['label'] : null;
            $label ??= filled($item['field'] ?? null) ? static::field($component, $item['field'])?->label : null;

            if (isset($item['function'])) {
                $function = AggregateFunction::tryFrom((string) $item['function']);
                $label = filled($item['label'] ?? null) ? (string) $item['label'] : ($label === null
                    ? __('filament-report-suite::reports.aggregates.count_records')
                    : __('filament-report-suite::reports.aggregates.label', ['function' => $function?->getLabel(), 'field' => $label]));
            }

            $options[(string) $item['key']] = $label ?? $fallback ?? (string) $item['key'];
        };

        if ($type === ReportType::Table) {
            foreach ($data['columns'] ?? [] as $column) {
                $add($column);
            }

            return $options;
        }

        if ($withRows || $type === ReportType::Summary) {
            foreach ($data['groups'] ?? [] as $group) {
                $add($group);
            }
        }

        foreach ($type === ReportType::Pivot ? [$data['pivot_aggregate'] ?? null] : ($data['aggregates'] ?? []) as $aggregate) {
            $add($aggregate);
        }

        return $options;
    }

    protected static function source(Component $component): ?Source
    {
        $key = static::formData($component->getLivewire())['source'] ?? null;

        return is_string($key) ? static::registry()->find($key) : null;
    }

    /**
     * Resolves a field path or calculated field of the report being built.
     */
    protected static function field(Component $component, mixed $path): ?FieldRef
    {
        if (! is_string($path) || blank($path)) {
            return null;
        }

        $definition = static::draftDefinition($component);

        if ($definition === null) {
            return null;
        }

        $cacheKey = md5(serialize([$definition->source, $definition->calculations, $path]));

        if (array_key_exists($cacheKey, static::$resolvedFields)) {
            return static::$resolvedFields[$cacheKey];
        }

        try {
            return static::$resolvedFields[$cacheKey] = app(ReportCompiler::class)->resolveField($definition, $path);
        } catch (InvalidReportDefinition) {
            return static::$resolvedFields[$cacheKey] = null;
        }
    }

    protected static function calculationError(Component $component, string $key, ?string $expression = null): ?string
    {
        $definition = static::draftDefinition($component);

        if ($definition === null || blank($key)) {
            return null;
        }

        if ($expression !== null) {
            try {
                FormulaFields::forSource($definition->source)->toPaths($expression);
            } catch (InvalidExpression $exception) {
                return $exception->getMessage();
            }
        }

        try {
            app(ReportCompiler::class)->resolveField($definition, CalculationDefinition::PATH_PREFIX.$key);
        } catch (InvalidReportDefinition $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The report's source and calculated fields, which is all that's needed to resolve fields.
     */
    protected static function draftDefinition(Component $component): ?ReportDefinition
    {
        $data = static::formData($component->getLivewire());

        if (blank($data['source'] ?? null)) {
            return null;
        }

        return ReportDefinition::fromArray([
            'source' => (string) $data['source'],
            'calculations' => ReportFormData::calculationsFromForm($data['calculations'] ?? [], (string) $data['source']),
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected static function operatorOptions(?FieldRef $field): array
    {
        if ($field === null) {
            return [];
        }

        return collect(FilterOperator::forType($field->type))
            ->mapWithKeys(fn (FilterOperator $operator): array => [$operator->value => $operator->getLabel($field->type)])
            ->all();
    }

    protected static function valueKind(mixed $operator): ?FilterValueKind
    {
        return is_string($operator) ? FilterOperator::tryFrom($operator)?->valueKind() : null;
    }

    /**
     * @param  list<FilterValueKind>  $kinds
     * @param  bool|null  $enum  Whether the input is for enum fields only (true), other fields only (false), or both (null).
     */
    protected static function showsInput(Component $component, Get $get, array $kinds, ?bool $enum): bool
    {
        $field = static::field($component, $get('field'));

        return $field !== null
            && in_array(static::valueKind($get('operator')), $kinds, true)
            && ($enum === null || ($field->type === FieldType::Enum) === $enum);
    }

    protected static function inputType(?FieldRef $field): string
    {
        return match (true) {
            $field?->type->isTemporal() => 'date',
            $field?->type->isNumeric() => 'number',
            default => 'text',
        };
    }

    /**
     * @return array<string, string>
     */
    protected static function matchOptions(): array
    {
        return collect(FilterMatch::cases())->mapWithKeys(fn (FilterMatch $match): array => [$match->value => $match->getLabel()])->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected static function formData(LivewireComponent $livewire): array
    {
        return (array) data_get($livewire, 'data', []);
    }

    protected static function newKey(): string
    {
        return Str::lower(Str::random(8));
    }

    protected static function registry(): SourceRegistry
    {
        return app(SourceRegistry::class);
    }
}
