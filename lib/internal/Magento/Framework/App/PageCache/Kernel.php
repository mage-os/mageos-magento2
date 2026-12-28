<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\App\PageCache;

use Magento\Framework\App\State as AppState;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Stdlib\CookieDisablerInterface;

/**
 * Builtin cache processor
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Kernel
{
    /**
     * @var \Magento\PageCache\Model\Cache\Type
     *
     * @deprecated 100.1.0
     * @see Nothing
     */
    protected $cache;

    /**
     * @var \Magento\Framework\App\PageCache\IdentifierInterface
     */
    protected $identifier;

    /**
     * @var \Magento\Framework\App\Request\Http
     */
    protected $request;

    /**
     * @var \Magento\PageCache\Model\Cache\Type
     */
    private $fullPageCache;

    /**
     * @var \Magento\Framework\Serialize\SerializerInterface
     */
    private $serializer;

    /**
     * @var \Magento\Framework\App\Http\Context
     */
    private $context;

    /**
     * @var \Magento\Framework\App\Http\ContextFactory
     */
    private $contextFactory;

    /**
     * @var \Magento\Framework\App\Response\HttpFactory
     */
    private $httpFactory;

    /**
     * @var AppState
     */
    private $state;

    /**
     * @var \Magento\Framework\App\PageCache\IdentifierInterface
     */
    private $identifierForSave;

    // phpcs:disable Magento2.Commenting.ClassPropertyPHPDocFormatting
    private readonly CookieDisablerInterface $cookieDisabler;

    /** @var PageGenerations */
    private readonly PageGenerations $generations;

    /** @var string Generation that was current before the page was rendered */
    private string $generation = '';

    /** @var string|null Identifier of the outdated page returned by load() */
    private ?string $outdatedIdentifier = null;

    /**
     * @param Cache $cache
     * @param \Magento\Framework\App\PageCache\IdentifierInterface $identifier
     * @param \Magento\Framework\App\Request\Http $request
     * @param \Magento\Framework\App\Http\Context|null $context
     * @param \Magento\Framework\App\Http\ContextFactory|null $contextFactory
     * @param \Magento\Framework\App\Response\HttpFactory|null $httpFactory
     * @param \Magento\Framework\Serialize\SerializerInterface|null $serializer
     * @param AppState|null $state
     * @param \Magento\PageCache\Model\Cache\Type|null $fullPageCache
     * @param  \Magento\Framework\App\PageCache\IdentifierInterface|null $identifierForSave
     * @param CookieDisablerInterface|null $cookieDisabler
     * @param PageGenerations|null $generations
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        \Magento\Framework\App\PageCache\Cache $cache,
        \Magento\Framework\App\PageCache\IdentifierInterface $identifier,
        \Magento\Framework\App\Request\Http $request,
        ?\Magento\Framework\App\Http\Context $context = null,
        ?\Magento\Framework\App\Http\ContextFactory $contextFactory = null,
        ?\Magento\Framework\App\Response\HttpFactory $httpFactory = null,
        ?\Magento\Framework\Serialize\SerializerInterface $serializer = null,
        ?AppState $state = null,
        ?\Magento\PageCache\Model\Cache\Type $fullPageCache = null,
        ?\Magento\Framework\App\PageCache\IdentifierInterface $identifierForSave = null,
        ?CookieDisablerInterface $cookieDisabler = null,
        ?PageGenerations $generations = null,
    ) {
        $this->cache = $cache;
        $this->identifier = $identifier;
        $this->request = $request;
        $this->context = $context ?? ObjectManager::getInstance()->get(\Magento\Framework\App\Http\Context::class);
        $this->contextFactory = $contextFactory ?? ObjectManager::getInstance()->get(
            \Magento\Framework\App\Http\ContextFactory::class
        );
        $this->httpFactory = $httpFactory ?? ObjectManager::getInstance()->get(
            \Magento\Framework\App\Response\HttpFactory::class
        );
        $this->serializer = $serializer ?? ObjectManager::getInstance()->get(
            \Magento\Framework\Serialize\SerializerInterface::class
        );
        $this->state = $state ?? ObjectManager::getInstance()->get(AppState::class);
        $this->fullPageCache = $fullPageCache ?? ObjectManager::getInstance()->get(
            \Magento\PageCache\Model\Cache\Type::class
        );
        $this->identifierForSave = $identifierForSave ?? ObjectManager::getInstance()->get(
            \Magento\Framework\App\PageCache\IdentifierInterface::class
        );
        $this->cookieDisabler = $cookieDisabler ?? ObjectManager::getInstance()->get(CookieDisablerInterface::class);
        $this->generations = $generations ?? ObjectManager::getInstance()->get(PageGenerations::class);
    }

    /**
     * Load response from cache
     *
     * @return \Magento\Framework\App\Response\Http|false
     */
    public function load()
    {
        $this->outdatedIdentifier = null;
        if ($this->request->isGet() || $this->request->isHead()) {
            $this->generation = $this->generations->getCurrent();
            $identifier = $this->identifier->getValue();
            $responseData = $this->fullPageCache->load($identifier);
            if (!$responseData) {
                return false;
            }
            $responseData = $this->serializer->unserialize($responseData);
            if (!$responseData) {
                return false;
            }
            $status = $this->generations->getStatus($responseData['generation'] ?? '');
            if ($status === PageGenerations::EXPIRED) {
                return false;
            }
            if ($status === PageGenerations::OUTDATED) {
                $this->outdatedIdentifier = $identifier;
            }

            return $this->buildResponse($responseData);
        }
        return false;
    }

    /**
     * Get the identifier of the page returned by load() if a soft refresh made it outdated.
     *
     * @return string|null
     */
    public function getOutdatedIdentifier(): ?string
    {
        return $this->outdatedIdentifier;
    }

    /**
     * Delete the page returned by load() if it was not replaced since then.
     *
     * @return void
     */
    public function removeOutdated(): void
    {
        if ($this->outdatedIdentifier === null) {
            return;
        }
        $data = $this->fullPageCache->load($this->outdatedIdentifier);
        $data = $data ? $this->serializer->unserialize($data) : null;
        if ($data && $this->generations->getStatus($data['generation'] ?? '') !== PageGenerations::FRESH) {
            $this->fullPageCache->remove($this->outdatedIdentifier);
        }
        $this->outdatedIdentifier = null;
    }

    /**
     * Modify and cache application response
     *
     * @param \Magento\Framework\App\Response\Http $response
     * @return void
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    public function process(\Magento\Framework\App\Response\Http $response)
    {
        $cacheControlHeader = $response->getHeader('Cache-Control');
        if ($cacheControlHeader
            && preg_match('/public.*s-maxage=(\d+)/', $cacheControlHeader->getFieldValue(), $matches)
        ) {
            $maxAge = (int) $matches[1];
            $response->setNoCacheHeaders();
            if (($response->getHttpResponseCode() == 200 || $response->getHttpResponseCode() == 404)
                && !$response instanceof NotCacheableInterface
                && ($this->request->isGet() || $this->request->isHead())
            ) {
                $tagsHeader = $response->getHeader('X-Magento-Tags');
                $tags = $tagsHeader ? explode(',', $tagsHeader->getFieldValue() ?? '') : [];

                $response->clearHeader('Set-Cookie');
                if ($this->state->getMode() != AppState::MODE_DEVELOPER) {
                    $response->clearHeader('X-Magento-Tags');
                }
                $this->cookieDisabler->setCookiesDisabled(true);

                $this->fullPageCache->save(
                    $this->serializer->serialize($this->getPreparedData($response)),
                    $this->identifierForSave->getValue(),
                    $tags,
                    $maxAge
                );
            }
        }
    }

    /**
     * Get prepared data for storage in the cache.
     *
     * @param \Magento\Framework\App\Response\Http $response
     * @return array
     */
    private function getPreparedData(\Magento\Framework\App\Response\Http $response)
    {
        $data = [
            'content' => $response->getContent(),
            'status_code' => $response->getStatusCode(),
            'headers' => $response->getHeaders()->toArray(),
            'context' => $this->context->toArray()
        ];
        if ($this->generation !== '') {
            $data['generation'] = $this->generation;
        }
        return $data;
    }

    /**
     * Build response using response data.
     *
     * @param array $responseData
     * @return \Magento\Framework\App\Response\Http
     */
    private function buildResponse($responseData)
    {
        $context = $this->contextFactory->create(
            [
                'data' => $responseData['context']['data'],
                'default' => $responseData['context']['default']
            ]
        );

        $response = $this->httpFactory->create(
            [
                'context' => $context
            ]
        );
        $response->setStatusCode($responseData['status_code']);
        $response->setContent($responseData['content']);
        foreach ($responseData['headers'] as $headerKey => $headerValue) {
            $response->setHeader($headerKey, $headerValue, true);
        }

        return $response;
    }
}
