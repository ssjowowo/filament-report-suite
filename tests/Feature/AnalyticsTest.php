<?php

use Illuminate\Support\Carbon;
use Ssjowowo\FilamentReportSuite\Charts\ChartData;
use Ssjowowo\FilamentReportSuite\Definition\ChartDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ChartType;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\RuleColor;
use Ssjowowo\FilamentReportSuite\Query\PivotResult;

beforeEach(function (): void {
    $this->actingAs(createUser());

    seedBlog();
});

/*
 * Visible posts (Delta is archived and hidden by its resource):
 * Alpha (Alice, published, 100 views), Beta (Bob, draft, 20), Gamma (Carol, published, 300), Epsilon (no author, draft, 50).
 */

it('groups rows and aggregates them, with totals', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'status']],
        'aggregates' => [
            ['function' => 'count'],
            ['function' => 'sum', 'field' => 'views'],
            ['function' => 'avg', 'field' => 'rating'],
        ],
        'sorts' => [['field' => 'g0']],
    ]);

    expect(array_map(fn ($column): string => $column->label, $report->columns()))->toBe(['Status', 'Number of records', 'Sum of Views', 'Average of Rating'])
        ->and(resultRows($report))->toBe([
            ['draft', 2, 70, 2.5],
            ['published', 2, 400, 3.75],
        ])
        ->and($report->count())->toBe(2)
        ->and($report->totals())->toMatchArray(['a_0' => 4, 'a_1' => 470]);
});

it('sorts summaries by an aggregate and limits them', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'author.name']],
        'aggregates' => [['function' => 'sum', 'field' => 'views']],
        'sorts' => [['field' => 'a0', 'direction' => 'desc']],
        'limit' => 2,
    ]);

    expect(resultRows($report))->toBe([['Carol', 300], ['Alice', 100]]);
});

it('groups dates by period', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'published_on', 'bucket' => 'quarter']],
        'aggregates' => [['function' => 'count']],
        'filters' => ['conditions' => [['field' => 'published_on', 'operator' => 'is_not_empty']]],
        'sorts' => [['field' => 'g0']],
    ]);

    $group = $report->columns()[0];

    expect($group->label)->toBe('Published on (Quarter)')
        ->and(array_map(fn (array $row): ?string => $group->display($row[0]), resultRows($report)))->toBe(['Q1 2026'])
        ->and(resultRows($report)[0][1])->toBe(3);
});

it('refuses aggregates that do not suit the field', function (): void {
    compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'status']],
        'aggregates' => [['function' => 'sum', 'field' => 'title']],
    ]);
})->throws(InvalidReportDefinition::class);

it('refuses summaries without groups or values', function (array $definition): void {
    compileReport(['type' => 'summary', 'source' => 'post', ...$definition]);
})->with([
    'no groups' => [['aggregates' => [['function' => 'count']]]],
    'no values' => [['groups' => [['field' => 'status']]]],
])->throws(InvalidReportDefinition::class);

it('builds pivot tables with row, column and grand totals', function (): void {
    $report = compileReport([
        'type' => 'pivot',
        'source' => 'post',
        'groups' => [['field' => 'author.name']],
        'pivot_column' => ['field' => 'status'],
        'aggregates' => [['function' => 'sum', 'field' => 'views']],
        'sorts' => [['field' => 'g0']],
    ]);

    expect($report)->toBeInstanceOf(PivotResult::class)
        ->and(array_map(fn ($column): string => $column->label, $report->columns()))->toBe(['Author › Name', 'Draft', 'Published', 'Total'])
        ->and(resultRows($report))->toBe([
            ['Alice', null, 100, 100],
            ['Bob', 20, null, 20],
            ['Carol', null, 300, 300],
            [null, 50, null, 50],
        ])
        ->and($report->totals())->toMatchArray(['p_0' => 70, 'p_1' => 400, 'rs_total' => 470]);
});

it('refuses pivots with too many columns', function (): void {
    config()->set('filament-report-suite.pivot.max_columns', 2);

    compileReport([
        'type' => 'pivot',
        'source' => 'post',
        'groups' => [['field' => 'status']],
        'pivot_column' => ['field' => 'title'],
        'aggregates' => [['function' => 'count']],
    ]);
})->throws(InvalidReportDefinition::class);

