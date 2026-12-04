<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

use Ssjowowo\FilamentReportSuite\Expressions\Nodes\BinaryNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\FieldNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\FunctionNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\LiteralNode;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\Node;
use Ssjowowo\FilamentReportSuite\Expressions\Nodes\UnaryNode;

/**
 * Parses a formula into a tree of nodes.
 *
 * Precedence, lowest first: OR, AND, NOT, comparisons, + and -, * and /, unary minus.
 */
class Parser
{
    /**
     * The functions formulas may call, with their minimum and maximum number of arguments (null = unlimited).
     *
     * @var array<string, array{0: int, 1: int|null}>
     */
    public const array FUNCTIONS = [
        'ABS' => [1, 1],
        'ROUND' => [1, 2],
        'COALESCE' => [2, null],
        'CONCAT' => [1, null],
        'UPPER' => [1, 1],
        'LOWER' => [1, 1],
        'IF' => [3, 3],
        'DAYS_BETWEEN' => [2, 2],
        'YEAR' => [1, 1],
        'MONTH' => [1, 1],
        'TODAY' => [0, 0],
    ];

    protected const int MAX_LENGTH = 1000;

    /**
     * @var list<Token>
     */
    protected array $tokens = [];

    protected int $position = 0;

    public function __construct(protected Lexer $lexer = new Lexer) {}

    public function parse(string $expression): Node
    {
        if (blank($expression)) {
            throw InvalidExpression::make('empty');
        }

        if (strlen($expression) > static::MAX_LENGTH) {
            throw InvalidExpression::make('too_long', ['max' => static::MAX_LENGTH]);
        }

        $this->tokens = $this->lexer->tokenize($expression);
        $this->position = 0;

        $node = $this->parseOr();

        if (! $this->current()->is(TokenType::End)) {
            throw $this->unexpected();
        }

        return $node;
    }

    protected function parseOr(): Node
    {
        $node = $this->parseAnd();

        while ($this->current()->is(TokenType::Identifier, 'OR')) {
            $this->advance();
            $node = new BinaryNode('OR', $node, $this->parseAnd());
        }

        return $node;
    }

    protected function parseAnd(): Node
    {
        $node = $this->parseNot();

        while ($this->current()->is(TokenType::Identifier, 'AND')) {
            $this->advance();
            $node = new BinaryNode('AND', $node, $this->parseNot());
        }

        return $node;
    }

    protected function parseNot(): Node
    {
        if ($this->current()->is(TokenType::Identifier, 'NOT')) {
            $this->advance();

            return new UnaryNode('NOT', $this->parseNot());
        }

        return $this->parseComparison();
    }

    protected function parseComparison(): Node
    {
        $node = $this->parseAdditive();

        if ($this->current()->type === TokenType::Operator && in_array($this->current()->value, ['=', '!=', '<', '>', '<=', '>='], true)) {
            $operator = $this->advance()->value;
            $node = new BinaryNode($operator, $node, $this->parseAdditive());
        }

        return $node;
    }

    protected function parseAdditive(): Node
    {
        $node = $this->parseMultiplicative();

        while ($this->current()->is(TokenType::Operator, '+') || $this->current()->is(TokenType::Operator, '-')) {
            $operator = $this->advance()->value;
            $node = new BinaryNode($operator, $node, $this->parseMultiplicative());
        }

        return $node;
    }

    protected function parseMultiplicative(): Node
    {
        $node = $this->parseUnary();

        while ($this->current()->is(TokenType::Operator, '*') || $this->current()->is(TokenType::Operator, '/')) {
            $operator = $this->advance()->value;
            $node = new BinaryNode($operator, $node, $this->parseUnary());
        }

        return $node;
    }

    protected function parseUnary(): Node
    {
        if ($this->current()->is(TokenType::Operator, '-')) {
            $this->advance();

            return new UnaryNode('-', $this->parseUnary());
        }

        if ($this->current()->is(TokenType::Operator, '+')) {
            $this->advance();

            return $this->parseUnary();
        }

        return $this->parsePrimary();
    }

    protected function parsePrimary(): Node
    {
        $token = $this->current();

        switch ($token->type) {
            case TokenType::Number:
                $this->advance();

                return new LiteralNode(str_contains($token->value, '.') ? (float) $token->value : (int) $token->value);

            case TokenType::String:
                $this->advance();

                return new LiteralNode($token->value);

            case TokenType::Field:
                $this->advance();

                return new FieldNode($token->value);

            case TokenType::OpenParenthesis:
                $this->advance();
                $node = $this->parseOr();
                $this->expect(TokenType::CloseParenthesis);

                return $node;

            case TokenType::Identifier:
                return match ($token->value) {
                    'TRUE' => $this->literal(true),
                    'FALSE' => $this->literal(false),
                    'NULL' => $this->literal(null),
                    default => $this->parseFunction(),
                };

            default:
                throw $this->unexpected();
        }
    }

    protected function parseFunction(): Node
    {
        $name = $this->advance()->value;

        if (! array_key_exists($name, static::FUNCTIONS)) {
            throw InvalidExpression::make('unknown_function', ['function' => $name, 'functions' => implode(', ', array_keys(static::FUNCTIONS))]);
        }

        $this->expect(TokenType::OpenParenthesis);

        $arguments = [];

        if (! $this->current()->is(TokenType::CloseParenthesis)) {
            $arguments[] = $this->parseOr();

            while ($this->current()->is(TokenType::Comma)) {
                $this->advance();
                $arguments[] = $this->parseOr();
            }
        }

        $this->expect(TokenType::CloseParenthesis);

        [$min, $max] = static::FUNCTIONS[$name];

        if (count($arguments) < $min || ($max !== null && count($arguments) > $max)) {
            throw InvalidExpression::make('argument_count', ['function' => $name]);
        }

        return new FunctionNode($name, $arguments);
    }

    protected function literal(string|int|float|bool|null $value): LiteralNode
    {
        $this->advance();

        return new LiteralNode($value);
    }

    protected function current(): Token
    {
        return $this->tokens[$this->position];
    }

    protected function advance(): Token
    {
        return $this->tokens[$this->position++];
    }

    protected function expect(TokenType $type): Token
    {
        if (! $this->current()->is($type)) {
            throw $this->unexpected();
        }

        return $this->advance();
    }

    protected function unexpected(): InvalidExpression
    {
        $token = $this->current();

        return $token->is(TokenType::End)
            ? InvalidExpression::make('unexpected_end')
            : InvalidExpression::make('unexpected_token', ['token' => $token->value, 'position' => $token->position + 1]);
    }
}
