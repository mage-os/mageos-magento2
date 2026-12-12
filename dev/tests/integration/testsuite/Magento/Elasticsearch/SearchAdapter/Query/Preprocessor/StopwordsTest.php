<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\SearchAdapter\Query\Preprocessor;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Stopwords from the core en_US list must be removed whatever their case.
 */
class StopwordsTest extends TestCase
{
    /**
     * @param string $query
     * @param string $expected
     */
    #[DataProvider('queryDataProvider')]
    public function testStopwordsAreRemovedRegardlessOfCase(string $query, string $expected): void
    {
        $stopwords = Bootstrap::getObjectManager()->create(Stopwords::class);

        $this->assertSame($expected, $stopwords->process($query));
    }

    /**
     * @return array
     */
    public static function queryDataProvider(): array
    {
        return [
            'lowercase' => ['the yellow', 'yellow'],
            'capitalized' => ['The yellow', 'yellow'],
            'uppercase' => ['THE YELLOW BAG', 'YELLOW BAG'],
        ];
    }
}
