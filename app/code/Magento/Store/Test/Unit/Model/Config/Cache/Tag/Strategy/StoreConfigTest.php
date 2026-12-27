<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Store\Test\Unit\Model\Config\Cache\Tag\Strategy;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ConfigSave;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueInterface;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Store\Model\Config\Cache\Tag\Strategy\StoreConfig;
use Magento\Store\Model\Config\Cache\Tag\Strategy\TagGeneratorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StoreConfigTest extends TestCase
{
    /**
     * @var StoreConfig
     */
    private $strategy;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $tagGenerator = $this->createStub(TagGeneratorInterface::class);
        $tagGenerator->method('generateTags')->willReturn(['generated_1']);
        $this->strategy = new StoreConfig($tagGenerator);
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
            $value = $this->createStubForIntersectionOfInterfaces([ValueInterface::class, IdentityInterface::class]);
            $value->method('getIdentities')->willReturn(['identity_1']);
        } else {
            $value = $this->createStub(ValueInterface::class);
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
     * A form posts every field of a section. The unchanged ones must not purge anything.
     *
     * @param bool $isValueChanged
     * @param string[] $expected
     */
    #[DataProvider('sectionSaveDataProvider')]
    public function testIdentitiesDuringSectionSave(bool $isValueChanged, array $expected): void
    {
        $value = $this->createStubForIntersectionOfInterfaces([ValueInterface::class, IdentityInterface::class]);
        $value->method('getIdentities')->willReturn(['identity_1']);
        $value->method('isValueChanged')->willReturn($isValueChanged);

        $tags = null;
        ConfigSave::execute($this->createStub(ReinitableConfigInterface::class), function () use ($value, &$tags) {
            $tags = $this->strategy->getTags($value);
        });

        self::assertSame($expected, $tags);
    }

    /**
     * @return array
     */
    public static function sectionSaveDataProvider(): array
    {
        return ['changed' => [true, ['identity_1', 'generated_1']], 'unchanged' => [false, []]];
    }

    /**
     * The cached GraphQL response contains the actual string, including leading zeroes.
     *
     * @param string $previous
     * @param string|null $submitted
     * @param bool $deleted
     * @param string[] $expected
     */
    #[DataProvider('stringValues')]
    public function testStringValues(string $previous, ?string $submitted, bool $deleted, array $expected): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($previous);
        $value = new Value(
            $this->createStub(Context::class),
            $this->createStub(Registry::class),
            $config,
            $this->createStub(TypeListInterface::class)
        );
        $value->setValue($submitted);
        $value->isDeleted($deleted);

        self::assertSame($expected, $this->strategy->getTags($value));
    }

    /**
     * @return array
     */
    public static function stringValues(): array
    {
        return [
            'inherit with old value' => ['Title', 'Title', true, ['generated_1']],
            'inherit empty override' => ['', null, true, ['generated_1']],
            'different numeric strings' => ['1', '01', false, ['generated_1']],
            'unchanged numeric string' => ['01', '01', false, []],
            'unchanged text' => ['Title', 'Title', false, []]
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
