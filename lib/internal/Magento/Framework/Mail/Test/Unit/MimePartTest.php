<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Mail\Test\Unit;

use Magento\Framework\Mail\Exception\InvalidArgumentException;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimePart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Part\File;

/**
 * Unit tests for MimePart class
 */
#[CoversClass(MimePart::class)]
class MimePartTest extends TestCase
{
    /**
     * More than 2 MB, so php://temp uses a file
     */
    private const FILE_SIZE_LIMIT = 2700000;

    /**
     * Test that the getters return the values of a text part
     *
     * @return void
     */
    public function testGettersOfTextPart(): void
    {
        $part = new MimePart(
            "Größe: 5\n",
            MimeInterface::TYPE_TEXT,
            'import.log',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );

        $this->assertSame(MimeInterface::TYPE_TEXT, $part->getType());
        $this->assertSame(MimeInterface::ENCODING_BASE64, $part->getEncoding());
        $this->assertSame('import.log', $part->getFileName());
        $this->assertSame('utf-8', $part->getCharset());
        $this->assertSame(base64_encode("Größe: 5\n"), $part->getContent());
        $this->assertSame("Größe: 5\n", $part->getRawContent());

        $headers = $part->getHeaders();
        $this->assertStringContainsString('Content-Type: text/plain; charset=utf-8', $headers);
        $this->assertStringContainsString("Content-Transfer-Encoding: base64\n", $headers);
        $this->assertStringNotContainsString("\r", $headers);
    }

    /**
     * Test that the getters return the values of a data part
     *
     * @return void
     */
    public function testGettersOfDataPart(): void
    {
        $part = new MimePart(
            '%PDF-1.4 test',
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );

        $this->assertSame('application/pdf', $part->getType());
        $this->assertSame(MimeInterface::ENCODING_BASE64, $part->getEncoding());
        $this->assertSame('test.pdf', $part->getFileName());
        $this->assertSame('', $part->getCharset());
        $this->assertSame(base64_encode('%PDF-1.4 test'), $part->getContent());
        $this->assertFalse($part->isStream());
        $this->assertNull($part->getEncodedStream());
    }

    /**
     * Test that a part without file name returns an empty one
     *
     * @return void
     */
    public function testGetFileNameWithoutFileName(): void
    {
        $this->assertSame('', (new MimePart('<p>Hello</p>'))->getFileName());
    }

    /**
     * Test that the requested line ending is used for encoded content, and 8bit content is not changed
     *
     * @param string $encoding
     * @param string $expected
     * @return void
     */
    #[DataProvider('lineEndingDataProvider')]
    public function testGetContentLineEnding(string $encoding, string $expected): void
    {
        $part = new MimePart("a=b\r\nc", 'text/csv', 'test.csv', MimeInterface::DISPOSITION_ATTACHMENT, $encoding);

        $this->assertSame($expected, $part->getContent("\n"));
    }

    /**
     * Data provider for testGetContentLineEnding
     *
     * @return array
     */
    public static function lineEndingDataProvider(): array
    {
        return [
            'quoted-printable' => [MimeInterface::ENCODING_QUOTED_PRINTABLE, "a=3Db\nc"],
            '8bit' => [MimeInterface::ENCODING_8BIT, "a=b\r\nc"],
        ];
    }

    /**
     * Test that a part created from a stream can be read repeatedly without changing what is sent
     *
     * @return void
     */
    public function testStreamPart(): void
    {
        $content = str_repeat("stream data\n", 20);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        $part = new MimePart(
            $stream,
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );
        $sent = $part->getMimePart()->bodyToString();

        $this->assertTrue($part->isStream());
        $this->assertSame($content, base64_decode(stream_get_contents($part->getEncodedStream())));
        $this->assertSame($content, base64_decode($part->getContent()));
        $this->assertSame($content, $part->getRawContent());
        $this->assertSame($sent, $part->getMimePart()->bodyToString());
    }

    /**
     * Test that a stream with an empty or falsy body is returned as it is sent
     *
     * @param string $content
     * @return void
     */
    #[DataProvider('smallStreamDataProvider')]
    public function testSmallStream(string $content): void
    {
        $part = $this->createStreamPart($content, MimeInterface::ENCODING_BASE64);

        $this->assertSame(base64_encode($content), stream_get_contents($part->getEncodedStream()));
        $this->assertSame(base64_encode($content), $part->getContent());
        $this->assertSame($content, $part->getRawContent());
    }

    /**
     * Data provider for testSmallStream
     *
     * @return array
     */
    public static function smallStreamDataProvider(): array
    {
        return [
            'empty' => [''],
            'zero' => ['0'],
        ];
    }

