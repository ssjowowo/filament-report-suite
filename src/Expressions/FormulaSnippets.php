<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

/**
 * Ready-made formulas to start from, grouped by what they do. Words in angle brackets are
 * placeholders that the user replaces with fields, shown in their language as `[number]`.
 */
final class FormulaSnippets
{
    /**
     * @var array<string, array<string, string>>
     */
    public const array SNIPPETS = [
        'arithmetic' => [
            'add' => '<number> + <number>',
            'subtract' => '<number> - <number>',
            'multiply' => '<number> * <number>',
            'divide' => '<number> / <number>',
            'round' => 'ROUND(<number>, 2)',
            'absolute' => 'ABS(<number> - <number>)',
        ],
        'percentages' => [
            'percent_of' => 'ROUND(<number> / <total> * 100, 1)',
            'percent_change' => 'ROUND((<new value> - <old value>) / <old value> * 100, 1)',
        ],
        'dates' => [
            'days_between' => 'DAYS_BETWEEN(<start date>, <end date>)',
            'days_since' => 'DAYS_BETWEEN(<date>, TODAY())',
            'days_until' => 'DAYS_BETWEEN(TODAY(), <date>)',
            'year' => 'YEAR(<date>)',
            'month' => 'MONTH(<date>)',
        ],
        'text_and_conditions' => [
            'combine' => "CONCAT(<text>, ' ', <text>)",
            'default' => 'COALESCE(<number>, 0)',
            'if' => "IF(<field> = 'value', <number>, 0)",
            'upper' => 'UPPER(<text>)',
            'lower' => 'LOWER(<text>)',
        ],
    ];

    /**
     * Options for a select, grouped by category and keyed by snippet.
     *
     * @return array<string, array<string, string>>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::SNIPPETS as $category => $snippets) {
            $group = __("filament-report-suite::reports.formulas.categories.{$category}");

            foreach (array_keys($snippets) as $key) {
                $options[$group][$key] = __("filament-report-suite::reports.formulas.snippets.{$key}");
            }
        }

        return $options;
    }

    /**
     * The snippet's formula in the current language, e.g. `ROUND([number], 2)`.
     */
    public static function formula(string $key): ?string
    {
        foreach (self::SNIPPETS as $snippets) {
            if (isset($snippets[$key])) {
                return (string) preg_replace_callback(
                    '/<([a-z ]+)>/',
                    fn (array $match): string => '['.__('filament-report-suite::reports.formulas.placeholders.'.str_replace(' ', '_', $match[1])).']',
                    $snippets[$key],
                );
            }
        }

        return null;
    }
}
