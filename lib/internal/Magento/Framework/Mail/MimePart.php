<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mail;

use Magento\Framework\Mail\Exception\InvalidArgumentException;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\TextPart;

/**
 * @inheritDoc
 */
class MimePart implements MimePartInterface
{
    /**
     * UTF-8 charset
     */
    public const CHARSET_UTF8 = 'utf-8';

    /**
     * @var TextPart | DataPart
     */
    private $mimePart;

    /**
     * @var string
     */
    private $fileName;

    /**
     * @var bool
     */
    private $isStream;

    /**
     * MimePart constructor
     *
     * @param resource|string $content
     * @param string|null $type
     * @param string|null $fileName
     * @param string|null $disposition
     * @param string|null $encoding
     * @param string|null $description
     * @param array|null $filters
     * @param string|null $charset
     * @param string|null $boundary
     * @param string|null $location
     * @param string|null $language
     * @param bool|null $isStream
     *
     * @SuppressWarnings(PHPMD.NPathComplexity)
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @throws InvalidArgumentException
     */
    public function __construct(
        $content,
        ?string $type = MimeInterface::TYPE_HTML,
        ?string $fileName = null,
        ?string $disposition = MimeInterface::DISPOSITION_INLINE,
        ?string $encoding = MimeInterface::ENCODING_QUOTED_PRINTABLE,
        ?string $description = null,
        ?array $filters = [],
        ?string $charset = self::CHARSET_UTF8,
        ?string $boundary = null,
        ?string $location = null,
        ?string $language = null,
        ?bool $isStream = null
    ) {
        try {
            if ($type === MimeInterface::TYPE_HTML) {
                $this->mimePart = new TextPart($content, $charset, 'html', $encoding);
            } elseif ($type === MimeInterface::TYPE_TEXT) {
                $this->mimePart = new TextPart($content, $charset, 'plain', $encoding);
            } else {
                $this->mimePart = new DataPart($content, $fileName, $type, $encoding);
            }
        } catch (\Exception $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
        if ($boundary) {
            $contentTypeHeader = $this->mimePart->getHeaders()->get('Content-Type');
            if ($contentTypeHeader) {
                $contentTypeHeader->setParameter('boundary', $boundary);
            }
        }

        if ($disposition) {
            $this->mimePart->setDisposition($disposition);
        }
        if ($description) {
            $this->mimePart->getHeaders()->addTextHeader('Content-Description', $description);
        }
        if ($location) {
            $this->mimePart->getHeaders()->addTextHeader('Content-Location', $location);
        }
        if ($language) {
            $this->mimePart->getHeaders()->addTextHeader('Content-Language', $language);
        }
        $this->fileName = $fileName ?? '';
        $this->isStream = is_resource($content);
    }

    /**
     * @inheritDoc
     */
    public function getType(): string
    {
        return $this->mimePart->getMediaType() . '/' . $this->mimePart->getMediaSubtype();
    }

    /**
     * @inheritDoc
     */
    public function getEncoding(): string
    {
        return $this->mimePart->getPreparedHeaders()->getHeaderBody('Content-Transfer-Encoding');
    }

    /**
     * @inheritDoc
     */
    public function getDisposition(): string
    {
        return $this->mimePart->getDisposition() ?? '';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return $this->mimePart->getHeaders()->getHeaderBody('Content-Description') ?? '';
    }

    /**
     * @inheritDoc
     */
    public function getFileName(): string
    {
        return $this->fileName;
    }

    /**
     * @inheritDoc
     */
    public function getCharset(): string
    {
        return $this->mimePart->getPreparedHeaders()->getHeaderParameter('Content-Type', 'charset') ?? '';
    }

    /**
     * @inheritDoc
     */
    public function getBoundary(): string
    {
        return $this->mimePart->getHeaders()->getHeaderParameter('Content-Type', 'boundary') ?? '';
    }

    /**
     * @inheritDoc
     */
    public function getLocation(): string
    {
        return $this->mimePart->getHeaders()->getHeaderBody('Content-Location') ?? '';
    }

    /**
     * @inheritDoc
     */
    public function getLanguage(): string
    {
        return $this->mimePart->getHeaders()->getHeaderBody('Content-Language') ?? '';
    }

    /**
     * @inheritDoc
     */
    public function getFilters(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function isStream(): bool
    {
        return $this->isStream;
    }

    /**
     * @inheritDoc
     */
    public function getEncodedStream($endOfLine = MimeInterface::LINE_END)
    {
        if (!$this->isStream()) {
            return null;
        }

        // A copy, because a filter on the original stream would also change the sent email
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $this->getContent($endOfLine));
        rewind($stream);

        return $stream;
    }

    /**
     * @inheritDoc
     */
    public function getContent($endOfLine = MimeInterface::LINE_END)
    {
        $content = $this->mimePart->bodyToString();

        // 8bit content is sent as it is
        return $this->getEncoding() === MimeInterface::ENCODING_8BIT
            ? $content
            : str_replace("\r\n", $endOfLine, $content);
    }

    /**
     * @inheritDoc
     */
    public function getRawContent(): string
    {
        return $this->mimePart->getBody();
    }

    /**
     * @inheritDoc
     */
    public function getHeadersArray($endOfLine = MimeInterface::LINE_END): array
    {
        return $this->mimePart->getPreparedHeaders()->toArray();
    }

    /**
     * @inheritDoc
     */
    public function getHeaders($endOfLine = MimeInterface::LINE_END): string
    {
        $headers = $this->mimePart->getPreparedHeaders();
        $headersString = $headers->toString();

        return str_replace("\r\n", $endOfLine, $headersString);
    }

    /**
     * Get the MimePart object
     *
     * @return TextPart | DataPart
     */
    public function getMimePart(): TextPart | DataPart
    {
        return $this->mimePart;
    }
}