    /**
     * Test the line endings of a stream that is encoded in more than one chunk
     *
     * @param string $encoding
     * @param string $endOfLine
     * @return void
     */
    #[DataProvider('streamLineEndingDataProvider')]
    public function testStreamLineEnding(string $encoding, string $endOfLine): void
    {
        // Puts a line ending on every position of a chunk boundary
        $content = str_repeat("a\r\n", 20000) . "\r";
        $part = $this->createStreamPart($content, $encoding);
        $expected = $part->getMimePart()->bodyToString();
        if ($encoding !== MimeInterface::ENCODING_8BIT) {
            $expected = str_replace("\r\n", $endOfLine, $expected);
        }

        $this->assertSame($expected, stream_get_contents($part->getEncodedStream($endOfLine)));
        $this->assertSame($expected, $part->getContent($endOfLine));
    }

    /**
     * Data provider for testStreamLineEnding
     *
     * @return array
     */
    public static function streamLineEndingDataProvider(): array
    {
        return [
            'base64, LF' => [MimeInterface::ENCODING_BASE64, "\n"],
            'base64, CRLF' => [MimeInterface::ENCODING_BASE64, "\r\n"],
            'quoted-printable, LF' => [MimeInterface::ENCODING_QUOTED_PRINTABLE, "\n"],
            '8bit, LF' => [MimeInterface::ENCODING_8BIT, "\n"],
        ];
    }

    /**
     * Test that reading a getter first does not empty an attachment from a stream that cannot be rewound
     *
     * @param string $getter
     * @return void
     */
    #[DataProvider('nonSeekableStreamDataProvider')]
    public function testNonSeekableStream(string $getter): void
    {
        $content = str_repeat("stream data\n", 20);
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $part = new MimePart(
            $reader,
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );
        // Written after the part is created, because the source should only be read when it is needed
        fwrite($writer, $content);
        fclose($writer);

        $value = $part->$getter();
        $value = is_resource($value) ? stream_get_contents($value) : $value;
        $this->assertSame($content, $getter === 'getRawContent' ? $value : base64_decode($value));

        $sent = implode('', iterator_to_array($part->getMimePart()->bodyToIterable(), false));
        $this->assertSame($content, base64_decode($sent));
        $this->assertSame($content, $part->getRawContent());

        unset($part);
        $this->assertIsResource($reader, 'The stream of the caller should stay open');
        fclose($reader);
    }

    /**
     * Test that a pipe can still be closed by the caller after the part is sent
     *
     * @return void
     */
    public function testPipeStaysOpen(): void
    {
        // phpcs:ignore Magento2.Security.InsecureFunction
        $pipe = popen('printf sample; exit 7', 'r');
        $part = new MimePart(
            $pipe,
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );
        $sent = implode('', iterator_to_array($part->getMimePart()->bodyToIterable(), false));
        unset($part);

        $this->assertSame('sample', base64_decode($sent));
        $this->assertSame(7, pclose($pipe));
    }

    /**
     * Test that a failed write of the encoded copy is reported and does not change what is sent afterwards
     *
     * @param string $getter
     * @param bool $throwOnError
     * @return void
     */
    #[DataProvider('failedWriteDataProvider')]
    #[RequiresFunction('posix_setrlimit')]
    #[RequiresFunction('pcntl_signal')]
    public function testFailedWrite(string $getter, bool $throwOnError): void
    {
        // More than 2 MB, so php://temp uses a file
        $content = str_repeat("stream data\n", 262144);
        $part = $this->createStreamPart($content, MimeInterface::ENCODING_BASE64);
        $error = $this->readWithFileSizeLimit($part, $getter, $throwOnError);

        $this->assertNotNull($error, 'A partial copy should not be returned');
        $sent = implode('', iterator_to_array($part->getMimePart()->bodyToIterable(), false));
        $this->assertTrue($content === base64_decode($sent), 'The attachment should be sent unchanged');
        $this->assertTrue($content === base64_decode($part->getContent()));
    }

    /**
     * Data provider for testFailedWrite
     *
     * @return array
     */
    public static function failedWriteDataProvider(): array
    {
        return [
            'encoded stream, error is logged' => ['getEncodedStream', false],
            'encoded stream, error is thrown' => ['getEncodedStream', true],
            'content, error is logged' => ['getContent', false],
            'content, error is thrown' => ['getContent', true],
        ];
    }

