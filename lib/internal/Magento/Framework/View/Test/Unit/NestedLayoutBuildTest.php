<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Test\Unit;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as ObjectManagerHelper;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\Builder as LayoutBuilder;
use Magento\Framework\View\Model\PageLayout\Config\BuilderInterface as PageLayoutBuilderInterface;
use Magento\Framework\View\Page\Builder as PageBuilder;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Layout\Reader as PageLayoutReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @see https://github.com/mage-os/mageos-magento2/issues/471
 */
class NestedLayoutBuildTest extends TestCase
{
    /**
     * @var Layout
     */
    private Layout $layout;

    /**
     * @var PageConfig
     */
    private PageConfig $pageConfig;

    /**
     * @var string[]
     */
    private array $log = [];

    protected function setUp(): void
    {
        $objectManager = new ObjectManagerHelper($this);
        $this->layout = $objectManager->getObject(Layout::class);
        $this->pageConfig = $objectManager->getObject(PageConfig::class);
    }

    public function testBuilderCreatedDuringBuildDoesNotStartNestedBuild(): void
    {
        $outer = $this->createBuilder('outer', function () {
            $this->createBuilder('inner');
            $this->pageConfig->publicBuild();
            $this->layout->publicBuild();
        });

        $outer->build();

        $this->assertSame(['outer:load', 'outer:xml', 'outer:blocks'], $this->log);
    }

    public function testPageBuilderCreatedDuringLayoutOnlyBuildDoesNotStartNestedBuild(): void
    {
        $outer = $this->createLayoutBuilder('outer', function () {
            $this->createBuilder('inner');
            $this->pageConfig->publicBuild();
            $this->layout->publicBuild();
        });

        $outer->build();

        $this->assertSame(['outer:load', 'outer:xml', 'outer:blocks'], $this->log);
    }

    public function testBuilderCreatedAfterBuildReplacesIt(): void
    {
        $this->createBuilder('first')->build();
        $this->createBuilder('second');

        $this->layout->publicBuild();

        $this->assertSame(
            ['first:load', 'first:xml', 'first:blocks', 'second:load', 'second:xml', 'second:blocks'],
            $this->log
        );
    }

    public function testUnbuiltBuilderIsReplaced(): void
    {
        $this->createBuilder('view');
        $this->createBuilder('result');

        $this->pageConfig->publicBuild();

        $this->assertSame(['result:load', 'result:xml', 'result:blocks'], $this->log);
    }

    public function testFailedBuildReleasesGuard(): void
    {
        $failing = $this->createBuilder('failing', function () {
            throw new RuntimeException('generation failed');
        });
        try {
            $failing->build();
            $this->fail('Expected the build to throw.');
        } catch (RuntimeException $e) {
            $this->assertFalse($failing->isBuilding());
        }

        $this->createBuilder('next');
        $this->layout->publicBuild();

        $this->assertSame(
            ['failing:load', 'failing:xml', 'failing:blocks', 'next:load', 'next:xml', 'next:blocks'],
            $this->log
        );
    }

    /**
     * @param string $name
     * @param callable|null $onGenerateBlocks
     * @return PageBuilder
     */
    private function createBuilder(string $name, ?callable $onGenerateBlocks = null): PageBuilder
    {
        return new class(
            $this->layout,
            $this->createMock(Http::class),
            $this->createMock(ManagerInterface::class),
            $this->pageConfig,
            $this->createMock(PageLayoutReader::class),
            $this->createMock(PageLayoutBuilderInterface::class),
            fn (string $step) => $this->log[] = $name . ':' . $step,
            $onGenerateBlocks
        ) extends PageBuilder {
            /**
             * @var callable
             */
            private $record;

            /**
             * @var callable|null
             */
            private $onGenerateBlocks;

            /**
             * @SuppressWarnings(PHPMD.ExcessiveParameterList)
             */
            public function __construct(
                Layout $layout,
                Http $request,
                ManagerInterface $eventManager,
                PageConfig $pageConfig,
                PageLayoutReader $pageLayoutReader,
                PageLayoutBuilderInterface $pageLayoutBuilder,
                callable $record,
                ?callable $onGenerateBlocks
            ) {
                $this->record = $record;
                $this->onGenerateBlocks = $onGenerateBlocks;
                parent::__construct(
                    $layout,
                    $request,
                    $eventManager,
                    $pageConfig,
                    $pageLayoutReader,
                    $pageLayoutBuilder
                );
            }

            protected function loadLayoutUpdates()
            {
                ($this->record)('load');
                return $this;
            }

            protected function generateLayoutXml()
            {
                ($this->record)('xml');
                return $this;
            }

            protected function generateLayoutBlocks()
            {
                ($this->record)('blocks');
                if ($this->onGenerateBlocks !== null) {
                    ($this->onGenerateBlocks)();
                }
                return $this;
            }
        };
    }

    /**
     * @param string $name
     * @param callable $onGenerateBlocks
     * @return LayoutBuilder
     */
    private function createLayoutBuilder(string $name, callable $onGenerateBlocks): LayoutBuilder
    {
        return new class(
            $this->layout,
            $this->createMock(Http::class),
            $this->createMock(ManagerInterface::class),
            fn (string $step) => $this->log[] = $name . ':' . $step,
            $onGenerateBlocks
        ) extends LayoutBuilder {
            /**
             * @var callable
             */
            private $record;

            /**
             * @var callable
             */
            private $onGenerateBlocks;

            public function __construct(
                Layout $layout,
                Http $request,
                ManagerInterface $eventManager,
                callable $record,
                callable $onGenerateBlocks
            ) {
                $this->record = $record;
                $this->onGenerateBlocks = $onGenerateBlocks;
                parent::__construct($layout, $request, $eventManager);
            }

            protected function loadLayoutUpdates()
            {
                ($this->record)('load');
                return $this;
            }

            protected function generateLayoutXml()
            {
                ($this->record)('xml');
                return $this;
            }

            protected function generateLayoutBlocks()
            {
                ($this->record)('blocks');
                ($this->onGenerateBlocks)();
                return $this;
            }
        };
    }
}
