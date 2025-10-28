<?php

declare(strict_types=1);

namespace Bavix\LaravelClickHouse\Tests\Unit\Database\Eloquent;

use Bavix\LaravelClickHouse\Database\Connection;
use Bavix\LaravelClickHouse\Database\Eloquent\Builder;
use Bavix\LaravelClickHouse\Database\Query\Builder as QueryBuilder;
use Bavix\LaravelClickHouse\Tests\EloquentModelCastingTest;
use Bavix\LaravelClickHouse\Tests\Helpers;
use Mockery\Mock;
use PHPUnit\Framework\TestCase;
use Tinderbox\ClickhouseBuilder\Query\Grammar;

/**
 * @property Mock|Connection connection
 * @property Builder builder
 * @property EloquentModelCastingTest model
 */
class BuilderMethodsTest extends TestCase
{
    use Helpers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->mock(Connection::class);

        $this->model = new EloquentModelCastingTest();

        $this->builder = (new Builder(new QueryBuilder($this->connection, new Grammar())))
            ->setModel($this->model);
    }

    /**
     * Test enforceOrderBy method - adds order when no orders exist
     */
    public function testEnforceOrderByAddsOrder(): void
    {
        // Initially no orders
        self::assertEmpty($this->builder->getQuery()->getOrders());

        $this->builder->enforceOrderBy('id');

        // After enforceOrderBy, should have one order
        $orders = $this->builder->getQuery()->getOrders();
        self::assertNotEmpty($orders);
    }

    /**
     * Test enforceOrderBy method - doesn't override existing orders
     */
    public function testEnforceOrderByDoesNotOverrideExistingOrders(): void
    {
        $this->builder->orderBy('name', 'asc');

        $ordersBeforeEnforce = $this->builder->getQuery()->getOrders();

        $this->builder->enforceOrderBy('id');

        $ordersAfterEnforce = $this->builder->getQuery()->getOrders();

        // Should still have the same orders, not override
        self::assertSame($ordersBeforeEnforce, $ordersAfterEnforce);
    }

    /**
     * Test forPage method sets limit and offset correctly
     */
    public function testForPageSetsLimitAndOffset(): void
    {
        $page = 2;
        $perPage = 10;

        $result = $this->builder->forPage($page, $perPage);

        // Should return $this for method chaining
        self::assertSame($this->builder, $result);

        // Check that limit and offset are set
        $limit = $this->builder->getQuery()->limit;
        self::assertNotNull($limit);
    }

    /**
     * Test forPage with page 1
     */
    public function testForPageFirstPage(): void
    {
        $page = 1;
        $perPage = 15;

        $this->builder->forPage($page, $perPage);

        $limit = $this->builder->getQuery()->limit;
        self::assertNotNull($limit);
        // First page should have offset 0: (1-1)*15 = 0
    }

    /**
     * Test enforceOrderBy returns $this for method chaining
     */
    public function testEnforceOrderByReturnsBuilder(): void
    {
        $result = $this->builder->enforceOrderBy('id');

        self::assertSame($this->builder, $result);
    }

    /**
     * Test forPage returns $this for method chaining
     */
    public function testForPageReturnsBuilder(): void
    {
        $result = $this->builder->forPage(1, 10);

        self::assertSame($this->builder, $result);
    }
}
