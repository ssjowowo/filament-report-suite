<?php

namespace Ssjowowo\FilamentReportSuite\Sources;

use BackedEnum;
use Filament\Support\Contracts\HasLabel;

/**
 * A reportable database column of a source's model.
 */
final readonly class Field
{
    /**
     * @param  class-string<BackedEnum>|null  $enumClass
     */
    public function __construct(
        public string $column,
        public string $label,
        public FieldType $type,
        public ?string $enumClass = null,
    ) {}

    /**
     * Options for enum fields, keyed by the stored value.
     *
     * @return array<string|int, string>
     */
    public function options(): array
    {
        if ($this->enumClass === null) {
            return [];
        }

        return collect($this->enumClass::cases())
            ->mapWithKeys(fn (BackedEnum $case): array => [$case->value => self::enumLabel($case)])
            ->all();
    }

    public function formatEnumValue(mixed $value): mixed
    {
        if ($this->enumClass === null || $value === null) {
            return $value;
        }

        $case = $this->enumClass::tryFrom($value);

        return $case === null ? $value : self::enumLabel($case);
    }

    private static function enumLabel(BackedEnum $case): string
    {
        if ($case instanceof HasLabel) {
            return (string) $case->getLabel();
        }

        return __((string) str($case->name)->headline()->lower()->ucfirst());
    }
}
