<?php

declare(strict_types=1);

namespace Bavix\LaravelClickHouse\Database\Query;

use Bavix\LaravelClickHouse\Database\Connection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Macroable;
use Tinderbox\Clickhouse\Common\Format;
use Tinderbox\ClickhouseBuilder\Query\BaseBuilder;
use Tinderbox\ClickhouseBuilder\Query\Expression;
use Tinderbox\ClickhouseBuilder\Query\Grammar;

class Builder extends BaseBuilder
{
    use  Macroable {
        __call as macroCall;
    }

    protected $connection;

    public function __construct(
        Connection $connection,
        Grammar $grammar
    ) {
        $this->connection = $connection;
        $this->grammar = $grammar;
    }

    /**
     * Perform compiled from builder sql query and getting result.
     *
     * @throws \Tinderbox\Clickhouse\Exceptions\ClientException
     *
     * @return Collection
     */
    public function get(): Collection
    {
        if (!empty($this->async)) {
            $result = $this->connection->selectAsync($this->toAsyncSqls());
        } else {
            // CRITICAL FIX: Pass $this->getBindings() instead of empty array []
            // This ensures prepared statements work correctly
            $result = $this->connection->select($this->toSql(), $this->getBindings(), $this->getFiles());
        }

        return collect($result);
    }

    /**
     * Performs compiled sql for count rows only. May be used for pagination
     * Works only without async queries.
     *
     * @param string $column Column to pass into count() aggregate function
     *
     * @throws \Tinderbox\Clickhouse\Exceptions\ClientException
     *
     * @return int
     */
    public function count($column = '*'): int
    {
        $builder = $this->getCountQuery($column);
        $result = $builder->get();

        if (count($this->groups) > 0) {
            return count($result);
        }

        return (int) ($result[0]['count'] ?? 0);
    }

    /**
     * Perform query and get first row.
     *
     * @throws \Tinderbox\Clickhouse\Exceptions\ClientException
     *
     * @return mixed|null
     */
    public function first()
    {
        return $this->get()->first();
    }

    /**
     * Makes clean instance of builder.
     *
     * @return self
     */
    public function newQuery(): self
    {
        return new static($this->connection, $this->grammar);
    }

    /**
     * Insert in table data from files.
     *
     * @param array  $columns
     * @param array  $files
     * @param string $format
     * @param int    $concurrency
     *
     * @throws \Tinderbox\Clickhouse\Exceptions\ClientException
     *
     * @return array
     */
    public function insertFiles(array $columns, array $files, string $format = Format::CSV, int $concurrency = 5): array
    {
        return $this->connection->insertFiles(
            (string) $this->getFrom()->getTable(),
            $columns,
            $files,
            $format,
            $concurrency
        );
    }

    /**
     * Performs insert query.
     *
     * @param array $values
     *
     * @return bool
     */
    public function insert(array $values): bool
    {
        if (empty($values)) {
            return false;
        }

        if (!is_array(reset($values))) {
            $values = [$values];
        }

        // Here, we will sort the insert keys for every record so that each insert is
        // in the same order for the record. We need to make sure this is the case
        // so there are not any errors or problems when inserting these records.
        foreach ($values as $key => &$value) {
            ksort($value);
        }

        return $this->connection->insert(
            $this->grammar->compileInsert($this, $values),
            Arr::flatten($values)
        );
    }

    /**
     * @return Connection
     */
    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * Add a where clause that tests that a column IS NOT NULL.
     *
     * @param string $column
     *
     * @return $this
     */
    public function whereNotNull($column)
    {
        return $this->whereRaw("$column IS NOT NULL");
    }

    /**
     * Get the values of a given column.
     *
     * @param string      $column
     * @param string|null $key
     *
     * @return \Illuminate\Support\Collection
     */
    public function pluck($column, $key = null)
    {
        return $this->get()->pluck($column, $key);
    }

    /**
     * Get the count of the total records for pagination.
     *
     * @param string $column
     *
     * @return int
     */
    public function getCountForPagination($column = '*'): int
    {
        $q = clone $this;
        $q->orders = [];

        $count = $q->select(new Expression("count($column) as count"))->first();
        return $count['count'] ?? 0;
    }

    /**
     * Set the "offset" value of the query.
     *
     * @param int $offset
     *
     * @return $this
     */
    public function skip($offset)
    {
        if (is_null($this->limit)) {
            return $this->limit(max(1, $this->limit?->getLimit() ?? 100000), $offset);
        }

        $this->limit->limit = max(1, $this->limit->limit ?? 100000);
        $this->limit->offset = $offset ?? $this->limit->offset;

        return $this;
    }

    /**
     * Add a where clause that compares dates.
     *
     * @param string $column
     * @param string $operator
     * @param string $value
     *
     * @return $this
     */
    public function whereDate($column, $operator, $value)
    {
        return $this->whereRaw("toDate($column) $operator toDate('$value')");
    }
}
