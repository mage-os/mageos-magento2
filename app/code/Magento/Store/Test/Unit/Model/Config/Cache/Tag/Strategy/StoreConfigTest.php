<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Store\Test\Unit\Model\Config\Cache\Tag\Strategy;

use Magento\Framework\App\Config\ValueInterface;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Store\Model\Config\Cache\Tag\Strategy\StoreConfig;
use Magento\Store\Model\Config\Cache\Tag\Strategy\TagGeneratorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class StoreConfigTest extends TestCase
{
    /**
     * @var TagGeneratorInterface|MockObject
     */
    private $tagGenerator;

    /**
     * @var StoreConfig
     */
    private $strategy;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->tagGenerator = $this->createMock(TagGeneratorInterface::class);
        $this->tagGenerator->method('generateTags')->willReturn(['generated_1']);
        $this->strategy = new StoreConfig($this->tagGenerator);
    }

    /**
     * Generated tags depend on a changed value, the identities of the model do not
     *
     * @param bool $hasIdentities
     * @param bool $isValueChanged
     * @param string[] $expected
     */
    #[DataProvider('getTagsDataProvider')]
    public function testGetTags(bool $hasIdentities, bool $isValueChanged, array $expected): void
    {
        if ($hasIdentities) {
            $value = $this->createMockForIntersectionOfInterfaces([ValueInterface::class, IdentityInterface::class]);
            $value->method('getIdentities')->willReturn(['identity_1']);
        } else {
            $value = $this->createMock(ValueInterface::class);
        }
        $value->method('isValueChanged')->willReturn($isValueChanged);

        $this->assertSame($expected, $this->strategy->getTags($value));
    }

    /**
     * @return array
     */
    public static function getTagsDataProvider(): array
    {
        return [
            'plain value, changed' => [false, true, ['generated_1']],
            'plain value, unchanged' => [false, false, []],
            'value with identities, changed' => [true, true, ['identity_1', 'generated_1']],
            'value with identities, unchanged' => [true, false, ['identity_1']],
        ];
    }

    /**
     * Only objects have tags
     */
    public function testGetTagsRequiresAnObject(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->strategy->getTags('not an object');
    }
}
