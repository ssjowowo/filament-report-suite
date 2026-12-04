<?php

use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Policies\CountryPolicy;

beforeEach(function (): void {
    $this->actingAs(createUser());

    seedBlog();
});

it('selects root and related columns, using custom headings where given', function (): void {
    $report = compileReport([
        'source' => 'post',
        'columns' => [
            ['field' => 'title'],
            ['field' => 'author.name', 'label' => 'Writer'],
            ['field' => 'author.country.name'],
        ],
        'sorts' => [['field' => 'title']],
    ]);

    expect(array_map(fn ($column): string => $column->label, $report->columns()))->toBe(['Title', 'Writer', 'Author › Country › Name'])
        ->and($report->sortedQuery()->toBase()->get()->map(fn (object $row): array => [$row->f_0, $row->f_1, $row->f_2])->all())->toBe([
            ['Alpha', 'Alice', 'Greece'],
            ['Beta', 'Bob', null],
            ['Epsilon', null, null],
            ['Gamma', 'Carol', null],
        ]);
});

it('applies the source resource\'s query scoping', function (): void {
    expect(firstColumn(compileReport(['source' => 'post', 'columns' => [['field' => 'title']]])))
        ->not->toContain('Delta');
});

it('shows related records hidden by their resource\'s query as empty instead of dropping the row', function (): void {
    $report = compileReport([
        'source' => 'author',
        'columns' => [['field' => 'name'], ['field' => 'country.name']],
        'sorts' => [['field' => 'name']],
    ]);

    expect($report->sortedQuery()->toBase()->pluck('f_1', 'f_0')->all())->toBe([
        'Alice' => 'Greece',
        'Bob' => null,
        'Carol' => null,
    ]);
});

it('filters rows', function (string $field, string $operator, mixed $value, array $expected): void {
    $report = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [['field' => $field, 'operator' => $operator, 'value' => $value]]],
        'sorts' => [['field' => 'title']],
    ]);

    expect(firstColumn($report))->toBe($expected);
})->with([
    'text is' => ['title', 'equals', 'Alpha', ['Alpha']],
    'text is not' => ['author.name', 'not_equals', 'Alice', ['Beta', 'Epsilon', 'Gamma']],
    'contains' => ['title', 'contains', 'mm', ['Gamma']],
    'does not contain' => ['author.email', 'not_contains', 'example.com', ['Beta', 'Epsilon', 'Gamma']],
    'starts with' => ['title', 'starts_with', 'Ep', ['Epsilon']],
    'ends with' => ['title', 'ends_with', 'ta', ['Beta']],
    'greater than' => ['views', 'greater_than', 50, ['Alpha', 'Gamma']],
    'at least' => ['views', 'greater_than_or_equal', 50, ['Alpha', 'Epsilon', 'Gamma']],
    'less than' => ['rating', 'less_than', 3, ['Epsilon']],
    'at most' => ['rating', 'less_than_or_equal', 3, ['Epsilon', 'Gamma']],
    'number between' => ['views', 'between', [20, 100], ['Alpha', 'Beta', 'Epsilon']],
    'open-ended between' => ['views', 'between', [null, 50], ['Beta', 'Epsilon']],
    'one of' => ['title', 'in', ['Alpha', 'Beta', 'Delta'], ['Alpha', 'Beta']],
    'not one of' => ['author.name', 'not_in', ['Alice', 'Bob'], ['Epsilon', 'Gamma']],
    'yes' => ['is_featured', 'is_true', null, ['Alpha']],
    'no' => ['author.is_active', 'is_false', null, ['Beta']],
    'empty text' => ['author.email', 'is_empty', null, ['Beta', 'Epsilon']],
    'not empty text' => ['author.email', 'is_not_empty', null, ['Alpha', 'Gamma']],
    'empty number' => ['rating', 'is_empty', null, ['Beta']],
    'date is' => ['published_on', 'equals', '2026-01-10', ['Alpha']],
    'date after' => ['published_on', 'greater_than', '2026-01-10', ['Epsilon', 'Gamma']],
    'date before' => ['published_on', 'less_than', '2026-02-01', ['Alpha']],
    'date between' => ['published_on', 'between', ['2026-01-01', '2026-02-01'], ['Alpha', 'Epsilon']],
    'date and time on a day' => ['published_at', 'equals', '2026-03-05', ['Gamma']],
    'date and time on or before' => ['published_at', 'less_than_or_equal', '2026-01-10', ['Alpha']],
    'enum is' => ['status', 'equals', 'draft', ['Beta', 'Epsilon']],
    'enum one of' => ['status', 'in', ['published', 'archived'], ['Alpha', 'Gamma']],
]);

