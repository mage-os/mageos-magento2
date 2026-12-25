<?php

declare(strict_types=1);

// phpcs:disable Magento2.Commenting.ClassPropertyPHPDocFormatting -- the rule does not know combined types

namespace Morozov\PgCompat\Test\Unit\Console;

use Magento\Framework\App\MaintenanceMode;
use Morozov\PgCompat\Console\Command\MaintenanceCommand;
use Morozov\PgCompat\DB\Maintenance;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class MaintenanceCommandTest extends TestCase
{
    /**
     * @var Maintenance&MockObject
     */
    private Maintenance&MockObject $maintenance;
    /**
     * @var MaintenanceMode&MockObject
     */
    private MaintenanceMode&MockObject $mode;
    /**
     * @var array
     */
    private array $switches = [];

    protected function setUp(): void
    {
        $this->maintenance = $this->createPartialMock(Maintenance::class, ['isPostgres', 'run', 'size']);
        $this->maintenance->method('isPostgres')->willReturn(true);
        $this->mode = $this->createMock(MaintenanceMode::class);
        $this->mode->method('set')->willReturnCallback(function (bool $isOn): bool {
            $this->switches[] = $isOn;
            return true;
        });
    }

    public function testSingleTasksLeaveTheStoreOpen(): void
    {
        $this->maintenance->expects($this->exactly(3))->method('run');
        foreach (['analyze', 'vacuum', 'reindex'] as $task) {
            $this->assertSame(0, $this->command()->execute(['task' => $task]));
        }
        $this->assertSame([], $this->switches);
    }

    public function testEverythingClosesTheStoreAndOpensIt(): void
    {
        $this->maintenance->expects($this->once())->method('run')->with('all');
        $this->assertSame(0, $this->command()->execute(['--yes' => true]));
        $this->assertSame([true, false], $this->switches);
    }

    public function testNothingHappensWithoutConfirmation(): void
    {
        $this->maintenance->expects($this->never())->method('run');
        $this->assertSame(1, $this->command()->execute([], ['interactive' => false]));
        $this->assertSame([], $this->switches);
    }

    public function testAnErrorOpensTheStoreAgain(): void
    {
        $this->maintenance->method('run')->willThrowException(new \PDOException('lock timeout'));
        $this->assertSame(1, $this->command()->execute(['--yes' => true]));
        $this->assertSame([true, false], $this->switches);
    }

    public function testAStoreThatWasClosedStaysClosed(): void
    {
        $this->mode->method('isOn')->willReturn(true);
        $this->assertSame(0, $this->command()->execute([]));
        $this->assertSame([], $this->switches);
    }

    private function command(): CommandTester
    {
        return new CommandTester(new MaintenanceCommand($this->maintenance, $this->mode));
    }
}
