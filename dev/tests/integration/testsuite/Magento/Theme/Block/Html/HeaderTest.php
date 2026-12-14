<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Theme\Block\Html;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks the logged-in greeting that html/header.phtml renders.
 */
#[AppArea('frontend')]
class HeaderTest extends TestCase
{
    private const GREETING_BINDING =
        "text: \$element.getAttribute('data-greeting').split('%1').join(customer().fullname)";

    /**
     * @var RendererInterface
     */
    private $originalRenderer;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->originalRenderer = Phrase::getRenderer();
        $this->resetInlineTranslation();
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        Phrase::setRenderer($this->originalRenderer);
        $this->resetInlineTranslation();
        parent::tearDown();
    }

    /**
     * The greeting must reach Knockout verbatim through the attribute, not as code in the binding.
     *
     * @param string $translation
     * @return void
     */
    #[DataProvider('greetingTranslationDataProvider')]
    public function testLoggedInGreetingKeepsTranslationInAttribute(string $translation): void
    {
        Phrase::setRenderer($this->createTranslationRenderer('Welcome, %1!', $translation));

        $span = $this->getLoggedInGreetingSpan($this->renderWelcomePart());

        // The name goes in with split/join: String.prototype.replace() would expand "$&" and "$'" in it.
        $this->assertSame(self::GREETING_BINDING, trim($span->getAttribute('data-bind')));
        $this->assertSame($translation, $span->getAttribute('data-greeting'));
    }

    /**
     * @return array
     */
    public static function greetingTranslationDataProvider(): array
    {
        return [
            'default' => ['Welcome, %1!'],
            'apostrophe' => ["Bienvenue chez nous, l'ami %1"],
            'double quotes and markup' => ['Hello "%1" <b>&amp;</b> & welcome'],
            'backslash and dollar' => ['Hi %1 \\ $& $1'],
        ];
    }

    /**
     * With inline translation on, the response parser must turn the greeting into one editable phrase.
     *
     * @return void
     */
    #[AppIsolation(true)]
    #[Config('dev/translate_inline/active', 1, 'store', 'default')]
    public function testLoggedInGreetingIsEditableWithInlineTranslation(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $inline = $objectManager->get(InlineInterface::class);
        $this->assertTrue($inline->isAllowed(), 'Inline translation is not active');
        Phrase::setRenderer($objectManager->get(RendererInterface::class));

        $html = $this->renderWelcomePart();
        $this->assertStringContainsString('{{{', $html, 'The phrase renderer added no inline translation markers');

        $body = '<html><body>' . $html . '</body></html>';
        $inline->processResponseBody($body);

        $span = $this->getLoggedInGreetingSpan($body);
        $this->assertTrue($span->hasAttribute('data-translate'), $body);
        $this->assertStringNotContainsString('{{{', $body);
        $this->assertStringNotContainsString('}}}', $body);
        $translateData = json_decode($span->getAttribute('data-translate'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $translateData);
        $this->assertSame('Welcome, %1!', $translateData[0]['original']);
        $this->assertSame('Welcome, %1!', $span->getAttribute('data-greeting'));
        $this->assertSame(self::GREETING_BINDING, trim($span->getAttribute('data-bind')));
    }

    /**
     * Render the welcome part of the header.
     *
     * @return string
     */
    private function renderWelcomePart(): string
    {
        return Bootstrap::getObjectManager()->get(LayoutInterface::class)
            ->createBlock(Header::class)
            ->setTemplate('Magento_Theme::html/header.phtml')
            ->setShowPart('welcome')
            ->toHtml();
    }

    /**
     * Return the logged-in greeting span, with attributes as a browser decodes them.
     *
     * @param string $html
     * @return \DOMElement
     */
    private function getLoggedInGreetingSpan(string $html): \DOMElement
    {
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR));
        $spans = (new \DOMXPath($dom))->query('//span[@class="logged-in"]');
        $this->assertSame(1, $spans->length, $html);

        return $spans->item(0);
    }

    /**
     * Drop the cached inline translation state so the config of the current test applies.
     *
     * @return void
     */
    private function resetInlineTranslation(): void
    {
        $inline = Bootstrap::getObjectManager()->get(InlineInterface::class);
        if ($inline instanceof ResetAfterRequestInterface) {
            $inline->_resetState();
        }
    }

    /**
     * Create a phrase renderer that translates one source text and leaves the rest untouched.
     *
     * @param string $source
     * @param string $translation
     * @return RendererInterface
     */
    private function createTranslationRenderer(string $source, string $translation): RendererInterface
    {
        return new class($source, $translation) implements RendererInterface {
            /**
             * @param string $source
             * @param string $translation
             */
            public function __construct(private readonly string $source, private readonly string $translation)
            {
            }

            /**
             * @inheritdoc
             */
            public function render(array $source, array $arguments)
            {
                $text = end($source);

                return $text === $this->source ? $this->translation : $text;
            }
        };
    }
}
