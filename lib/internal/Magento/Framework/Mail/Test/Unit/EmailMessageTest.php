<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mail\Test\Unit;

use Magento\Framework\Mail\Address;
use Magento\Framework\Mail\AddressFactory;
use Magento\Framework\Mail\EmailMessage;
use Magento\Framework\Mail\Message;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimeMessage;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePart;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Message as SymfonyMessage;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\MixedPart;
use Symfony\Component\Mime\Part\TextPart;

/**
 * Unit tests for EmailMessage class
 *
 * @covers \Magento\Framework\Mail\EmailMessage
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class EmailMessageTest extends TestCase
{
    /**
     * Test email constant
     */
    private const string EMAIL = 'test@example.com';

    /**
     * Test name constant
     */
    private const string NAME = 'Test Name';

    /**
     * Test subject constant
     */
    private const string SUBJECT = 'Test Subject';

    /**
     * Test body constant
     */
    private const string BODY = 'Test body content';

    /**
     * @var MimeMessageInterfaceFactory&MockObject
     */
    private MimeMessageInterfaceFactory|MockObject $mimeMessageFactory;

    /**
     * @var AddressFactory&MockObject
     */
    private AddressFactory|MockObject $addressFactory;

    /**
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface|MockObject $logger;

    /**
     * Set up test dependencies
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->mimeMessageFactory = $this->createMock(MimeMessageInterfaceFactory::class);
        $this->addressFactory = $this->createMock(AddressFactory::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->addressFactory->method('create')
            ->willReturnCallback(fn(array $args): Address => new Address($args['email'], $args['name']));
        $this->mimeMessageFactory->method('create')
            ->willReturnCallback(fn(array $args): MimeMessage => new MimeMessage($args['parts']));
    }

    /**
     * Create EmailMessage instance with provided options
     *
     * @param array<string, mixed> $options
     * @return EmailMessage
     */
    private function createMessage(array $options = []): EmailMessage
    {
        $body = $options['body'] ?? self::BODY;
        $textPart = new TextPart($body, 'utf-8', 'plain');
        $symfonyMessage = $options['symfonyMessage'] ?? new SymfonyMessage(null, $textPart);

        $mock = $this->getMockBuilder(MimeMessage::class)
            ->onlyMethods(['getMimeMessage'])
            ->disableOriginalConstructor()
            ->getMock();
        $mock->method('getMimeMessage')->willReturn($symfonyMessage);

        return new EmailMessage(
            $options['mimeMessage'] ?? $mock,
            $options['to'] ?? [new Address(self::EMAIL, self::NAME)],
            $this->mimeMessageFactory,
            $this->addressFactory,
            $options['from'] ?? null,
            $options['cc'] ?? null,
            $options['bcc'] ?? null,
            $options['replyTo'] ?? null,
            $options['sender'] ?? null,
            $options['subject'] ?? '',
            $options['encoding'] ?? 'utf-8',
            $this->logger
        );
    }

    /**
     * Test basic construction and core getter methods
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @covers \Magento\Framework\Mail\EmailMessage::getSymfonyMessage
     * @covers \Magento\Framework\Mail\EmailMessage::getHeaders
     * @covers \Magento\Framework\Mail\EmailMessage::getBodyText
     * @covers \Magento\Framework\Mail\EmailMessage::toString
     * @return void
     */
    public function testBasicConstruction(): void
    {
        $message = $this->createMessage([
            'subject' => self::SUBJECT,
            'from' => [new Address(self::EMAIL, self::NAME)]
        ]);

        $this->assertInstanceOf(SymfonyMessage::class, $message->getSymfonyMessage());
        $this->assertIsArray($message->getHeaders());
        $this->assertGreaterThan(0, count($message->getHeaders()));
        $this->assertStringContainsString(self::BODY, $message->getBodyText());
        $this->assertStringContainsString(self::SUBJECT, $message->toString());
    }

    /**
     * Test getMessageBody returns the body the email was created with
     *
     * @param MimePart[] $parts
     * @return void
     */
    #[DataProvider('messageBodyDataProvider')]
    public function testGetMessageBody(array $parts): void
    {
        $mimeMessage = new MimeMessage($parts);
        $messageBody = $this->createMessage(['mimeMessage' => $mimeMessage])->getMessageBody();

        $this->assertSame($mimeMessage, $messageBody);
        $this->assertCount(count($parts), $messageBody->getParts());
    }

    /**
     * Data provider for testGetMessageBody
     *
     * @return array<string, array{MimePart[]}>
     */
    public static function messageBodyDataProvider(): array
    {
        $body = new MimePart(self::BODY, MimeInterface::TYPE_HTML);
        $attachment = new MimePart(
            '%PDF-1.4 test',
            'application/pdf',
            'test.pdf',
            MimeInterface::DISPOSITION_ATTACHMENT,
            MimeInterface::ENCODING_BASE64
        );

        return [
            'body only' => [[$body]],
            'body and attachment' => [[$body, $attachment]],
            'attachment only' => [[$attachment]],
        ];
    }

    /**
     * Test getMessageBody returns the text that replaced the original body
     *
     * @param string $method
     * @param string $contentType
     * @return void
     */
    #[DataProvider('replacedBodyDataProvider')]
    public function testGetMessageBodyAfterBodyWasReplaced(string $method, string $contentType): void
    {
        $message = $this->createMessage(['mimeMessage' => new MimeMessage([new MimePart(self::BODY)])]);
        $message->$method('New content');
        $messageBody = $message->getMessageBody();

        $this->assertCount(1, $messageBody->getParts());
        $this->assertSame('New content', $messageBody->getPartContent(0));
        $headers = $messageBody->getPartHeadersAsArray(0);
        $this->assertSame($contentType, $headers['Content-Type']);
        $this->assertSame(MimeInterface::ENCODING_QUOTED_PRINTABLE, $headers['Content-Transfer-Encoding']);
        $this->assertSame(MimeInterface::DISPOSITION_INLINE, $headers['Content-Disposition']);
    }

    /**
     * Data provider for testGetMessageBodyAfterBodyWasReplaced
     *
     * @return array<string, array{string, string}>
     */
    public static function replacedBodyDataProvider(): array
    {
        return [
            'plain text' => ['setBodyText', 'text/plain; charset=utf-8'],
            'HTML' => ['setBodyHtml', 'text/html; charset=utf-8'],
        ];
    }

    /**
     * Test getMessageBody keeps all parts of a multipart message that replaced the original body
     *
     * @return void
     */
    public function testGetMessageBodyAfterBodyWasReplacedWithMultipart(): void
    {
        $message = $this->createMessage(['mimeMessage' => new MimeMessage([new MimePart(self::BODY)])]);
        $message->setBody(
            new SymfonyMessage(
                null,
                new MixedPart(
                    new TextPart("Gr\xF6\xDFe", 'iso-8859-1', 'html'),
                    new DataPart('%PDF-1.4 test', 'test.pdf', 'application/pdf')
                )
            )
        );
        $messageBody = $message->getMessageBody();

        $this->assertCount(2, $messageBody->getParts());
        $this->assertSame('text/html; charset=iso-8859-1', $messageBody->getPartHeadersAsArray(0)['Content-Type']);
        $this->assertSame('Gr=F6=DFe', $messageBody->getPartContent(0));
        $attachmentHeaders = $messageBody->getPartHeadersAsArray(1);
        $this->assertSame('application/pdf; name=test.pdf', $attachmentHeaders['Content-Type']);
        $this->assertStringContainsString('filename=test.pdf', $attachmentHeaders['Content-Disposition']);
        $this->assertSame('%PDF-1.4 test', base64_decode($messageBody->getPartContent(1), true));
    }

    /**
     * Test getMessageBody returns the body that replaced the original one while the constructor was running
     *
     * The subclass declares the return type setBody() has in Message, as existing subclasses can do.
     *
     * @return void
     */
    public function testGetMessageBodyAfterBodyWasReplacedInConstructor(): void
    {
        $message = new class(
            new MimeMessage([new MimePart(self::BODY)]),
            [new Address(self::EMAIL, self::NAME)],
            $this->mimeMessageFactory,
            $this->addressFactory,
            logger: $this->logger
        ) extends EmailMessage {
            /**
             * @inheritDoc
             */
            public function setBody($body): Message
            {
                return parent::setBody(
                    new SymfonyMessage(null, new TextPart($body->getBody()->getBody() . ' and footer'))
                );
            }
        };

        $this->assertSame(self::BODY . ' and footer', $message->getSymfonyMessage()->getBody()->getBody());
        $this->assertSame(self::BODY . ' and footer', $message->getMessageBody()->getPartContent(0));
    }

    /**
     * Test getMessageBody follows a body that was changed directly on the Symfony message
     *
     * @return void
     */
    public function testGetMessageBodyAfterSymfonyBodyWasChanged(): void
    {
        $message = $this->createMessage(['mimeMessage' => new MimeMessage([new MimePart(self::BODY)])]);
        $message->getSymfonyMessage()->setBody(new TextPart('New content'));

        $this->assertSame('New content', $message->getMessageBody()->getPartContent(0));
    }

    /**
     * Data provider for address getter tests
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function addressDataProvider(): array
    {
        return [
            'to' => ['getTo', 'to', false],
            'from' => ['getFrom', 'from', true],
            'cc' => ['getCc', 'cc', true],
            'bcc' => ['getBcc', 'bcc', true],
            'replyTo' => ['getReplyTo', 'replyTo', true],
        ];
    }

    /**
     * Test address getter methods return correct Address arrays
     *
     * @dataProvider addressDataProvider
     * @covers \Magento\Framework\Mail\EmailMessage::getTo
     * @covers \Magento\Framework\Mail\EmailMessage::getFrom
     * @covers \Magento\Framework\Mail\EmailMessage::getCc
     * @covers \Magento\Framework\Mail\EmailMessage::getBcc
     * @covers \Magento\Framework\Mail\EmailMessage::getReplyTo
     * @param string $method
     * @param string $option
     * @param bool $nullableIfEmpty
     * @return void
     */
    #[DataProvider('addressDataProvider')]
    public function testAddressGetters(string $method, string $option, bool $nullableIfEmpty): void
    {
        $testEmail = 'test@test.com';
        $testName = 'Test';
        $options = $option === 'to'
            ? [$option => [new Address($testEmail, $testName)]]
            : ['to' => [new Address(self::EMAIL, self::NAME)], $option => [new Address($testEmail, $testName)]];

        $result = $this->createMessage($options)->$method();
        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertInstanceOf(Address::class, $result[0]);
        $this->assertSame($testEmail, $result[0]->getEmail());
        $this->assertSame($testName, $result[0]->getName());

        if ($nullableIfEmpty) {
            $this->assertNull($this->createMessage()->$method());
        }
    }

    /**
     * Test getSender returns Address when set and null when not set
     *
     * @covers \Magento\Framework\Mail\EmailMessage::getSender
     * @return void
     */
    public function testGetSender(): void
    {
        $message = $this->createMessage(['sender' => new Address(self::EMAIL, self::NAME)]);
        $sender = $message->getSender();
        $this->assertInstanceOf(Address::class, $sender);
        $this->assertSame(self::EMAIL, $sender->getEmail());

        $this->assertNull($this->createMessage()->getSender());
    }

    /**
     * Test getEncoding returns Content-Transfer-Encoding header value
     *
     * @covers \Magento\Framework\Mail\EmailMessage::getEncoding
     * @return void
     */
    public function testGetEncoding(): void
    {
        $textPart = new TextPart(self::BODY, 'utf-8', 'plain', 'quoted-printable');
        $symfonyMessage = new SymfonyMessage(null, $textPart);
        $symfonyMessage->getHeaders()->addTextHeader('Content-Transfer-Encoding', 'quoted-printable');

        $message = $this->createMessage(['symfonyMessage' => $symfonyMessage]);
        $this->assertSame('quoted-printable', $message->getEncoding());
    }

    /**
     * Test getEncoding returns a charset when the message has no Content-Transfer-Encoding header
     *
     * @param string $encoding
     * @param string $expected
     * @return void
     */
    #[DataProvider('encodingDataProvider')]
    public function testGetEncodingWithoutHeader(string $encoding, string $expected): void
    {
        $message = $this->createMessage(
            ['mimeMessage' => new MimeMessage([new MimePart(self::BODY)]), 'encoding' => $encoding]
        );

        $this->assertSame($expected, $message->getEncoding());
    }

    /**
     * Data provider for testGetEncodingWithoutHeader
     *
     * @return array<string, array{string, string}>
     */
    public static function encodingDataProvider(): array
    {
        return [
            'given charset' => ['iso-8859-1', 'iso-8859-1'],
            'empty charset, as TransportBuilder passes it' => ['', 'utf-8'],
        ];
    }

    /**
     * Data provider for address format tests
     *
     * @return array<string, array{array<int, Address|array<string, string>>}>
     */
    public static function addressFormatDataProvider(): array
    {
        return [
            'Address object' => [[new Address('test@test.com', 'Test Name')]],
            'array format' => [[['email' => 'test@test.com', 'name' => 'Test Name']]],
            'array without name' => [[['email' => 'test@test.com']]],
            'multiple addresses' => [[new Address('a@b.com', 'A'), new Address('c@d.com', 'C')]],
        ];
    }

    /**
     * Test various address input formats are handled correctly
     *
     * @dataProvider addressFormatDataProvider
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @covers \Magento\Framework\Mail\EmailMessage::getTo
     * @param array<int, Address|array<string, string>> $to
     * @return void
     */
    #[DataProvider('addressFormatDataProvider')]
    public function testAddressFormats(array $to): void
    {
        $message = $this->createMessage(['to' => $to]);
        $this->assertCount(count($to), $message->getTo());
    }

    /**
     * Test Address with null name is handled correctly
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @return void
     */
    public function testAddressWithNullName(): void
    {
        $address = $this->createMock(Address::class);
        $address->method('getEmail')->willReturn(self::EMAIL);
        $address->method('getName')->willReturn(null);

        $message = $this->createMessage(['to' => [$address]]);
        $this->assertCount(1, $message->getTo());
    }

    /**
     * Data provider for subject handling edge cases
     *
     * @return array<string, array{string|null, bool}>
     */
    public static function subjectDataProvider(): array
    {
        return [
            'with subject' => [self::SUBJECT, true],
            'empty subject' => ['', false],
            'null subject' => [null, false],
        ];
    }

    /**
     * Test subject header is only added when subject is non-empty
     *
     * @dataProvider subjectDataProvider
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @covers \Magento\Framework\Mail\EmailMessage::getHeaders
     * @param string|null $subject
     * @param bool $shouldExist
     * @return void
     */
    #[DataProvider('subjectDataProvider')]
    public function testSubjectHandling(?string $subject, bool $shouldExist): void
    {
        $message = $this->createMessage(['subject' => $subject ?? '']);
        $headers = implode("\n", $message->getHeaders());

        if ($shouldExist) {
            $this->assertStringContainsString('Subject:', $headers);
        } else {
            $this->assertStringNotContainsString('Subject:', $headers);
        }
    }

    /**
     * Test invalid email address is logged and skipped
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @return void
     */
    public function testInvalidEmailIsLoggedAndSkipped(): void
    {
        $this->logger->expects($this->atLeastOnce())
            ->method('warning')
            ->with($this->stringContains('Could not add an invalid email address'), $this->isArray());

        $message = $this->createMessage([
            'to' => [new Address(self::EMAIL, self::NAME), ['email' => 'invalid', 'name' => 'Bad']],
        ]);
        $this->assertInstanceOf(EmailMessage::class, $message);
    }

    /**
     * Test MIME-encoded email with spaces triggers sanitization and is logged
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @return void
     */
    public function testEncodedEmailWithSpacesIsLoggedAndSkipped(): void
    {
        $this->logger->expects($this->atLeastOnce())
            ->method('warning')
            ->with($this->stringContains('Could not add an invalid email address'), $this->isArray());

        $encodedEmail = '=?UTF-8?B?' . base64_encode('test user@example.com') . '?=';
        $message = $this->createMessage([
            'to' => [new Address(self::EMAIL, self::NAME), new Address($encodedEmail, 'Invalid')],
        ]);
        $this->assertInstanceOf(EmailMessage::class, $message);
    }

    /**
     * Test valid MIME-encoded email passes sanitization
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @return void
     */
    public function testValidEncodedEmailPasses(): void
    {
        $encodedEmail = '=?UTF-8?B?' . base64_encode('test@example.com') . '?=';
        $message = $this->createMessage(['to' => [new Address($encodedEmail, self::NAME)]]);
        $this->assertInstanceOf(EmailMessage::class, $message);
    }

    /**
     * Test getBodyText returns empty string when body is null
     *
     * @covers \Magento\Framework\Mail\EmailMessage::getBodyText
     * @return void
     */
    public function testGetBodyTextWithNullBody(): void
    {
        $message = $this->createMessage(['symfonyMessage' => new SymfonyMessage()]);
        $this->assertSame('', $message->getBodyText());
    }

    /**
     * Test getMessageBody returns an empty message when a message without body replaced the original one
     *
     * @return void
     */
    public function testGetMessageBodyWithoutBody(): void
    {
        $message = $this->createMessage();
        $message->setBody(new SymfonyMessage());

        $this->assertSame([], $message->getMessageBody()->getParts());
    }

    /**
     * Test empty 'to' recipients does not throw exception due to bug
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @covers \Magento\Framework\Mail\EmailMessage::getTo
     * @return void
     */
    public function testEmptyToRecipientsDoesNotThrow(): void
    {
        $message = $this->createMessage(['to' => []]);
        $this->assertSame([], $message->getTo());
    }

    /**
     * Test all address types work correctly when used together
     *
     * @covers \Magento\Framework\Mail\EmailMessage::__construct
     * @covers \Magento\Framework\Mail\EmailMessage::getTo
     * @covers \Magento\Framework\Mail\EmailMessage::getFrom
     * @covers \Magento\Framework\Mail\EmailMessage::getCc
     * @covers \Magento\Framework\Mail\EmailMessage::getBcc
     * @covers \Magento\Framework\Mail\EmailMessage::getReplyTo
     * @covers \Magento\Framework\Mail\EmailMessage::getSender
     * @return void
     */
    public function testAllAddressTypesTogether(): void
    {
        $address = fn(string $prefix): Address => new Address("$prefix@test.com", ucfirst($prefix));

        $message = $this->createMessage([
            'from' => [$address('from')],
            'cc' => [$address('cc')],
            'bcc' => [$address('bcc')],
            'replyTo' => [$address('reply')],
            'sender' => $address('sender'),
            'subject' => self::SUBJECT,
        ]);

        // Verify To address
        $this->assertCount(1, $message->getTo());
        $this->assertInstanceOf(Address::class, $message->getTo()[0]);
        $this->assertSame(self::EMAIL, $message->getTo()[0]->getEmail());

        // Verify From address
        $this->assertCount(1, $message->getFrom());
        $this->assertInstanceOf(Address::class, $message->getFrom()[0]);
        $this->assertSame('from@test.com', $message->getFrom()[0]->getEmail());

        // Verify Cc address
        $this->assertCount(1, $message->getCc());
        $this->assertInstanceOf(Address::class, $message->getCc()[0]);
        $this->assertSame('cc@test.com', $message->getCc()[0]->getEmail());

        // Verify Bcc address
        $this->assertCount(1, $message->getBcc());
        $this->assertInstanceOf(Address::class, $message->getBcc()[0]);
        $this->assertSame('bcc@test.com', $message->getBcc()[0]->getEmail());

        // Verify ReplyTo address
        $this->assertCount(1, $message->getReplyTo());
        $this->assertInstanceOf(Address::class, $message->getReplyTo()[0]);
        $this->assertSame('reply@test.com', $message->getReplyTo()[0]->getEmail());

        // Verify Sender address
        $this->assertInstanceOf(Address::class, $message->getSender());
        $this->assertSame('sender@test.com', $message->getSender()->getEmail());
        $this->assertSame('Sender', $message->getSender()->getName());
    }
}
