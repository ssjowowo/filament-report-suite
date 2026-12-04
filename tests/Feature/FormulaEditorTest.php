<?php

use Filament\Actions\Testing\TestAction;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Expressions\FormulaFields;
use Ssjowowo\FilamentReportSuite\Expressions\FormulaSnippets;
use Ssjowowo\FilamentReportSuite\Expressions\InvalidExpression;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\CreateReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->user = createUser();
    $this->actingAs($this->user);

    seedBlog();
});

it('writes fields by name and saves them by path', function (): void {
    $fields = FormulaFields::forSource('post');

    expect($fields->toNames("ROUND({views} * 2, 0) + CONCAT('{views}') + {author.name}"))
        ->toBe("ROUND([Views] * 2, 0) + CONCAT('{views}') + [Author › Name]")
        ->and($fields->toPaths("[views] / [Author › Name] + '[Views]'"))
        ->toBe("{views} / {author.name} + '[Views]'")
        ->and($fields->toPaths('{views} + [Views]'))->toBe('{views} + {views}')
        ->and($fields->reference('views'))->toBe('[Views]');
});

it('inserts at the cursor, replacing selections and placeholders', function (string $expression, string $text, ?int $start, ?int $end, array $expected): void {
    $result = FormulaFields::forSource('post')->insert($expression, $text, $start, $end);

    expect([$result['expression'], $result['start'], $result['end']])->toBe($expected);
})->with([
    'into an empty formula' => ['', '[Views]', null, null, ['[Views]', 7, 7]],
    'at the end, with a space' => ['[Views] *', '[Rating]', null, null, ['[Views] * [Rating]', 18, 18]],
    'in the middle, after an opening parenthesis' => ['ROUND(, 2)', '[Views]', 6, 6, ['ROUND([Views], 2)', 13, 13]],
    'over a selection' => ['[Views] * 100', '[Rating]', 10, 13, ['[Views] * [Rating]', 18, 18]],
    'over the placeholder at the cursor' => ['ROUND([number], 2)', '[Views]', 9, 9, ['ROUND([Views], 2)', 13, 13]],
    'over a placeholder with the cursor on its closing bracket' => ['[number] + 1', '[Views]', 8, 8, ['[Views] + 1', 7, 7]],
    'over the field name at the cursor' => ['[Views] * 2', '[Rating]', 3, 3, ['[Rating] * 2', 8, 8]],
    'after a field name' => ['[Views]', '[Rating]', 7, 7, ['[Views] [Rating]', 16, 16]],
    'before a field name' => ['2 * [Views]', '[Rating]', 4, 4, ['2 * [Rating] [Views]', 13, 13]],
    'selecting the next placeholder' => ['[number] / [total]', '[Views]', 0, 0, ['[Views] / [total]', 10, 17]],
    'selecting the first placeholder of a formula' => ['', 'ROUND([number], 2)', null, null, ['ROUND([number], 2)', 6, 14]],
    'counting Greek characters, not bytes' => ['[Ποσό] * ', '[Views]', 9, 9, ['[Ποσό] * [Views]', 16, 16]],
    'leaving brackets in quoted text alone' => ["IF([Views] = '[x]', 1, 0)", '[Rating]', 15, 15, ["IF([Views] = '[ [Rating] x]', 1, 0)", 25, 25]],
]);

it('keeps paths for fields whose names are not unique', function (): void {
    $fields = new FormulaFields(['Post' => ['name' => 'Name'], 'Author' => ['author.name' => 'Name'], 'Other' => ['other.name' => 'Name']], 'Post');

    expect($fields->reference('name'))->toBe('[Name]')
        ->and($fields->reference('author.name'))->toBe('[Author › Name]')
        ->and((new FormulaFields(['Post' => ['a' => 'Total', 'b' => 'total']], 'Post'))->reference('a'))->toBe('{a}');
});

it('explains unknown field names', function (): void {
    FormulaFields::forSource('post')->toPaths('[number] * 2');
})->throws(InvalidExpression::class, 'There\'s no field called “number”');