    /**
     * Test that an attachment is not sent incomplete when the cache of a pipe could not be written
     *
     * @param string $getter
     * @param bool $throwOnError
     * @return void
     */
    #[DataProvider('failedCacheWriteDataProvider')]
    #[RequiresFunction('posix_setrlimit')]
    #[RequiresFunction('pcntl_signal')]
    public function testFailedCacheWrite(string $getter, bool $throwOnError): void
    {
        // One byte more than the limit
        // phpcs:ignore Magento2.Security.InsecureFunction
        $pipe = popen('head -c ' . (self::FILE_SIZE_LIMIT + 1) . ' /dev/zero', 'r');
        $part = new MimePart(
            $pipe,
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );
        $error = $this->readWithFileSizeLimit($part, $getter, $throwOnError);
        $sendError = null;
        try {
            iterator_to_array($part->getMimePart()->bodyToIterable(), false);
        } catch (InvalidArgumentException $e) {
            $sendError = $e;
        }
        unset($part);
        pclose($pipe);

        $this->assertNotNull($error, 'The getter should report that the cache is incomplete');
        $this->assertNotNull($sendError, 'The attachment should not be sent incomplete');
    }

    /**
     * Data provider for testFailedCacheWrite
     *
     * @return array
     */
    public static function failedCacheWriteDataProvider(): array
    {
        return [
            'raw content, error is logged' => ['getRawContent', false],
            'raw content, error is thrown' => ['getRawContent', true],
            'encoded stream, error is logged' => ['getEncodedStream', false],
            'encoded stream, error is thrown' => ['getEncodedStream', true],
        ];
    }

    /**
     * Data provider for testNonSeekableStream
     *
     * @return array
     */
    public static function nonSeekableStreamDataProvider(): array
    {
        return [
            'encoded stream' => ['getEncodedStream'],
            'content' => ['getContent'],
            'raw content' => ['getRawContent'],
        ];
    }

    /**
     * Test that the file name that Symfony takes from the path is returned
     *
     * @return void
     */
    public function testGetFileNameOfFile(): void
    {
        $part = new MimePart(
            new File('/tmp/fixture.pdf'),
            'application/pdf',
            null,
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );

        $this->assertSame('fixture.pdf', $part->getFileName());
    }

    /**
     * Test that a part serialized before the file name and stream properties existed can still be read
     *
     * @return void
     */
    public function testUnserializeWithoutNewProperties(): void
    {
        $part = new MimePart('%PDF-1.4 test', 'application/pdf', 'test.pdf');
        $property = "\0" . MimePart::class . "\0mimePart";
        // phpcs:disable Magento2.Security.InsecureFunction
        $old = sprintf(
            'O:%d:"%s":1:{%s%s}',
            strlen(MimePart::class),
            MimePart::class,
            serialize($property),
            serialize($part->getMimePart())
        );
        $part = unserialize($old);
        // phpcs:enable Magento2.Security.InsecureFunction

        $this->assertSame('test.pdf', $part->getFileName());
        $this->assertFalse($part->isStream());
        $this->assertSame('%PDF-1.4 test', $part->getRawContent());
    }

    /**
     * Call a getter while files cannot grow beyond the limit, and return the error
     *
     * @param MimePart $part
     * @param string $getter
     * @param bool $throwOnError
     * @return InvalidArgumentException|null
     */
    private function readWithFileSizeLimit(
        MimePart $part,
        string $getter,
        bool $throwOnError
    ): ?InvalidArgumentException {
        $limits = posix_getrlimit();
        [$soft, $hard] = array_map(
            static fn ($limit) => $limit === 'unlimited' ? POSIX_RLIMIT_INFINITY : (int)$limit,
            [$limits['soft filesize'], $limits['hard filesize']]
        );
        $error = null;

        set_error_handler(
            static fn (int $code, string $message) => $throwOnError ? throw new \Exception($message, $code) : true
        );
        // By default this signal ends the process when a write exceeds the limit
        $signalHandler = pcntl_signal_get_handler(SIGXFSZ);
        pcntl_signal(SIGXFSZ, SIG_IGN);
        posix_setrlimit(POSIX_RLIMIT_FSIZE, self::FILE_SIZE_LIMIT, $hard);
        try {
            $part->$getter();
        } catch (InvalidArgumentException $e) {
            $error = $e;
        } finally {
            posix_setrlimit(POSIX_RLIMIT_FSIZE, $soft, $hard);
            pcntl_signal(SIGXFSZ, $signalHandler);
            restore_error_handler();
        }

        return $error;
    }

    /**
     * Create a part from a seekable stream
     *
     * @param string $content
     * @param string $encoding
     * @return MimePart
     */
    private function createStreamPart(string $content, string $encoding): MimePart
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);

        return new MimePart(
            $stream,
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            $encoding
        );
    }
}
