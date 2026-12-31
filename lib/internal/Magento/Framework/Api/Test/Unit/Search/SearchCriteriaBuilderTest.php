<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Api\Test\Unit\Search;

use Magento\Framework\Api\Filter;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\ObjectFactory;
use Magento\Framework\Api\Search\FilterGroupBuilder;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class SearchCriteriaBuilderTest extends TestCase
{
    /**
     * @var ObjectFactory&Stub
     */
    private $objectFactory;

    /**
     * @var FilterGroupBuilder
     */
    private FilterGroupBuilder $filterGroupBuilder;

    /**
     * @var SortOrderBuilder
     */
    private SortOrderBuilder $sortOrderBuilder;

    /**
     * @var SearchCriteriaBuilder
     */
    private SearchCriteriaBuilder $builder;

    protected function setUp(): void
    {
        $this->objectFactory = $this->createStub(ObjectFactory::class);
        $this->objectFactory->method('create')
            ->willReturnCallback(static function (string $className, array $arguments = []) {
                return new $className(...array_values($arguments));
            });

        $filterBuilder = new FilterBuilder($this->objectFactory);
        $this->filterGroupBuilder = new FilterGroupBuilder($this->objectFactory, $filterBuilder);
        $this->sortOrderBuilder = new SortOrderBuilder($this->objectFactory);
        $this->builder = new SearchCriteriaBuilder(
            $this->objectFactory,
            $this->filterGroupBuilder,
            $this->sortOrderBuilder
        );
    }

    public function testCreateWithoutSortOrderKeepsEmptySortOrderEntry(): void
    {
        $filter = new Filter(['field' => 'search_term', 'value' => 'yellow']);
        $this->builder->addFilter($filter);

        $criteria = $this->builder->create();

        self::assertInstanceOf(SearchCriteria::class, $criteria);
        $sortOrders = $criteria->getSortOrders();
        self::assertIsArray($sortOrders);
        self::assertCount(1, $sortOrders);
        self::assertNull($sortOrders[0]->getField());
        self::assertNull($sortOrders[0]->getDirection());
        self::assertCount(1, $criteria->getFilterGroups());
    }

    public function testCreateWithSortOrderIncludesSortOrder(): void
    {
        $this->builder->addSortOrder('relevance', SortOrder::SORT_DESC);

        $criteria = $this->builder->create();

        self::assertNotNull($criteria->getSortOrders());
        self::assertCount(1, $criteria->getSortOrders());
        self::assertSame('relevance', $criteria->getSortOrders()[0]->getField());
        self::assertSame(SortOrder::SORT_DESC, $criteria->getSortOrders()[0]->getDirection());
    }

    public function testCreateClearsFiltersForNextBuild(): void
    {
        $this->builder->addFilter(new Filter(['field' => 'search_term', 'value' => 'yellow']));
        $first = $this->builder->create();
        self::assertCount(1, $first->getFilterGroups());

        $this->builder->addFilter(new Filter(['field' => 'search_term', 'value' => 'blue']));
        $second = $this->builder->create();
        self::assertCount(1, $second->getFilterGroups());
        self::assertSame('blue', $second->getFilterGroups()[0]->getFilters()[0]->getValue());
    }

    /**
     * Cloning the builder isolates filters and sub-builders.
     *
     * @return void
     */
    public function testCloneIsolatesFiltersAndSortOrderBuilder(): void
    {
        $this->builder->addFilter(new Filter(['field' => 'search_term', 'value' => 'yellow']));
        $this->builder->addSortOrder('relevance', SortOrder::SORT_DESC);

        $clone = clone $this->builder;
        $clone->addFilter(new Filter(['field' => 'search_term', 'value' => 'blue']));
        $clone->addSortOrder('price', SortOrder::SORT_ASC);

        $cloneCriteria = $clone->create();
        self::assertCount(2, $cloneCriteria->getFilterGroups());
        self::assertSame('price', $cloneCriteria->getSortOrders()[0]->getField());
        self::assertSame(SortOrder::SORT_ASC, $cloneCriteria->getSortOrders()[0]->getDirection());

        $originalCriteria = $this->builder->create();
        self::assertCount(1, $originalCriteria->getFilterGroups());
        self::assertSame('yellow', $originalCriteria->getFilterGroups()[0]->getFilters()[0]->getValue());
        self::assertSame('relevance', $originalCriteria->getSortOrders()[0]->getField());
        self::assertSame(SortOrder::SORT_DESC, $originalCriteria->getSortOrders()[0]->getDirection());
    }

    /**
     * Resetting builder state clears pending filters as well as builder data.
     *
     * @return void
     */
    public function testResetStateClearsFilters(): void
    {
        $this->builder->addFilter(new Filter(['field' => 'search_term', 'value' => 'yellow']));
        $this->builder->addSortOrder('relevance', SortOrder::SORT_DESC);
        $this->builder->_resetState();

        $criteria = $this->builder->create();
        self::assertSame([], $criteria->getFilterGroups());
    }
}
