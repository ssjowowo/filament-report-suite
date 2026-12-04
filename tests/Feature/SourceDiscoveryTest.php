<?php

use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;
use Ssjowowo\FilamentReportSuite\Sources\RelationType;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Enums\PostStatus;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Post;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Policies\CountryPolicy;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources\PostResource;

function registry(): SourceRegistry
{
    return app(SourceRegistry::class);
}

beforeEach(function (): void {
    $this->actingAs(createUser());
});

it('discovers a source for each of the panel\'s resources, except reports and models without a table', function (): void {
    expect(array_keys(registry()->all()))->toEqualCanonicalizing(['author', 'country', 'post']);

    $post = registry()->find('post');

    expect($post->model)->toBe(Post::class)
        ->and($post->resource)->toBe(PostResource::class)
        ->and($post->label())->toBe('Posts');
});

it('leaves out hidden, encrypted, structured and sensitive columns', function (): void {
    $fields = array_keys(registry()->find('author')->fields);

    expect($fields)->toContain('id', 'name', 'email', 'is_active', 'created_at')
        ->not->toContain('internal_notes')
        ->not->toContain('secret_note')
        ->not->toContain('settings')
        ->not->toContain('api_token');
});

it('leaves out models listed in the config', function (): void {
    config()->set('filament-report-suite.discovery.excluded_models', [Post::class]);
    registry()->flush();

    expect(array_keys(registry()->all()))->toEqualCanonicalizing(['author', 'country']);
});

it('detects field types from casts and column types', function (): void {
    $fields = registry()->find('post')->fields;

    expect($fields['title']->type)->toBe(FieldType::String)
        ->and($fields['views']->type)->toBe(FieldType::Integer)
        ->and($fields['rating']->type)->toBe(FieldType::Decimal)
        ->and($fields['is_featured']->type)->toBe(FieldType::Boolean)
        ->and($fields['published_on']->type)->toBe(FieldType::Date)
        ->and($fields['published_at']->type)->toBe(FieldType::DateTime)
        ->and($fields['created_at']->type)->toBe(FieldType::DateTime)
        ->and($fields['status']->type)->toBe(FieldType::Enum)
        ->and($fields['status']->options())->toBe(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'])
        ->and($fields['status']->formatEnumValue(PostStatus::Archived->value))->toBe('Archived');
});

it('discovers single-record relationships but not to-many, one-of-many or polymorphic ones', function (): void {
    expect(array_keys(registry()->find('post')->relations))->toBe(['author']);

    $relations = registry()->find('author')->relations;

    expect(array_keys($relations))->toBe(['country', 'profile'])
        ->and($relations['country']->type)->toBe(RelationType::BelongsTo)
        ->and($relations['profile']->type)->toBe(RelationType::HasOne);
});

it('replaces foreign keys of joinable relationships with the related record\'s fields', function (): void {
    expect(registry()->find('post')->fields)->not->toHaveKey('author_id')
        ->and(registry()->find('author')->fields)->not->toHaveKey('country_id');
});

it('offers fields of related sources, grouped by relationship and up to the configured depth', function (): void {
    $options = registry()->fieldOptions(registry()->find('post'));

    expect(array_keys($options))->toBe(['Posts', 'Author', 'Author › Country'])
        ->and($options['Posts'])->toHaveKey('title', 'Title')
        ->and($options['Author'])->toHaveKey('author.name', 'Name')
        ->and($options['Author › Country'])->toHaveKey('author.country.name', 'Name');

    // Profiles have no resource, so they can't be reached.
    expect(collect($options)->flatMap(fn (array $group): array => array_keys($group)))->not->toContain('author.profile.bio');

    config()->set('filament-report-suite.discovery.max_relation_depth', 1);

    expect(array_keys(registry()->fieldOptions(registry()->find('post'))))->toBe(['Posts', 'Author']);
});

it('hides sources and related fields the user is not allowed to view', function (): void {
    CountryPolicy::$canViewAny = false;

    expect(array_keys(registry()->accessible()))->toEqualCanonicalizing(['author', 'post'])
        ->and(array_keys(registry()->fieldOptions(registry()->find('post'))))->toBe(['Posts', 'Author']);

    registry()->resolve(registry()->find('post'), 'author.country.name');
})->throws(InvalidReportDefinition::class, 'You don\'t have access to the field "author.country.name".');

it('resolves field paths with readable labels', function (): void {
    $field = registry()->resolve(registry()->find('post'), 'author.country.name');

    expect($field->label())->toBe('Author › Country › Name')
        ->and($field->relationPath())->toBe('author.country')
        ->and($field->field->column)->toBe('name');
});

it('rejects paths that do not exist or go deeper than allowed', function (string $path): void {
    registry()->resolve(registry()->find('post'), $path);
})->throws(InvalidReportDefinition::class)->with([
    'unknown column' => 'nope',
    'unknown relationship' => 'editor.name',
    'hidden column' => 'author.internal_notes',
    'relationship without a resource' => 'author.profile.bio',
    'too deep' => 'author.country.author.name',
]);
