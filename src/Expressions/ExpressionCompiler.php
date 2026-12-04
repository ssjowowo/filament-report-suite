<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

use Closure;
use Illuminate\Database\Grammar;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\BinaryNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\FieldNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\FunctionNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\LiteralNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\Node;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\UnaryNode;
use Ssjowowo\FilamentReportSuite\Query\FieldRef;
use Ssjowowo\FilamentReportSuite\Query\SqlDialect;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;

/**
 * Turns a parsed formula into SQL. Field references are resolved through a callback, so they
 * go through the same access checks and joins as any other field in the report.
 */
class ExpressionCompiler
{
    /**
     * @param  Closure(string): FieldRef  $resolveField
     */
    public function __construct(
        protected SqlDialect $dialect,
        protected Grammar $grammar,
        protected Closure $resolveField,
    ) {}

    public function compile(Node $node): CompiledExpression
    {
        return match (true) {
            $node instanceof LiteralNode => $this->literal($node),
            $node instanceof FieldNode => $this->field($node),
            $node instanceof UnaryNode => $this->unary($node),
            $node instanceof BinaryNode => $this->binary($node),
            $node instanceof FunctionNode => $this->function($node),
            default => throw InvalidExpression::make('unexpected_end'),
        };
    }

    protected function literal(LiteralNode $node): CompiledExpression
    {
        return match (true) {
            $node->value === null => new CompiledExpression('NULL', null),
            is_bool($node->value) => new CompiledExpression($this->dialect->boolean($node->value), FieldType::Boolean),
            is_int($node->value) => new CompiledExpression((string) $node->value, FieldType::Integer),
            is_float($node->value) => new CompiledExpression(rtrim(rtrim(sprintf('%.10F', $node->value), '0'), '.'), FieldType::Decimal),
            default => new CompiledExpression($this->dialect->quote($node->value), FieldType::String),
        };
    }

    protected function field(FieldNode $node): CompiledExpression
    {
        $field = ($this->resolveField)($node->path);

        return new CompiledExpression($field->sql($this->grammar), $field->type === FieldType::Enum ? FieldType::String : $field->type);
    }

    protected function unary(UnaryNode $node): CompiledExpression
    {
        $operand = $this->compile($node->operand);

        if ($node->operator === 'NOT') {
            return new CompiledExpression("(NOT {$operand->sql})", FieldType::Boolean);
        }

        $this->ensureNumeric($operand, '-');

        return new CompiledExpression("(-{$operand->sql})", $operand->type);
    }

    protected function binary(BinaryNode $node): CompiledExpression
    {
        $left = $this->compile($node->left);
        $right = $this->compile($node->right);

        return match ($node->operator) {
            '+', '-', '*' => $this->arithmetic($node->operator, $left, $right),
            '/' => $this->division($left, $right),
            'AND', 'OR' => new CompiledExpression("({$left->sql} {$node->operator} {$right->sql})", FieldType::Boolean),
            '!=' => new CompiledExpression("({$left->sql} <> {$right->sql})", FieldType::Boolean),
            default => new CompiledExpression("({$left->sql} {$node->operator} {$right->sql})", FieldType::Boolean),
        };
    }

    protected function arithmetic(string $operator, CompiledExpression $left, CompiledExpression $right): CompiledExpression
    {
        $this->ensureNumeric($left, $operator);
        $this->ensureNumeric($right, $operator);

        $type = $left->type === FieldType::Decimal || $right->type === FieldType::Decimal ? FieldType::Decimal : FieldType::Integer;

        return new CompiledExpression("({$left->sql} {$operator} {$right->sql})", $type);
    }

    protected function division(CompiledExpression $left, CompiledExpression $right): CompiledExpression
    {
        $this->ensureNumeric($left, '/');
        $this->ensureNumeric($right, '/');

        return new CompiledExpression($this->dialect->divide($left->sql, $right->sql), FieldType::Decimal);
    }

    protected function function(FunctionNode $node): CompiledExpression
    {
        $arguments = array_map($this->compile(...), $node->arguments);
        $sql = array_map(fn (CompiledExpression $argument): string => $argument->sql, $arguments);

        switch ($node->name) {
            case 'ABS':
                $this->ensureNumeric($arguments[0], 'ABS');

                return new CompiledExpression("ABS({$sql[0]})", $arguments[0]->type);

            case 'ROUND':
                $this->ensureNumeric($arguments[0], 'ROUND');
                $precision = $node->arguments[1] ?? new LiteralNode(0);

                if (! $precision instanceof LiteralNode || ! is_int($precision->value) || $precision->value < 0 || $precision->value > 10) {
                    throw InvalidExpression::make('round_precision');
                }

                return new CompiledExpression($this->dialect->round($sql[0], $precision->value), $precision->value === 0 ? FieldType::Integer : FieldType::Decimal);

            case 'COALESCE':
                return new CompiledExpression('COALESCE('.implode(', ', $sql).')', $this->firstType($arguments));

            case 'CONCAT':
                return new CompiledExpression($this->dialect->concat($sql), FieldType::String);

            case 'UPPER':
            case 'LOWER':
                return new CompiledExpression("{$node->name}({$sql[0]})", FieldType::String);

            case 'IF':
                return new CompiledExpression("(CASE WHEN {$sql[0]} THEN {$sql[1]} ELSE {$sql[2]} END)", $this->firstType([$arguments[1], $arguments[2]]));

            case 'DAYS_BETWEEN':
                $this->ensureTemporal($arguments[0], 'DAYS_BETWEEN');
                $this->ensureTemporal($arguments[1], 'DAYS_BETWEEN');

                return new CompiledExpression($this->dialect->daysBetween($sql[0], $sql[1]), FieldType::Integer);

            case 'YEAR':
                $this->ensureTemporal($arguments[0], 'YEAR');

                return new CompiledExpression($this->dialect->year($sql[0]), FieldType::Integer);

            case 'MONTH':
                $this->ensureTemporal($arguments[0], 'MONTH');

                return new CompiledExpression($this->dialect->month($sql[0]), FieldType::Integer);

            default: // TODAY
                return new CompiledExpression($this->dialect->today(), FieldType::Date);
        }
    }

    /**
     * @param  list<CompiledExpression>  $arguments
     */
    protected function firstType(array $arguments): FieldType
    {
        foreach ($arguments as $argument) {
            if ($argument->type !== null) {
                return $argument->type;
            }
        }

        return FieldType::String;
    }

    protected function ensureNumeric(CompiledExpression $expression, string $operator): void
    {
        if ($expression->type !== null && ! $expression->type->isNumeric()) {
            throw InvalidExpression::make('needs_numbers', ['operator' => $operator]);
        }
    }

    protected function ensureTemporal(CompiledExpression $expression, string $function): void
    {
        if ($expression->type !== null && ! $expression->type->isTemporal() && $expression->type !== FieldType::String) {
            throw InvalidExpression::make('needs_dates', ['function' => $function]);
        }
    }
}