it('reports on calculated fields', function (): void {
    $report = compileReport([
        'source' => 'post',
        'calculations' => [
            ['key' => 'double', 'label' => 'Double views', 'expression' => 'ROUND({views} * 2 / 3, 1)'],
            ['key' => 'reach', 'label' => 'Reach', 'expression' => "IF({views} >= 100 AND {author.name} <> 'Carol', 'high', 'low')"],
            ['key' => 'byline', 'label' => 'Byline', 'expression' => "CONCAT(UPPER({title}), ' by ', COALESCE({author.name}, 'nobody'))"],
        ],
        'columns' => [['field' => 'title'], ['field' => 'calc:double'], ['field' => 'calc:reach'], ['field' => 'calc:byline']],
        'filters' => ['conditions' => [['field' => 'calc:double', 'operator' => 'greater_than', 'value' => 20]]],
        'sorts' => [['field' => 'calc:double', 'direction' => 'desc']],
    ]);

    expect(array_map(fn ($column): string => $column->label, $report->columns()))->toBe(['Title', 'Double views', 'Reach', 'Byline'])
        ->and(resultRows($report))->toEqual([
            ['Gamma', 200, 'low', 'GAMMA by Carol'],
            ['Alpha', 66.7, 'high', 'ALPHA by Alice'],
            ['Epsilon', 33.3, 'low', 'EPSILON by nobody'],
        ]);
});

it('aggregates calculated fields', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'calculations' => [['key' => 'double', 'label' => 'Double views', 'expression' => '{views} * 2']],
        'groups' => [['field' => 'status']],
        'aggregates' => [['function' => 'sum', 'field' => 'calc:double']],
        'sorts' => [['field' => 'g0']],
    ]);

    expect(resultRows($report))->toBe([['draft', 140], ['published', 800]]);
});

it('explains invalid calculated fields', function (string $expression): void {
    compileReport([
        'source' => 'post',
        'calculations' => [['key' => 'bad', 'label' => 'Bad', 'expression' => $expression]],
        'columns' => [['field' => 'calc:bad']],
    ]);
})->with([
    'unknown field' => ['{nope} + 1'],
    'hidden field' => ['{author.internal_notes}'],
    'unknown function' => ['SLEEP(10)'],
    'injection attempt' => ['1; DROP TABLE posts'],
    'text arithmetic' => ['{title} * 2'],
    'unclosed string' => ["'abc"],
    'unclosed field' => ['{views'],
    'wrong argument count' => ['ROUND()'],
    'nested calculation' => ['{calc:bad} + 1'],
])->throws(InvalidReportDefinition::class);

it('treats quotes in text literals as data', function (): void {
    $report = compileReport([
        'source' => 'post',
        'calculations' => [['key' => 'quoted', 'label' => 'Quoted', 'expression' => "CONCAT('it''s ', {title})"]],
        'columns' => [['field' => 'calc:quoted']],
        'sorts' => [['field' => 'title']],
        'limit' => 1,
    ]);

    expect(firstColumn($report))->toBe(["it's Alpha"]);
});

it('asks for parameter values, falling back to the saved value', function (array $parameters, array $expected): void {
    $report = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [
            ['field' => 'views', 'operator' => 'greater_than', 'value' => 30, 'parameter' => 'min_views', 'parameter_label' => 'Minimum views'],
        ]],
        'sorts' => [['field' => 'title']],
    ], $parameters);

    expect(firstColumn($report))->toBe($expected);
})->with([
    'given' => [['min_views' => 60], ['Alpha', 'Gamma']],
    'blank' => [['min_views' => ''], ['Alpha', 'Epsilon', 'Gamma']],
    'missing' => [[], ['Alpha', 'Epsilon', 'Gamma']],
]);

it('skips parameter conditions with no value at all', function (): void {
    $report = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [['field' => 'status', 'operator' => 'equals', 'value' => null, 'parameter' => 'status']]],
    ]);

    expect(firstColumn($report))->toHaveCount(4);
});

it('lists the report\'s parameters', function (): void {
    $definition = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [
            ['field' => 'views', 'operator' => 'greater_than', 'value' => 30, 'parameter' => 'min_views', 'parameter_label' => 'Minimum views'],
            ['type' => 'group', 'match' => 'any', 'conditions' => [
                ['field' => 'published_on', 'operator' => 'in_period', 'value' => 'this_year', 'parameter' => 'when'],
            ]],
            ['field' => 'title', 'operator' => 'is_not_empty'],
        ]],
    ])->definition();

    expect(array_map(fn ($parameter): string => $parameter->key, $definition->parameters()))->toBe(['min_views', 'when']);
});

