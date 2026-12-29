<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mail;

use GuzzleHttp\Psr7\CachingStream;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\StreamWrapper;
use GuzzleHttp\Psr7\Utils;
use Magento\Framework\Mail\Exception\InvalidArgumentException;
use Psr\Http\Message\StreamInterface;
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
    private $fileName = '';

    /**
     * @var bool
     */
    private $isStream = false;

    /**
     * @var resource|null
     */
    private $stream;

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
        if (is_resource($content)) {
            $content = $this->getRewindableStream($content);
            $this->stream = $content;
            $this->isStream = true;
        }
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
        return $this->mimePart instanceof DataPart
            ? $this->mimePart->getFilename() ?? ''
            : $this->fileName;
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
        // 8bit content is sent as it is
        $convertLineEndings = $endOfLine !== "\r\n" && $this->getEncoding() !== MimeInterface::ENCODING_8BIT;
        $carry = '';
        $writeError = null;
        foreach ($this->mimePart->bodyToIterable() as $chunk) {
            if ($writeError !== null) {
                // Symfony removes its encoding filter from the attachment after the last chunk
                continue;
            }
            if ($convertLineEndings) {
                $chunk = $carry . $chunk;
                // The line feed can be in the next chunk
                $carry = str_ends_with($chunk, "\r") ? "\r" : '';
                $chunk = str_replace("\r\n", $endOfLine, $carry === '' ? $chunk : substr($chunk, 0, -1));
            }
            try {
                $this->writeToStream($stream, $chunk);
            } catch (InvalidArgumentException $e) {
                $writeError = $e;
            }
        }
        if ($writeError !== null) {
            throw $writeError;
        }
        $this->writeToStream($stream, $carry);
        rewind($stream);

        return $stream;
    }

    /**
     * @inheritDoc
     */
    public function getContent($endOfLine = MimeInterface::LINE_END)
    {
        if ($this->isStream()) {
            try {
                return stream_get_contents($this->getEncodedStream($endOfLine));
            } catch (\Exception $e) {
                throw new InvalidArgumentException($e->getMessage());
            }
        }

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
        if (is_resource($this->stream)) {
            // TextPart::getBody() returns an empty string for a stream that contains "0"
            try {
                rewind($this->stream);

                return stream_get_contents($this->stream);
            } catch (\Exception $e) {
                throw new InvalidArgumentException($e->getMessage());
            }
        }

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

    /**
     * Get a stream that can be read more than once, so reading a getter does not empty the sent attachment
     *
     * @param resource $stream
     * @return resource
     * @throws InvalidArgumentException
     */
    private function getRewindableStream($stream)
    {
        try {
            if (stream_get_meta_data($stream)['seekable'] && fseek($stream, 0, SEEK_CUR) === 0) {
                return $stream;
            }

            // Detach instead of close, because the stream belongs to the caller
            $source = Utils::streamFor($stream);
            $source = FnStream::decorate($source, ['close' => [$source, 'detach']]);

            // The source is read and cached on the first read, not here
            return StreamWrapper::getResource(new CachingStream($source, $this->createCache()));
        } catch (\Exception $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
    }

    /**
     * Create a cache that cannot be read anymore after a failed write, because the lost data is gone from the source
     *
     * @return StreamInterface
     */
    private function createCache(): StreamInterface
    {
        $cache = Utils::streamFor(fopen('php://temp', 'r+'));
        $isComplete = true;

        return FnStream::decorate($cache, [
            'read' => static function ($length) use ($cache, &$isComplete) {
                if (!$isComplete) {
                    throw new InvalidArgumentException('The content of the stream is incomplete.');
                }

                return $cache->read($length);
            },
            // CachingStream does not check if all data is written
            'write' => static function ($data) use ($cache, &$isComplete) {
                $isComplete = false;
                try {
                    $written = $cache->write($data);
                } catch (\Exception $e) {
                    throw new InvalidArgumentException($e->getMessage());
                }
                if ($written !== strlen($data)) {
                    throw new InvalidArgumentException('Unable to write the content to a temporary stream.');
                }
                $isComplete = true;

                return $written;
            },
        ]);
    }

    /**
     * Write all data to a stream, or fail
     *
     * @param resource $stream
     * @param string $data
     * @return void
     * @throws InvalidArgumentException
     */
    private function writeToStream($stream, string $data): void
    {
        try {
            $written = fwrite($stream, $data);
        } catch (\Exception $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
        if ($written !== strlen($data)) {
            throw new InvalidArgumentException('Unable to write the encoded content to a temporary stream.');
        }
    }
}
