<?php

use Illuminate\Support\Arr;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ListReports;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;

/**
 * @return array<string, string>
 */
function translations(string $locale): array
{
    return Arr::dot(require __DIR__."/../../resources/lang/{$locale}/reports.php");
}

/**
 * @return list<string>
 */
function translatedLocales(): array
{
    return array_values(array_diff(array_map(basename(...), glob(__DIR__.'/../../resources/lang/*', GLOB_ONLYDIR) ?: []), ['en']));
}

it('ships translations', function (): void {
    expect(translatedLocales())->toContain('el', 'de', 'fr', 'es', 'it', 'pt_BR', 'nl', 'pl', 'cs', 'ro', 'bg', 'uk', 'ru');
});

it('translates every English string, with the same placeholders', function (string $locale): void {
    $english = translations('en');
    $translated = translations($locale);

    expect(array_keys($translated))->toEqualCanonicalizing(array_keys($english));

    foreach ($english as $key => $text) {
        preg_match_all('/:[a-z_]+/', $text, $englishPlaceholders);
        preg_match_all('/:[a-z_]+/', (string) $translated[$key], $translatedPlaceholders);

        expect(array_values(array_unique($translatedPlaceholders[0])))
            ->toEqualCanonicalizing(array_values(array_unique($englishPlaceholders[0])), "Placeholders differ for [{$locale}.{$key}].")
            ->and(trim((string) $translated[$key]))->not->toBe('', "[{$locale}.{$key}] is empty.");
    }
})->with(fn (): array => translatedLocales());

it('chooses a plural form for every count', function (string $locale): void {
    foreach (translations('en') as $key => $text) {
        if (! str_contains($text, '|')) {
            continue;
        }

        foreach ([0, 1, 2, 5, 21, 1000] as $count) {
            $chosen = trans_choice("filament-report-suite::reports.{$key}", $count, ['count' => $count, 'shown' => min($count, 10), 'total' => $count], $locale);

            expect($chosen)->not->toBe('')
                ->not->toMatch('/^\s*[\[{]/', "[{$locale}.{$key}] has no form for {$count}: {$chosen}")
                ->not->toContain('|');
        }
    }
})->with(fn (): array => translatedLocales());

it('keeps formula placeholders usable as field names', function (string $locale): void {
    foreach (translations($locale) as $key => $text) {
        if (str_starts_with($key, 'formulas.placeholders.')) {
            expect($text)->not->toContain('[')->not->toContain(']')->not->toContain("'");
        }
    }
})->with(fn (): array => translatedLocales());

it('renders the report pages in every language', function (string $locale): void {
    $this->actingAs($user = createUser());
    seedBlog();
    app()->setLocale($locale);

    $report = createReport($user, [
        'calculations' => [['key' => 'reach', 'label' => 'Reach', 'expression' => '{views} * 2']],
        'columns' => [['field' => 'title'], ['field' => 'calc:reach', 'total' => 'sum']],
    ]);

    Pest\Livewire\livewire(ListReports::class)->assertOk();
    Pest\Livewire\livewire(EditReport::class, ['record' => $report->getRouteKey()])
        ->assertOk()
        ->assertSee(__('filament-report-suite::reports.formulas.help_heading'));
    Pest\Livewire\livewire(RunReport::class, ['record' => $report->getRouteKey()])->assertOk();
})->with(fn (): array => translatedLocales());
