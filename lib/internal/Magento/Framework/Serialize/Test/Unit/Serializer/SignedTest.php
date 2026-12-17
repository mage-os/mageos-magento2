<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Serialize\Test\Unit\Serializer;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\Serializer\Signed;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SignedTest extends TestCase
{
    private const DATA = ['Query' => ['name' => 'Query', 'fields' => [1, 2.5, true, null]]];

    public function testRoundTrips(): void
    {
        $signed = new Signed(new Json(), $this->deploymentConfig('key'));

        $this->assertSame(self::DATA, $signed->unserialize($signed->serialize(self::DATA)));
    }

    public function testPrefixesTheWrappedOutputWithASignature(): void
    {
        $serialized = (new Signed(new Json(), $this->deploymentConfig('key')))->serialize(self::DATA);

        $this->assertSame(32 + strlen(json_encode(self::DATA)), strlen($serialized));
        $this->assertStringEndsWith(json_encode(self::DATA), $serialized);
    }

    #[DataProvider('tamperedValues')]
    public function testRejectsTamperedDataWithoutUnserializingIt(callable $tamper): void
    {
        $inner = $this->createMock(SerializerInterface::class);
        $inner->method('serialize')->willReturn('payload');
        $inner->expects($this->never())->method('unserialize');
        $signed = new Signed($inner, $this->deploymentConfig('key'));

        $this->expectException(\InvalidArgumentException::class);
        $signed->unserialize($tamper($signed->serialize(self::DATA)));
    }

    /**
     * @return array
     */
    public static function tamperedValues(): array
    {
        return [
            'changed payload' => [static fn (string $value): string => substr($value, 0, -1) . 'X'],
            'changed signature' => [
                static fn (string $value): string => ($value[0] === 'a' ? 'b' : 'a') . substr($value, 1),
            ],
            'forged signature' => [static fn (string $value): string => str_repeat("\0", 32) . substr($value, 32)],
            'unsigned payload' => [static fn (string $value): string => substr($value, 32)],
            'signature only' => [static fn (string $value): string => substr($value, 0, 32)],
            'empty' => [static fn (string $value): string => ''],
        ];
    }

    public function testRejectsDataSignedWithAnotherKey(): void
    {
        $serialized = (new Signed(new Json(), $this->deploymentConfig('another-key')))->serialize(self::DATA);

        $this->expectException(\InvalidArgumentException::class);
        (new Signed(new Json(), $this->deploymentConfig('key')))->unserialize($serialized);
    }

    public function testSignsWithTheLastOfSeveralCryptKeys(): void
    {
        $serialized = (new Signed(new Json(), $this->deploymentConfig('new')))->serialize(self::DATA);
        $rotated = new Signed(new Json(), $this->deploymentConfig("old\nnew"));

        $this->assertSame(self::DATA, $rotated->unserialize($serialized));
        $this->assertSame($serialized, $rotated->serialize(self::DATA));
    }

    public function testRejectsANonStringValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Signed(new Json(), $this->deploymentConfig('key')))->unserialize(null);
    }

    public function testFailsWithoutACryptKey(): void
    {
        $this->expectException(\LogicException::class);
        (new Signed(new Json(), $this->deploymentConfig('')))->serialize(self::DATA);
    }

    public function testDoesNotReadTheCryptKeyOnConstruction(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->expects($this->never())->method('get');

        new Signed(new Json(), $deploymentConfig);
    }

    /**
     * @param string $cryptKey
     * @return DeploymentConfig
     */
    private function deploymentConfig(string $cryptKey): DeploymentConfig
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn($cryptKey);
        return $deploymentConfig;
    }
}