it('combines conditions and nested groups', function (): void {
    $report = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => [
            'match' => 'all',
            'conditions' => [
                ['field' => 'views', 'operator' => 'greater_than_or_equal', 'value' => 20],
                ['type' => 'group', 'match' => 'any', 'conditions' => [
                    ['field' => 'status', 'operator' => 'equals', 'value' => 'draft'],
                    ['field' => 'author.country.code', 'operator' => 'equals', 'value' => 'GR'],
                ]],
            ],
        ],
        'sorts' => [['field' => 'title']],
    ]);

    expect(firstColumn($report))->toBe(['Alpha', 'Beta', 'Epsilon']);

    $any = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => ['match' => 'any', 'conditions' => [
            ['field' => 'title', 'operator' => 'equals', 'value' => 'Alpha'],
            ['field' => 'title', 'operator' => 'equals', 'value' => 'Gamma'],
        ]],
        'sorts' => [['field' => 'title']],
    ]);

    expect(firstColumn($any))->toBe(['Alpha', 'Gamma']);
});

it('sorts by any field, including ones not shown, and limits the rows', function (): void {
    $sorted = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'sorts' => [['field' => 'views', 'direction' => 'desc']],
    ]);

    expect(firstColumn($sorted))->toBe(['Gamma', 'Alpha', 'Epsilon', 'Beta']);

    $top = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'sorts' => [['field' => 'views', 'direction' => 'desc']],
        'limit' => 2,
    ]);

    expect(firstColumn($top))->toBe(['Gamma', 'Alpha'])
        ->and($top->query()->count())->toBe(2);
});

it('refuses reports it can\'t run', function (array $definition, string $message): void {
    compileReport($definition);
})->throws(InvalidReportDefinition::class)->with([
    'unknown source' => [['source' => 'invoice', 'columns' => [['field' => 'id']]], 'The source "invoice" no longer exists.'],
    'no columns' => [['source' => 'post', 'columns' => []], 'Add at least one column.'],
    'unknown field' => [['source' => 'post', 'columns' => [['field' => 'subtitle']]], 'The field "subtitle" no longer exists.'],
    'unsupported operator' => [['source' => 'post', 'columns' => [['field' => 'title']], 'filters' => ['conditions' => [['field' => 'title', 'operator' => 'is_true']]]], ''],
    'missing value' => [['source' => 'post', 'columns' => [['field' => 'title']], 'filters' => ['conditions' => [['field' => 'title', 'operator' => 'equals', 'value' => '']]]], ''],
    'unknown operator' => [['source' => 'post', 'columns' => [['field' => 'title']], 'filters' => ['conditions' => [['field' => 'title', 'operator' => 'sounds_like', 'value' => 'a']]]], ''],
]);

it('refuses sources the user is not allowed to view', function (): void {
    CountryPolicy::$canViewAny = false;

    compileReport(['source' => 'country', 'columns' => [['field' => 'name']]]);
})->throws(InvalidReportDefinition::class, 'You don\'t have access to the source "country".');

it('round-trips definitions through arrays', function (): void {
    $format = ['decimals' => 2, 'prefix' => '€', 'suffix' => null];
    $data = [
        'version' => 1,
        'type' => 'summary',
        'source' => 'post',
        'calculations' => [['key' => 'score', 'label' => 'Score', 'expression' => '{views} * 2']],
        'columns' => [
            ['key' => 'c0', 'field' => 'title', 'label' => null, 'format' => ['decimals' => null, 'prefix' => null, 'suffix' => null], 'total' => null],
            ['key' => 'c1', 'field' => 'views', 'label' => 'Views', 'format' => $format, 'total' => 'sum'],
        ],
        'groups' => [['key' => 'g0', 'field' => 'published_at', 'bucket' => 'month', 'label' => null]],
        'aggregates' => [['key' => 'a0', 'function' => 'sum', 'field' => 'calc:score', 'label' => 'Total score', 'format' => $format]],
        'pivot_column' => ['key' => 'p0', 'field' => 'status', 'bucket' => null, 'label' => null],
        'filters' => ['type' => 'group', 'match' => 'any', 'conditions' => [
            ['type' => 'condition', 'field' => 'views', 'operator' => 'between', 'value' => [1, 10], 'parameter' => null, 'parameter_label' => null],
            ['type' => 'group', 'match' => 'all', 'conditions' => [
                ['type' => 'condition', 'field' => 'published_at', 'operator' => 'in_period', 'value' => 'this_year', 'parameter' => 'when', 'parameter_label' => 'Published'],
            ]],
        ]],
        'sorts' => [['field' => 'a0', 'direction' => 'desc']],
        'limit' => 5,
        'formatting' => [['column' => 'a0', 'operator' => 'greater_than', 'value' => '100', 'color' => 'success']],
        'chart' => ['type' => 'line', 'stacked' => true],
        'show_totals' => false,
    ];

    expect(ReportDefinition::fromArray($data)->toArray())->toBe($data);
});

it('refuses definitions saved by a newer version', function (): void {
    ReportDefinition::fromArray(['version' => 99, 'source' => 'post']);
})->throws(InvalidReportDefinition::class);
