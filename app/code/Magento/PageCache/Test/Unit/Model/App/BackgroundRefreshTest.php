<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Model\App;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\PageGenerations;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\PageCache\Model\App\BackgroundRefresh;
use Magento\PageCache\Plugin\SkipCookiesAfterResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class BackgroundRefreshTest extends TestCase
{
    /** @var Kernel&MockObject */
    private Kernel $kernel;

    /** @var PageGenerations&MockObject */
    private PageGenerations $generations;

    /** @var HttpRequest&MockObject */
    private HttpRequest $request;

    /** @var HttpResponse&MockObject */
    private HttpResponse $response;

    /** @var SessionManagerInterface&MockObject */
    private SessionManagerInterface $session;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    /** @var SkipCookiesAfterResponse&MockObject */
    private SkipCookiesAfterResponse $cookies;

    /** @var string[] Locks held by any process */
    private array $locks = [];

    /** @var string|null */
    private ?string $vary = null;

    /** @var string|null */
    private ?string $contextVary = null;

    /** @var string|null */
    private ?string $outdated = 'page';

    /** @var \Closure|null */
    private ?\Closure $callback = null;

    /** @var BackgroundRefresh */
    private BackgroundRefresh $refresh;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->kernel = $this->createMock(Kernel::class);
        $this->kernel->method('getOutdatedIdentifier')->willReturnCallback(fn () => $this->outdated);
        $this->generations = $this->createMock(PageGenerations::class);
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('get')->willReturnCallback(fn () => $this->vary);
        $this->response = $this->createMock(HttpResponse::class);
        $context = $this->createMock(HttpContext::class);
        $context->method('getVaryString')->willReturnCallback(fn () => $this->contextVary);
        $this->session = $this->createMock(SessionManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->cookies = $this->createMock(SkipCookiesAfterResponse::class);
        $lockManager = $this->createMock(LockManagerInterface::class);
        $lockManager->method('lock')->willReturnCallback(function (string $name, int $timeout): bool {
            $this->assertSame(0, $timeout);
            if (in_array($name, $this->locks, true)) {
                return false;
            }
            $this->locks[] = $name;
            return true;
        });
        $lockManager->method('unlock')->willReturnCallback(function (string $name): bool {
            $this->locks = array_values(array_diff($this->locks, [$name]));
            return true;
        });

        $this->refresh = $this->getMockBuilder(BackgroundRefresh::class)
            ->setConstructorArgs([
                $this->kernel,
                $this->generations,
                $this->request,
                $this->response,
                $context,
                $this->createStub(Registry::class),
                $lockManager,
                $this->session,
                $this->cookies,
                $this->logger,
                2,
            ])
            ->onlyMethods(['runAfterResponse'])
            ->getMock();
        $this->refresh->method('runAfterResponse')->willReturnCallback(function (\Closure $callback): void {
            $this->callback = $callback;
        });
    }

    public function testRendersTheResultAfterTheResponse(): void
    {
        $this->allow();
        $result = $this->createMock(ResultInterface::class);
        $result->expects($this->once())->method('renderResult')->with($this->response);
        $this->response->method('getHttpResponseCode')->willReturn(200);
        $this->kernel->method('load')->willReturn($this->response);
        $this->kernel->expects($this->once())->method('removeOutdated');
        $this->session->expects($this->never())->method('start');
        $skipped = [];
        $this->cookies->method('setSkip')->willReturnCallback(function (bool $skip) use (&$skipped): void {
            $skipped[] = $skip;
        });

        $rendered = false;
        $this->refresh->schedule(function () use (&$rendered, $result, &$skipped) {
            $rendered = true;
            $this->assertSame([true], $skipped);
            return $result;
        });
        $this->assertFalse($rendered);
        $this->assertSame(['page_refresh_page', 'page_refresh_process_1'], $this->locks);

        ($this->callback)();
        $this->assertTrue($rendered);
        $this->assertSame([true, false], $skipped);
        $this->assertSame([], $this->locks);
    }

    /**
     * @param array $locks
     * @param bool $expected
     */
    #[DataProvider('getLocks')]
    public function testLimitsProcesses(array $locks, bool $expected): void
    {
        $this->allow();
        $this->locks = $locks;
        $this->refresh->schedule(fn () => $this->response);

        $this->assertSame($expected, $this->callback !== null);
        if (!$expected) {
            $this->assertSame($locks, $this->locks);
        }
    }

    /**
     * @return array
     */
    public static function getLocks(): array
    {
        return [
            'one other process' => [['page_refresh_process_1'], true],
            'all processes busy' => [['page_refresh_process_1', 'page_refresh_process_2'], false],
            'same page' => [['page_refresh_page'], false],
        ];
    }

    /**
     * @param bool $isGet
     * @param bool $isSettled
     * @param string|null $page
     */
    #[DataProvider('getSkippedRequests')]
    public function testSkipsRequests(bool $isGet, bool $isSettled, ?string $page): void
    {
        $this->allow($isGet, $isSettled);
        $this->outdated = $page;
        $this->refresh->schedule(fn () => $this->response);
        $this->assertNull($this->callback);
        $this->assertSame([], $this->locks);
    }

    /**
     * @return array
     */
    public static function getSkippedRequests(): array
    {
        return [
            'HEAD' => [false, true, 'page'],
            'other caches can still contain old content' => [true, false, 'page'],
            'current page' => [true, true, null],
        ];
    }

    public function testPageOfAnotherProcessIsNotRenderedAgain(): void
    {
        $this->allow();
        $this->kernel->method('load')->willReturn($this->response);
        $this->refresh->schedule(fn () => $this->fail('The page has already been replaced.'));
        $this->outdated = null;
        ($this->callback)();
        $this->assertSame([], $this->locks);
    }

    public function testVisitorWithOwnContextIsRenderedWithTheClosedSession(): void
    {
        $this->allow();
        $this->vary = $this->contextVary = 'group';
        $calls = [];
        $this->session->expects($this->once())->method('start')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'start';
            return $this->session;
        });
        $this->session->expects($this->once())->method('writeClose')->willReturnCallback(
            function () use (&$calls): void {
                $calls[] = 'close';
            }
        );
        $this->kernel->method('load')->willReturn($this->response);
        $result = $this->createMock(ResultInterface::class);
        $result->expects($this->once())->method('renderResult');
        $this->refresh->schedule(fn () => $result);
        $this->assertSame(['start', 'close'], $calls);
        ($this->callback)();
    }

    public function testExpiredSessionDoesNotReplaceThePageOfTheGroup(): void
    {
        $this->allow();
        $this->vary = 'group';
        $this->kernel->method('load')->willReturn($this->response);
        $this->kernel->expects($this->never())->method('removeOutdated');
        $result = $this->createMock(ResultInterface::class);
        $result->expects($this->never())->method('renderResult');
        $this->refresh->schedule(fn () => $result);
        ($this->callback)();
        $this->assertSame([], $this->locks);
    }

    /**
     * @param int|null $status
     */
    #[DataProvider('getFailures')]
    public function testFailureKeepsTheOutdatedPage(?int $status): void
    {
        $this->allow();
        $this->kernel->method('load')->willReturn($this->response);
        $this->kernel->expects($this->never())->method('removeOutdated');
        $this->logger->expects($status ? $this->never() : $this->once())->method('warning');
        $this->response->method('getHttpResponseCode')->willReturn($status ?? 200);
        $this->refresh->schedule(fn () => $status ? $this->response : throw new \RuntimeException('Broken block'));
        ($this->callback)();
        $this->assertSame([], $this->locks);
    }

    /**
     * @return array
     */
    public static function getFailures(): array
    {
        return ['exception' => [null], 'error response' => [503]];
    }

    public function testSessionFailureDoesNotReachTheVisitor(): void
    {
        $this->allow();
        $this->vary = 'group';
        $this->session->method('start')->willThrowException(new \RuntimeException('Session storage is down'));
        $this->logger->expects($this->once())->method('warning');
        $this->refresh->schedule(fn () => $this->response);
        $this->assertNull($this->callback);
        $this->assertSame([], $this->locks);
    }

    /**
     * @param bool $isGet
     * @param bool $isSettled
     */
    private function allow(bool $isGet = true, bool $isSettled = true): void
    {
        $this->request->method('isGet')->willReturn($isGet);
        $this->generations->method('isSettled')->willReturn($isSettled);
    }
}