it('rejects field names without a closing bracket', function (): void {
    FormulaFields::forSource('post')->toPaths('[Views * 2');
})->throws(InvalidExpression::class, 'closing bracket');

it('offers ready-made formulas that work once their placeholders are replaced', function (string $key): void {
    $formula = (string) FormulaSnippets::formula($key);
    $replacements = [
        '[number]' => '[Views]', '[total]' => '[Rating]', '[new value]' => '[Views]', '[old value]' => '[Rating]',
        '[start date]' => '[Published on]', '[end date]' => '[Published at]', '[date]' => '[Published on]',
        '[text]' => '[Title]', '[field]' => '[Title]',
    ];

    expect($formula)->toMatch('/\[[a-z ]+\]/');

    $expression = FormulaFields::forSource('post')->toPaths(strtr($formula, $replacements));

    $result = app(ReportCompiler::class)->compile(ReportDefinition::fromArray([
        'source' => 'post',
        'calculations' => [['key' => 'c', 'label' => 'C', 'expression' => $expression]],
        'columns' => [['field' => 'calc:c']],
    ]));

    expect(iterator_to_array($result->rows(), false))->toHaveCount(4);
})->with(array_merge(...array_values(array_map(array_keys(...), FormulaSnippets::SNIPPETS))));

it('shows ready-made formulas in the user\'s language', function (): void {
    app()->setLocale('el');

    expect(FormulaSnippets::formula('percent_of'))->toBe('ROUND([αριθμός] / [σύνολο] * 100, 1)')
        ->and(FormulaSnippets::options())->toHaveKey('Ποσοστά');
});

it('inserts fields and formulas, shows sample values and saves paths', function (): void {
    $component = livewire(CreateReport::class)
        ->fillForm(['name' => 'Reach', 'source' => 'post'])
        ->fillForm([
            'calculations' => ['a' => ['key' => 'reach', 'label' => 'Reach', 'expression' => '']],
            'columns' => ['b' => ['field' => 'title'], 'c' => ['field' => 'calc:reach']],
        ])
        ->set('data.calculations.a.insert_formula', 'multiply')
        ->assertSet('data.calculations.a.expression', '[number] * [number]')
        ->assertSet('data.calculations.a.insert_formula', null)
        ->assertSet('data.calculations.a.cursor', '0,8')
        ->assertDispatched('report-suite-formula-selection', path: 'data.calculations.a.expression', start: 0, end: 8)
        ->assertSee('There\'s no field called “number”')
        ->set('data.calculations.a.insert_field', '[Views]')
        ->assertSet('data.calculations.a.expression', '[Views] * [number]')
        ->assertSet('data.calculations.a.cursor', '10,18')
        ->set('data.calculations.a.cursor', '18,18')
        ->set('data.calculations.a.insert_field', '[Rating]')
        ->assertSet('data.calculations.a.expression', '[Views] * [Rating]')
        ->assertSet('data.calculations.a.cursor', '18,18')
        ->set('data.calculations.a.cursor', '10,18')
        ->set('data.calculations.a.expression', '[Views] * 2')
        ->set('data.calculations.a.cursor', '1,1')
        ->assertSee('Sample: 200 · 40 · 600')
        ->call('create')
        ->assertHasNoFormErrors();

    $report = Report::query()->whereNull('system_key')->sole();

    expect($report->reportDefinition()->calculations[0]->expression)->toBe('{views} * 2');

    livewire(EditReport::class, ['record' => $report->getRouteKey()])
        ->assertSet('data.calculations', fn (array $calculations): bool => array_values($calculations)[0]['expression'] === '[Views] * 2');
});

it('does not save formulas with unknown field names', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => 'Broken', 'source' => 'post'])
        ->fillForm([
            'calculations' => ['a' => ['key' => 'bad', 'label' => 'Bad', 'expression' => '[Viewz] * 2']],
            'columns' => ['b' => ['field' => 'calc:bad']],
        ])
        ->call('create')
        ->assertHasFormErrors(['calculations.a.expression']);

    expect(Report::query()->whereNull('system_key')->count())->toBe(0);
});

