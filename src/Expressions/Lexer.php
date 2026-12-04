<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

/**
 * Splits a formula such as `ROUND({price} * 1.19, 2)` into tokens.
 */
class Lexer
{
    protected const array OPERATORS = ['<=', '>=', '!=', '<>', '+', '-', '*', '/', '=', '<', '>'];

    /**
     * @return list<Token>
     */
    public function tokenize(string $expression): array
    {
        $tokens = [];
        $length = strlen($expression);
        $position = 0;

        while ($position < $length) {
            $character = $expression[$position];

            if (ctype_space($character)) {
                $position++;

                continue;
            }

            if (ctype_digit($character) || ($character === '.' && ctype_digit($expression[$position + 1] ?? ''))) {
                preg_match('/\G\d*\.?\d+(?:\.\d+)?/', $expression, $match, 0, $position);
                $tokens[] = new Token(TokenType::Number, $match[0], $position);
                $position += strlen($match[0]);

                continue;
            }

            if ($character === "'") {
                [$value, $end] = $this->readString($expression, $position);
                $tokens[] = new Token(TokenType::String, $value, $position);
                $position = $end;

                continue;
            }

            if ($character === '{') {
                $end = strpos($expression, '}', $position);

                if ($end === false) {
                    throw InvalidExpression::make('unclosed_field', ['position' => $position + 1]);
                }

                $path = trim(substr($expression, $position + 1, $end - $position - 1));

                if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/', $path)) {
                    throw InvalidExpression::make('invalid_field', ['field' => $path]);
                }

                $tokens[] = new Token(TokenType::Field, $path, $position);
                $position = $end + 1;

                continue;
            }

            if (ctype_alpha($character) || $character === '_') {
                preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $expression, $match, 0, $position);
                $tokens[] = new Token(TokenType::Identifier, strtoupper($match[0]), $position);
                $position += strlen($match[0]);

                continue;
            }

            $tokens[] = match ($character) {
                '(' => new Token(TokenType::OpenParenthesis, '(', $position),
                ')' => new Token(TokenType::CloseParenthesis, ')', $position),
                ',' => new Token(TokenType::Comma, ',', $position),
                default => $this->readOperator($expression, $position),
            };

            $position += strlen(end($tokens)->value);
        }

        $tokens[] = new Token(TokenType::End, '', $length);

        return $tokens;
    }

    /**
     * Reads a single-quoted string, where a quote is escaped by doubling it (`'it''s'`).
     *
     * @return array{0: string, 1: int}
     */
    protected function readString(string $expression, int $start): array
    {
        $value = '';
        $position = $start + 1;
        $length = strlen($expression);

        while ($position < $length) {
            if ($expression[$position] === "'") {
                if (($expression[$position + 1] ?? null) === "'") {
                    $value .= "'";
                    $position += 2;

                    continue;
                }

                return [$value, $position + 1];
            }

            $value .= $expression[$position];
            $position++;
        }

        throw InvalidExpression::make('unclosed_string', ['position' => $start + 1]);
    }

    protected function readOperator(string $expression, int $position): Token
    {
        foreach (static::OPERATORS as $operator) {
            if (substr($expression, $position, strlen($operator)) === $operator) {
                return new Token(TokenType::Operator, $operator === '<>' ? '!=' : $operator, $position);
            }
        }

        throw InvalidExpression::make('unexpected_character', ['character' => $expression[$position], 'position' => $position + 1]);
    }
}
