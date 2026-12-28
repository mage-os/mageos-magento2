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
use Symfony\Component\Mime\Part\DataPart;

/**
 * Unit tests for MimePart class
 */
#[CoversClass(MimePart::class)]
class MimePartTest extends TestCase
{
    /**
     * Test that text parts are attachments only if they have a file name or the disposition "attachment"
     *
     * @param string $type
     * @param string|null $fileName
     * @param string|null $disposition
     * @param bool $isAttachment
     * @return void
     */
    #[DataProvider('textPartDataProvider')]
    public function testTextPartIsAttachment(
        string $type,
        ?string $fileName,
        ?string $disposition,
        bool $isAttachment
    ): void {
        $part = (new MimePart('Content', $type, $fileName, $disposition))->getMimePart();

        $this->assertSame($isAttachment, $part instanceof DataPart);
        $this->assertSame($type, $part->getMediaType() . '/' . $part->getMediaSubtype());
    }

    /**
     * Data provider for testTextPartIsAttachment
     *
     * @return array
     */
    public static function textPartDataProvider(): array
    {
        $inline = MimeInterface::DISPOSITION_INLINE;
        $attachment = MimeInterface::DISPOSITION_ATTACHMENT;

        return [
            'inline plain text' => [MimeInterface::TYPE_TEXT, null, $inline, false],
            'inline HTML' => [MimeInterface::TYPE_HTML, null, $inline, false],
            'HTML without disposition' => [MimeInterface::TYPE_HTML, null, null, false],
            'inline HTML with an empty file name' => [MimeInterface::TYPE_HTML, '', $inline, false],
            'attached plain text' => [MimeInterface::TYPE_TEXT, 'import.log', $attachment, true],
            'attached HTML' => [MimeInterface::TYPE_HTML, 'terms.html', $attachment, true],
            'attached plain text without file name' => [MimeInterface::TYPE_TEXT, null, $attachment, true],
            'inline plain text with file name' => [MimeInterface::TYPE_TEXT, 'import.log', $inline, true],
        ];
    }

    /**
     * Test that a text attachment keeps its file name, charset, encoding and content
     *
     * @return void
     */
    public function testTextAttachmentKeepsItsProperties(): void
    {
        $content = mb_convert_encoding("Größe: 5\n", 'ISO-8859-1', 'UTF-8');
        $part = new MimePart(
            $content,
            MimeInterface::TYPE_TEXT,
            'import.log',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64,
            charset: 'iso-8859-1'
        );

        $this->assertSame('import.log', $part->getFileName());
        $this->assertSame('iso-8859-1', $part->getCharset());
        $this->assertSame(MimeInterface::DISPOSITION_ATTACHMENT, $part->getDisposition());
        $this->assertSame($content, $part->getRawContent());

        $headers = $part->getMimePart()->getPreparedHeaders();
        $this->assertSame(
            'text/plain; charset=iso-8859-1; name=import.log',
            $headers->get('Content-Type')->getBodyAsString()
        );
        $this->assertSame('base64', $headers->get('Content-Transfer-Encoding')->getBodyAsString());
        $this->assertSame('import.log', $headers->getHeaderParameter('Content-Disposition', 'filename'));
    }
}
