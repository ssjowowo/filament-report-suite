<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;

/**
 * Lets people write formulas with field names, such as `[Author › Name]`, while formulas are saved
 * with field paths, such as `{author.name}`, which don't change with the language or a renamed label.
 *
 * Paths in braces can still be typed, and fields whose name isn't unique keep their path.
 */
final class FormulaFields
{
    /**
     * @var array<string, string> Field names keyed by path.
     */
    protected array $names = [];

    /**
     * @var array<string, string> Paths keyed by lowercase field name.
     */
    protected array $paths = [];

    /**
     * @param  array<string, array<string, string>>  $groups  Field labels keyed by path, grouped by the source or relationship they belong to, as given by SourceRegistry::fieldOptions().
     */
    public function __construct(array $groups, ?string $rootGroup = null)
    {
        $counts = [];
        $names = [];

        foreach ($groups as $group => $fields) {
            foreach ($fields as $path => $label) {
                $name = $group === $rootGroup ? $label : "{$group} › {$label}";
                $names[$path] = $name;
                $key = mb_strtolower($name);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        foreach ($names as $path => $name) {
            if ($counts[mb_strtolower($name)] === 1 && ! str_contains($name, '[') && ! str_contains($name, ']')) {
                $this->names[$path] = $name;
                $this->paths[mb_strtolower($name)] = $path;
            }
        }
    }

    /**
     * The fields of a source that the current user can access.
     */
    public static function forSource(?string $source): self
    {
        $registry = app(SourceRegistry::class);
        $resolved = $source === null ? null : ($registry->accessible()[$source] ?? null);

        if ($resolved === null) {
            return new self([]);
        }

        return new self($registry->fieldOptions($resolved), $resolved->label());
    }

    /**
     * How a field is written in a formula: its name in brackets, or its path in braces when its name isn't unique.
     */
    public function reference(string $path): string
    {
        return isset($this->names[$path]) ? "[{$this->names[$path]}]" : "{{$path}}";
    }

    /**
     * Replaces `{path}` references with `[Field name]` references, leaving text in quotes alone.
     */
    public function toNames(string $expression): string
    {
        return $this->replace($expression, '{', '}', function (string $path, string $original): string {
            return isset($this->names[trim($path)]) ? '['.$this->names[trim($path)].']' : $original;
        });
    }

    /**
     * Replaces `[Field name]` references with `{path}` references, leaving text in quotes alone.
     *
     * @throws InvalidExpression When a name doesn't match a field.
     */
    public function toPaths(string $expression): string
    {
        return $this->replace($expression, '[', ']', function (string $name): string {
            $path = $this->paths[mb_strtolower(trim($name))] ?? null;

            if ($path === null) {
                throw InvalidExpression::make('unknown_field', ['field' => trim($name)]);
            }

            return "{{$path}}";
        });
    }

    /**
     * Inserts text where the cursor is, as the formula editor's pickers do.
     *
     * A selection is replaced, and so is a reference with the cursor inside its brackets, whether it's
     * a field name such as `[Views]` or a placeholder such as `[number]`. A cursor just before or after
     * a placeholder replaces it too, while one just before or after a field name inserts next to it.
     * Afterwards the next
     * placeholder from the insertion on is selected, so it can be replaced next; otherwise the cursor
     * goes after the inserted text. Positions count characters, like the browser's selection.
     *
     * @return array{expression: string, start: int, end: int}
     */
    public function insert(string $expression, string $text, ?int $start = null, ?int $end = null): array
    {
        $length = mb_strlen($expression);
        $start = max(0, min($start ?? $length, $length));
        $end = max(0, min($end ?? $start, $length));

        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        $replacingReference = false;

        if ($start === $end) {
            foreach ($this->references($expression) as [$open, $close, $name]) {
                if ($start < $open || $start > $close + 1) {
                    continue;
                }

                $isInside = $start > $open && $start <= $close;

                if ($isInside || ! $this->isFieldName($name)) {
                    [$start, $end] = [$open, $close + 1];
                    $replacingReference = true;
                }

                break;
            }
        }

        $before = mb_substr($expression, 0, $start);
        $after = mb_substr($expression, $end);

        if (! $replacingReference && $start === $end) {
            if ($before !== '' && ! preg_match('/[\s(,]$/u', $before)) {
                $text = ' '.$text;
            }

            if ($after !== '' && ! preg_match('/^[\s),]/u', $after)) {
                $text .= ' ';
            }
        }

        $expression = $before.$text.$after;
        $caret = $start + mb_strlen($text);

        foreach ($this->references($expression) as [$open, $close, $name]) {
            if ($open >= $start && ! $this->isFieldName($name)) {
                return ['expression' => $expression, 'start' => $open, 'end' => $close + 1];
            }
        }

        return ['expression' => $expression, 'start' => $caret, 'end' => $caret];
    }

    public function isFieldName(string $name): bool
    {
        return isset($this->paths[mb_strtolower(trim($name))]);
    }

    /**
     * The `[...]` references in a formula, outside quoted text, with the character positions of their brackets.
     *
     * @return list<array{0: int, 1: int, 2: string}>
     */
    protected function references(string $expression): array
    {
        $characters = mb_str_split($expression);
        $count = count($characters);
        $references = [];
        $position = 0;

        while ($position < $count) {
            if ($characters[$position] === "'") {
                $position++;

                while ($position < $count) {
                    if ($characters[$position] === "'" && ($characters[$position + 1] ?? null) === "'") {
                        $position += 2;

                        continue;
                    }

                    if ($characters[$position] === "'") {
                        break;
                    }

                    $position++;
                }

                $position++;

                continue;
            }

            if ($characters[$position] === '[') {
                $close = $position + 1;

                while ($close < $count && $characters[$close] !== ']') {
                    $close++;
                }

                if ($close >= $count) {
                    break;
                }

                $references[] = [$position, $close, implode('', array_slice($characters, $position + 1, $close - $position - 1))];
                $position = $close + 1;

                continue;
            }

            $position++;
        }

        return $references;
    }

    /**
     * @param  callable(string, string): string  $replace  Receives the text between the delimiters and the whole reference.
     */
    protected function replace(string $expression, string $open, string $close, callable $replace): string
    {
        $result = '';
        $length = strlen($expression);
        $position = 0;

        while ($position < $length) {
            $character = $expression[$position];

            if ($character === "'") {
                $end = $this->stringEnd($expression, $position);
                $result .= substr($expression, $position, $end - $position);
                $position = $end;

                continue;
            }

            if ($character === $open) {
                $end = strpos($expression, $close, $position + 1);

                if ($end === false) {
                    if ($open === '[') {
                        throw InvalidExpression::make('unclosed_field_name');
                    }

                    return $result.substr($expression, $position);
                }

                $original = substr($expression, $position, $end - $position + 1);
                $result .= $replace(substr($expression, $position + 1, $end - $position - 1), $original);
                $position = $end + 1;

                continue;
            }

            $result .= $character;
            $position++;
        }

        return $result;
    }

    /**
     * The position just after a quoted string that starts at the given position, where a quote is escaped by doubling it.
     */
    protected function stringEnd(string $expression, int $start): int
    {
        $length = strlen($expression);
        $position = $start + 1;

        while ($position < $length) {
            if ($expression[$position] === "'") {
                if (($expression[$position + 1] ?? null) === "'") {
                    $position += 2;

                    continue;
                }

                return $position + 1;
            }

            $position++;
        }

        return $length;
    }
}
