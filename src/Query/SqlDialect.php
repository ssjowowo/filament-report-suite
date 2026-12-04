<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Illuminate\Database\Connection;
use Ssjowowo\FilamentReportSuite\Definition\DateBucket;
use Ssjowowo\FilamentReportSuite\Expressions\InvalidExpression;

/**
 * The SQL that differs between database engines. Arguments are SQL fragments that are already safe.
 */
class SqlDialect
{
    /**
     * @var 'mysql'|'pgsql'|'sqlite'|'sqlsrv'
     */
    protected string $driver;

    public function __construct(protected Connection $connection)
    {
        $this->driver = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => 'mysql',
            'pgsql' => 'pgsql',
            'sqlite' => 'sqlite',
            'sqlsrv' => 'sqlsrv',
            default => throw InvalidExpression::make('unsupported_database', ['driver' => $connection->getDriverName()]),
        };
    }

    /**
     * @return 'mysql'|'pgsql'|'sqlite'|'sqlsrv'
     */
    public function driver(): string
    {
        return $this->driver;
    }

    public function quote(string $value): string
    {
        return $this->connection->getPdo()->quote($value);
    }

    public function boolean(bool $value): string
    {
        return match ($this->driver) {
            'pgsql' => $value ? 'TRUE' : 'FALSE',
            default => $value ? '1' : '0',
        };
    }

    public function divide(string $left, string $right): string
    {
        return match ($this->driver) {
            'sqlite' => "(CAST({$left} AS REAL) / NULLIF({$right}, 0))",
            'pgsql' => "(CAST({$left} AS NUMERIC) / NULLIF({$right}, 0))",
            'sqlsrv' => "(CAST({$left} AS DECIMAL(38, 10)) / NULLIF({$right}, 0))",
            'mysql' => "({$left} / NULLIF({$right}, 0))",
        };
    }

    /**
     * @param  list<string>  $parts
     */
    public function concat(array $parts): string
    {
        return match ($this->driver) {
            'mysql' => 'CONCAT('.implode(', ', array_map(fn (string $part): string => "COALESCE(CAST({$part} AS CHAR), '')", $parts)).')',
            'sqlsrv' => 'CONCAT('.implode(', ', $parts).', \'\')',
            default => '('.implode(' || ', array_map(fn (string $part): string => "COALESCE(CAST({$part} AS TEXT), '')", $parts)).')',
        };
    }

    public function round(string $value, int $precision): string
    {
        return match ($this->driver) {
            'pgsql' => "ROUND(CAST({$value} AS NUMERIC), {$precision})",
            default => "ROUND({$value}, {$precision})",
        };
    }

    public function daysBetween(string $from, string $to): string
    {
        return match ($this->driver) {
            'mysql' => "DATEDIFF({$to}, {$from})",
            'pgsql' => "(CAST({$to} AS DATE) - CAST({$from} AS DATE))",
            'sqlite' => "CAST(julianday(date({$to})) - julianday(date({$from})) AS INTEGER)",
            'sqlsrv' => "DATEDIFF(day, {$from}, {$to})",
        };
    }

    public function year(string $date): string
    {
        return match ($this->driver) {
            'mysql', 'sqlsrv' => "YEAR({$date})",
            'pgsql' => "CAST(EXTRACT(YEAR FROM {$date}) AS INTEGER)",
            'sqlite' => "CAST(strftime('%Y', {$date}) AS INTEGER)",
        };
    }

    public function month(string $date): string
    {
        return match ($this->driver) {
            'mysql', 'sqlsrv' => "MONTH({$date})",
            'pgsql' => "CAST(EXTRACT(MONTH FROM {$date}) AS INTEGER)",
            'sqlite' => "CAST(strftime('%m', {$date}) AS INTEGER)",
        };
    }

    public function today(): string
    {
        return match ($this->driver) {
            'mysql' => 'CURRENT_DATE()',
            'pgsql' => 'CURRENT_DATE',
            'sqlite' => "date('now')",
            'sqlsrv' => 'CAST(GETDATE() AS DATE)',
        };
    }

    /**
     * Groups a date into a sortable string such as `2026-03-05`, `2026-W09`, `2026-03`, `2026-Q1` or `2026`.
     */
    public function dateBucket(string $date, DateBucket $bucket): string
    {
        return match ($this->driver) {
            'mysql' => match ($bucket) {
                DateBucket::Day => "DATE_FORMAT({$date}, '%Y-%m-%d')",
                DateBucket::Week => "DATE_FORMAT({$date}, '%x-W%v')",
                DateBucket::Month => "DATE_FORMAT({$date}, '%Y-%m')",
                DateBucket::Quarter => "CONCAT(YEAR({$date}), '-Q', QUARTER({$date}))",
                DateBucket::Year => "DATE_FORMAT({$date}, '%Y')",
            },
            'pgsql' => match ($bucket) {
                DateBucket::Day => "to_char({$date}, 'YYYY-MM-DD')",
                DateBucket::Week => "to_char({$date}, 'IYYY-\"W\"IW')",
                DateBucket::Month => "to_char({$date}, 'YYYY-MM')",
                DateBucket::Quarter => "to_char({$date}, 'YYYY-\"Q\"Q')",
                DateBucket::Year => "to_char({$date}, 'YYYY')",
            },
            'sqlite' => match ($bucket) {
                DateBucket::Day => "strftime('%Y-%m-%d', {$date})",
                DateBucket::Week => "strftime('%Y-W%W', {$date})",
                DateBucket::Month => "strftime('%Y-%m', {$date})",
                DateBucket::Quarter => "(strftime('%Y', {$date}) || '-Q' || ((CAST(strftime('%m', {$date}) AS INTEGER) + 2) / 3))",
                DateBucket::Year => "strftime('%Y', {$date})",
            },
            'sqlsrv' => match ($bucket) {
                DateBucket::Day => "FORMAT({$date}, 'yyyy-MM-dd')",
                DateBucket::Week => "CONCAT(YEAR({$date}), '-W', RIGHT('0' + CAST(DATEPART(ISO_WEEK, {$date}) AS VARCHAR(2)), 2))",
                DateBucket::Month => "FORMAT({$date}, 'yyyy-MM')",
                DateBucket::Quarter => "CONCAT(YEAR({$date}), '-Q', DATEPART(QUARTER, {$date}))",
                DateBucket::Year => "FORMAT({$date}, 'yyyy')",
            },
        };
    }
}
