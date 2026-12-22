<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Console\Test\Unit;

use Magento\Framework\Console\Cli;
use Magento\Framework\Console\CommandListInterface;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *  Test for Magento\Framework\Console\Cli class.
 */
class CliTest extends TestCase
{
    /**
     * @var Cli
     */
    private $cli;

    /**
     * @var InputInterface|MockObject
     */
    private $inputMock;

    /**
     * @var OutputInterface|MockObject
     */
    private $outputMock;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->inputMock = $this->createMock(InputInterface::class);
        $this->outputMock = $this->createMock(OutputInterface::class);
        $this->cli = new Cli();
    }

    /**
     * Make sure exception message is displayed and trace is logged.
     */
    public function testDoRunExceptionLogging()
    {
        $this->expectException('Exception');
        $this->expectExceptionMessage('Test message');
        $e = new \Exception('Test message');
        $this->inputMock->expects($this->once())->method('getFirstArgument')->willThrowException($e);
        $loggerMock = $this->createMock(LoggerInterface::class);
        $loggerMock->expects($this->once())
            ->method('error')
            ->with($e->getMessage() . PHP_EOL . $e->getTraceAsString());
        $this->injectMock($loggerMock, 'logger');

        $this->cli->doRun($this->inputMock, $this->outputMock);
    }

    /**
     * A command that can't be created must not make the other commands unavailable.
     *
     * @param array $arguments The configured commands argument, in the runtime or the compiled format
     * @param string $expectedMethod The ObjectManager method the healthy command must be fetched with
     * @param bool $typeShared What the ObjectManager config reports for the healthy command's type
     * @param \Throwable $broken What the constructor of the broken command throws
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('commandArgumentFormats')]
    public function testCommandsThatCannotBeCreatedAreLeftOut(
        array $arguments,
        string $expectedMethod,
        bool $typeShared = true,
        \Throwable $broken = new \RuntimeException("The store that was requested wasn't found.")
    ): void {
        $healthy = new Command('healthy');
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $config = $this->createMock(ObjectManagerConfig::class);
        $config->method('getPreference')->with(CommandListInterface::class)->willReturn('CommandList');
        $config->method('getArguments')->with('CommandList')->willReturn(['commands' => $arguments]);
        $config->method('isShared')->willReturn($typeShared);
        $healthyVia = fn (string $method) => $method === $expectedMethod
            ? $healthy
            : throw new \LogicException("Healthy must not be fetched via $method");
        $objectManager->method('get')->willReturnCallback(
            fn (string $class) => match ($class) {
                ObjectManagerConfig::class => $config,
                'Healthy' => $healthyVia('get'),
                'Broken' => throw $broken,
            }
        );
        $objectManager->method('create')->willReturnCallback(
            fn (string $class) => match ($class) {
                CommandListInterface::class => throw $broken,
                'Healthy' => $healthyVia('create'),
                'Broken' => throw $broken,
            }
        );
        $loggerMock = $this->createMock(LoggerInterface::class);
        $loggerMock->expects($this->once())->method('error')->with($this->stringContains('Broken'));
        $this->injectMock($objectManager, 'objectManager');
        $this->injectMock($loggerMock, 'logger');

        $method = new \ReflectionMethod(Cli::class, 'getCoreCommands');
        $commands = $method->invoke($this->cli);

        $this->assertSame(['working' => $healthy], $commands);
    }

    /**
     * @return array
     */
    public static function commandArgumentFormats(): array
    {
        return [
            'runtime, shared by default' => [
                ['broken' => ['instance' => 'Broken'], 'working' => ['instance' => 'Healthy']],
                'get',
            ],
            'runtime, type configured non-shared' => [
                ['broken' => ['instance' => 'Broken'], 'working' => ['instance' => 'Healthy']],
                'create',
                false,
            ],
            'runtime, item shared="false"' => [
                ['broken' => ['instance' => 'Broken'], 'working' => ['instance' => 'Healthy', 'shared' => false]],
                'create',
            ],
            'constructor throws an Error' => [
                ['broken' => ['instance' => 'Broken'], 'working' => ['instance' => 'Healthy']],
                'get',
                true,
                new \Error('Call to a member function getId() on null'),
            ],
            'compiled, shared' => [
                ['_vac_' => ['broken' => ['_i_' => 'Broken'], 'working' => ['_i_' => 'Healthy']]],
                'get',
            ],
            'compiled, non-shared' => [
                ['_vac_' => ['broken' => ['_i_' => 'Broken'], 'working' => ['_ins_' => 'Healthy']]],
                'create',
            ],
        ];
    }

    /**
     * --version must keep working without loading the commands.
     */
    public function testVersionDoesNotLoadCommands(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');
        $objectManager->expects($this->never())->method('create');
        $this->injectMock($objectManager, 'objectManager');
        $this->inputMock->method('hasParameterOption')->willReturn(true);

        $this->assertSame(0, $this->cli->doRun($this->inputMock, $this->outputMock));
    }

    /**
     * Inject mock to Cli property.
     *
     * @param object $mockObject
     * @param string $propertyName
     * @throws \ReflectionException
     */
    private function injectMock(object $mockObject, string $propertyName): void
    {
        $reflection = new \ReflectionClass(Cli::class);
        $reflectionProperty = $reflection->getProperty($propertyName);
        $reflectionProperty->setValue($this->cli, $mockObject);
    }
}