it('renders the formula help in Greek', function (): void {
    app()->setLocale('el');

    livewire(CreateReport::class)
        ->fillForm(['source' => 'post'])
        ->assertSee(['Πώς λειτουργούν οι τύποι', 'Η σημερινή ημερομηνία.']);
});

it('renders the formula editor\'s scripts as valid attributes', function (): void {
    $html = livewire(CreateReport::class)
        ->fillForm(['source' => 'post'])
        ->fillForm(['calculations' => ['a' => ['key' => 'k', 'label' => 'Reach', 'expression' => '[Views] * 2']]])
        ->html();

    $textarea = substr($html, (int) strpos($html, '<textarea', (int) strrpos(substr($html, 0, (int) strpos($html, 'wire:model.live.debounce.700="data.calculations.a.expression"')), '<textarea')), 4000);
    $textarea = substr($textarea, 0, (int) strpos($textarea, '</textarea>'));

    preg_match_all('/x-on:(click|keyup|select|input|report-suite-formula-selection\.window)="([^"]*)"/', $textarea, $handlers);

    expect($handlers[1])->toHaveCount(5);

    foreach ($handlers[2] as $handler) {
        expect($handler)->not->toEndWith('\\')
            ->and(substr_count($handler, '(') - substr_count($handler, ')'))->toBe(0)
            ->and(substr_count($handler, '{') - substr_count($handler, '}'))->toBe(0);
    }
});

it('does not delete calculated fields the report uses', function (): void {
    $delete = fn (string $item): TestAction => TestAction::make('delete')->schemaComponent('calculations.calculations')->arguments(['item' => $item]);

    $component = livewire(CreateReport::class)
        ->fillForm(['name' => 'Reach', 'source' => 'post'])
        ->fillForm([
            'calculations' => [
                'used' => ['key' => 'reach', 'label' => 'Reach', 'expression' => '[Views] * 2'],
                'filtered' => ['key' => 'half', 'label' => 'Half', 'expression' => '[Views] / 2'],
                'unused' => ['key' => 'spare', 'label' => 'Spare', 'expression' => '[Views] + 1'],
            ],
            'columns' => ['a' => ['field' => 'title'], 'b' => ['field' => 'calc:reach']],
            'filters' => ['c' => ['type' => 'condition', 'data' => ['field' => 'calc:half', 'operator' => 'greater_than', 'value' => '1']]],
        ])
        ->assertActionDisabled($delete('used'))
        ->assertActionDisabled($delete('filtered'))
        ->assertActionEnabled($delete('unused'))
        ->callAction($delete('used'))
        ->callAction($delete('unused'));

    expect(array_keys($component->get('data.calculations')))->toBe(['used', 'filtered']);

    $component->set('data.columns', ['a' => ['key' => 'a', 'field' => 'title']])
        ->assertActionEnabled($delete('used'))
        ->callAction($delete('used'));

    expect(array_keys($component->get('data.calculations')))->toBe(['filtered']);
});

it('says where a calculated field is used', function (): void {
    livewire(CreateReport::class)
        ->fillForm(['name' => 'Reach', 'source' => 'post', 'type' => 'summary'])
        ->fillForm([
            'calculations' => ['used' => ['key' => 'reach', 'label' => 'Reach', 'expression' => '[Views] * 2']],
            'columns' => ['a' => ['field' => 'calc:reach']],
            'groups' => ['b' => ['key' => 'status', 'field' => 'status']],
            'aggregates' => ['c' => ['key' => 'total', 'function' => 'sum', 'field' => 'calc:reach']],
        ])
        ->assertActionExists(
            TestAction::make('delete')->schemaComponent('calculations.calculations')->arguments(['item' => 'used']),
            fn ($action): bool => $action->getTooltip() === 'Used in Values. Remove it from there to delete it.',
        );
});
