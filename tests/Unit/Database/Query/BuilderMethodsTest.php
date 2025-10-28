<?php

declare(strict_types=1);

namespace Bavix\LaravelClickHouse\Tests\Unit\Database\Query;

use Bavix\LaravelClickHouse\Database\Connection;
use Bavix\LaravelClickHouse\Database\Query\Builder;
use Bavix\LaravelClickHouse\Tests\Helpers;
use Mockery;
use PHPUnit\Framework\TestCase;
use Tinderbox\ClickhouseBuilder\Query\Expression;
use Tinderbox\ClickhouseBuilder\Query\Grammar;

/**
 * @property \Mockery\MockInterface|Connection connection
 * @property Builder builder
 */
class BuilderMethodsTest extends TestCase
{
    use Helpers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->mock(Connection::class);
        $this->builder = new Builder(
            $this->connection,
            new Grammar()
        );
        $this->builder->from($this->faker()->word);
    }

    /**
     * Test that get() method passes bindings to connection->select()
     * This is critical for prepared statements support
     */
    public function testGetPassesBindings(): void
    {
        $table = $this->faker()->word;
        $column = 'id';
        $value = 123;

        $this->builder = new Builder($this->connection, new Grammar());
        $this->builder->from($table);
        $this->builder->where($column, '=', $value);

        // Get the expected bindings
        $bindings = $this->builder->getBindings();

        $connectionResult = [['id' => 1, 'name' => 'test']];

        // The connection->select should be called with bindings
        $this->connection
            ->shouldReceive('select')
            ->with(Mockery::any(), $bindings, [])
            ->andReturn($connectionResult);

        $result = $this->builder->get();

        self::assertInstanceOf(\Illuminate\Support\Collection::class, $result);
        self::assertSame($connectionResult, $result->toArray());
    }

    /**
     * Test whereNotNull method
     */
    public function testWhereNotNull(): void
    {
        $column = 'deleted_at';

        $this->builder->whereNotNull($column);

        $sql = $this->builder->toSql();
        self::assertStringContainsString('IS NOT NULL', $sql);
        self::assertStringContainsString($column, $sql);
    }

    /**
     * Test pluck method
     */
    public function testPluck(): void
    {
        $column = 'name';
        $data = [
            ['name' => 'John'],
            ['name' => 'Jane'],
            ['name' => 'Bob'],
        ];

        $this->connection
            ->shouldReceive('select')
            ->andReturn($data);

        $result = $this->builder->pluck($column);

        self::assertInstanceOf(\Illuminate\Support\Collection::class, $result);
        self::assertSame(['John', 'Jane', 'Bob'], $result->toArray());
    }

    /**
     * Test pluck with key
     */
    public function testPluckWithKey(): void
    {
        $column = 'name';
        $key = 'id';
        $data = [
            ['id' => 1, 'name' => 'John'],
            ['id' => 2, 'name' => 'Jane'],
            ['id' => 3, 'name' => 'Bob'],
        ];

        $this->connection
            ->shouldReceive('select')
            ->andReturn($data);

        $result = $this->builder->pluck($column, $key);

        self::assertInstanceOf(\Illuminate\Support\Collection::class, $result);
        $expected = [1 => 'John', 2 => 'Jane', 3 => 'Bob'];
        self::assertSame($expected, $result->toArray());
    }

    /**
     * Test getCountForPagination method
     */
    public function testGetCountForPagination(): void
    {
        $columnName = 'id';
        $count = 42;

        $this->connection
            ->shouldReceive('select')
            ->andReturn([['count' => $count]]);

        $result = $this->builder->getCountForPagination($columnName);

        self::assertSame($count, $result);
    }

    /**
     * Test getCountForPagination with default column
     */
    public function testGetCountForPaginationDefault(): void
    {
        $count = 100;

        $this->connection
            ->shouldReceive('select')
            ->andReturn([['count' => $count]]);

        $result = $this->builder->getCountForPagination();

        self::assertSame($count, $result);
    }

    /**
     * Test skip method
     */
    public function testSkip(): void
    {
        $offset = 10;

        $result = $this->builder->skip($offset);

        self::assertSame($this->builder, $result);
        self::assertNotNull($this->builder->limit);
    }

    /**
     * Test whereDate method
     */
    public function testWhereDate(): void
    {
        $column = 'created_at';
        $operator = '>=';
        $date = '2023-01-01';

        $this->builder->whereDate($column, $operator, $date);

        $sql = $this->builder->toSql();
        self::assertStringContainsString('toDate', $sql);
        self::assertStringContainsString($column, $sql);
        self::assertStringContainsString($operator, $sql);
        self::assertStringContainsString($date, $sql);
    }

    /**
     * Test that limit parameters are correctly set
     */
    public function testSkipSetsCorrectLimit(): void
    {
        $perPage = 25;
        $page = 3;
        $offset = ($page - 1) * $perPage; // 50

        $this->builder->skip($offset);

        $sql = $this->builder->toSql();
        // Should contain LIMIT clause
        self::assertStringContainsString('LIMIT', $sql);
    }
}
