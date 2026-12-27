<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Mail\Test\Unit;

use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimePart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for MimePart class
 */
#[CoversClass(MimePart::class)]
class MimePartTest extends TestCase
{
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
}