it('filters dates by relative periods', function (string $period, array $expected): void {
    Carbon::setTestNow('2026-02-20 12:00:00');

    $report = compileReport([
        'source' => 'post',
        'columns' => [['field' => 'title']],
        'filters' => ['conditions' => [['field' => 'published_on', 'operator' => 'in_period', 'value' => $period]]],
        'sorts' => [['field' => 'title']],
    ]);

    expect(firstColumn($report))->toBe($expected);
})->with([
    'this month' => ['this_month', ['Epsilon']],
    'last month' => ['last_month', ['Alpha']],
    'this quarter' => ['this_quarter', ['Alpha', 'Epsilon', 'Gamma']],
    'last 30 days' => ['last_30_days', ['Epsilon']],
    'last year' => ['last_year', []],
]);

it('totals table columns', function (): void {
    $report = compileReport([
        'source' => 'post',
        'columns' => [
            ['field' => 'title', 'total' => 'count'],
            ['field' => 'views', 'total' => 'sum'],
            ['field' => 'rating', 'total' => 'avg', 'format' => ['decimals' => 2]],
        ],
    ]);

    $columns = $report->columns();
    $totals = $report->totals();

    expect((int) $totals['f_0'])->toBe(4)
        ->and((int) $totals['f_1'])->toBe(470)
        ->and($columns[2]->display($totals['f_2']))->toBe('3.33');
});

it('formats numbers and highlights matching values', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'status']],
        'aggregates' => [['key' => 'views', 'function' => 'sum', 'field' => 'views', 'format' => ['decimals' => 1, 'prefix' => '≈', 'suffix' => ' views']]],
        'formatting' => [
            ['column' => 'views', 'operator' => 'greater_than', 'value' => '100', 'color' => 'success'],
            ['column' => 'views', 'operator' => 'less_than', 'value' => '100', 'color' => 'danger'],
        ],
    ]);

    $column = $report->columns()[1];

    expect($column->display(400))->toBe('≈400.0 views')
        ->and($column->color(400))->toBe(RuleColor::Success)
        ->and($column->color(70))->toBe(RuleColor::Danger)
        ->and($column->color(100))->toBeNull();
});

it('turns summaries into chart data', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'status']],
        'aggregates' => [['function' => 'count'], ['function' => 'sum', 'field' => 'views']],
        'sorts' => [['field' => 'g0']],
    ]);

    $chart = ChartData::make($report, new ChartDefinition(ChartType::Bar));

    expect($chart['labels'])->toBe(['Draft', 'Published'])
        ->and(array_column($chart['datasets'], 'label'))->toBe(['Number of records', 'Sum of Views'])
        ->and(array_column($chart['datasets'], 'data'))->toEqual([[2, 2], [70, 400]])
        ->and($chart['datasets'][0]['backgroundColor'])->not->toBe($chart['datasets'][1]['backgroundColor']);
});

it('splits a two-level summary into one series per value of the second group', function (): void {
    $report = compileReport([
        'type' => 'summary',
        'source' => 'post',
        'groups' => [['field' => 'status'], ['field' => 'is_featured']],
        'aggregates' => [['function' => 'count']],
        'sorts' => [['field' => 'g0'], ['field' => 'g1']],
    ]);

    $chart = ChartData::make($report, new ChartDefinition(ChartType::Bar, stacked: true));

    expect($chart['labels'])->toBe(['Draft', 'Published'])
        ->and(array_column($chart['datasets'], 'label'))->toBe(['No', 'Yes'])
        ->and(array_column($chart['datasets'], 'data'))->toBe([[2.0, 1.0], [0.0, 1.0]]);
});

it('uses pivot columns as chart series', function (): void {
    $report = compileReport([
        'type' => 'pivot',
        'source' => 'post',
        'groups' => [['field' => 'is_featured']],
        'pivot_column' => ['field' => 'status'],
        'aggregates' => [['function' => 'count']],
        'sorts' => [['field' => 'g0']],
    ]);

    $chart = ChartData::make($report, new ChartDefinition(ChartType::Line));

    expect($chart['labels'])->toBe(['No', 'Yes'])
        ->and(array_column($chart['datasets'], 'label'))->toBe(['Draft', 'Published'])
        ->and(array_column($chart['datasets'], 'data'))->toBe([[2.0, 0.0], [1.0, 1.0]]);
});
