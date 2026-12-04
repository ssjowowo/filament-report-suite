<?php

use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Enums\PostStatus;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Author;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Country;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Post;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\User;
use Ssjowowo\FilamentReportSuite\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

function createUser(array $attributes = []): User
{
    return User::query()->create([
        'name' => 'Test user',
        'email' => fake()->unique()->safeEmail(),
        'password' => 'secret',
        ...$attributes,
    ]);
}

/**
 * Countries, authors and posts covering the cases the compiler tests need.
 *
 * Bob's country (code "XX") and the archived post "Delta" are hidden by their resources' queries.
 */
function seedBlog(): void
{
    $greece = Country::query()->create(['name' => 'Greece', 'code' => 'GR']);
    $hidden = Country::query()->create(['name' => 'Hidden land', 'code' => 'XX']);

    $alice = Author::query()->create(['name' => 'Alice', 'email' => 'alice@example.com', 'country_id' => $greece->id, 'is_active' => true]);
    $bob = Author::query()->create(['name' => 'Bob', 'email' => null, 'country_id' => $hidden->id, 'is_active' => false]);
    $carol = Author::query()->create(['name' => 'Carol', 'email' => 'carol@example.org', 'country_id' => null, 'is_active' => true]);

    Post::query()->create(['title' => 'Alpha', 'author_id' => $alice->id, 'status' => PostStatus::Published, 'views' => 100, 'rating' => 4.5, 'is_featured' => true, 'published_on' => '2026-01-10', 'published_at' => '2026-01-10 09:00:00']);
    Post::query()->create(['title' => 'Beta', 'author_id' => $bob->id, 'status' => PostStatus::Draft, 'views' => 20, 'rating' => null, 'is_featured' => false]);
    Post::query()->create(['title' => 'Gamma', 'author_id' => $carol->id, 'status' => PostStatus::Published, 'views' => 300, 'rating' => 3.0, 'is_featured' => false, 'published_on' => '2026-03-05', 'published_at' => '2026-03-05 18:30:00']);
    Post::query()->create(['title' => 'Delta', 'author_id' => $alice->id, 'status' => PostStatus::Archived, 'views' => 999, 'rating' => 5.0, 'is_featured' => true, 'published_on' => '2026-02-15']);
    Post::query()->create(['title' => 'Epsilon', 'author_id' => null, 'status' => PostStatus::Draft, 'views' => 50, 'rating' => 2.5, 'is_featured' => false, 'published_on' => '2026-02-01']);
}

/**
 * @param  array<string, mixed>  $definition
 */
function compileReport(array $definition, array $parameters = []): ReportResult
{
    return app(ReportCompiler::class)->compile(ReportDefinition::fromArray($definition), parameters: $parameters);
}

/**
 * The report's rows as lists of raw values, in the report's order.
 *
 * @return list<list<mixed>>
 */
function resultRows(ReportResult $report): array
{
    $aliases = array_map(fn (ResultColumn $column): string => $column->alias, $report->columns());
    $rows = [];

    foreach ($report->rows() as $row) {
        $rows[] = array_map(fn (string $alias): mixed => is_numeric($row[$alias] ?? null) ? $row[$alias] + 0 : ($row[$alias] ?? null), $aliases);
    }

    return $rows;
}

/**
 * The values of the report's first column, in the report's sort order.
 *
 * @return list<mixed>
 */
function firstColumn(ReportResult $report): array
{
    return array_column(resultRows($report), 0);
}

/**
 * A saved report owned by the given user. The default lists posts by views.
 *
 * @param  array<string, mixed>  $definition
 * @param  array<string, mixed>  $attributes
 */
function createReport(User $owner, array $definition = [], array $attributes = []): Report
{
    $report = new Report([
        'panel' => 'admin',
        'name' => 'Popular posts',
        'source' => 'post',
        'definition' => [
            'columns' => [['field' => 'title'], ['field' => 'views'], ['field' => 'author.name']],
            'sorts' => [['field' => 'views', 'direction' => 'desc']],
            ...$definition,
        ],
        ...$attributes,
    ]);
    $report->owner()->associate($owner);
    $report->save();

    return $report;
}
