<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Ssjowowo\FilamentReportSuite\Definition\DatePeriod;
use Ssjowowo\FilamentReportSuite\Definition\FilterValueKind;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportParameter;
use Ssjowowo\FilamentReportSuite\Query\FieldRef;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;

/**
 * Inputs for the values a report asks for when it runs.
 */
class ParameterFields
{
    /**
     * @return list<Component|Field>
     */
    public static function make(ReportDefinition $definition): array
    {
        $components = [];

        foreach ($definition->parameters() as $parameter) {
            try {
                $field = app(ReportCompiler::class)->resolveField($definition, $parameter->condition->field);
            } catch (InvalidReportDefinition) {
                continue;
            }

            $component = static::component($parameter, $field);

            if ($component !== null) {
                $components[] = $component;
            }
        }

        return $components;
    }

    /**
     * Default values: each parameter's saved filter value.
     *
     * @return array<string, mixed>
     */
    public static function defaults(ReportDefinition $definition): array
    {
        return collect($definition->parameters())
            ->mapWithKeys(fn (ReportParameter $parameter): array => [$parameter->key => $parameter->condition->value])
            ->all();
    }

    public static function label(ReportParameter $parameter, FieldRef $field): string
    {
        return $parameter->label ?: "{$field->label} {$parameter->condition->operator->getLabel($field->type)}";
    }

    protected static function component(ReportParameter $parameter, FieldRef $field): Component|Field|null
    {
        $key = $parameter->key;
        $label = static::label($parameter, $field);
        $enum = $field->type === FieldType::Enum;
        $inputType = match (true) {
            $field->type->isTemporal() => 'date',
            $field->type->isNumeric() => 'number',
            default => 'text',
        };

        return match ($parameter->condition->operator->valueKind()) {
            FilterValueKind::None => null,
            FilterValueKind::Period => Select::make($key)->label($label)->options(DatePeriod::options()),
            FilterValueKind::Range => Fieldset::make($label)->schema([
                TextInput::make("{$key}.0")->label(__('filament-report-suite::reports.fields.from'))->type($inputType),
                TextInput::make("{$key}.1")->label(__('filament-report-suite::reports.fields.to'))->type($inputType),
            ])->columns(2),
            FilterValueKind::Multiple => $enum
                ? Select::make($key)->label($label)->options($field->field?->options() ?? [])->multiple()
                : TagsInput::make($key)->label($label),
            FilterValueKind::Single => $enum
                ? Select::make($key)->label($label)->options($field->field?->options() ?? [])
                : TextInput::make($key)->label($label)->type($inputType),
        };
    }
}
