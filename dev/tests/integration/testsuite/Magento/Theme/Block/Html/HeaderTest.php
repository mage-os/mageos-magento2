<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Theme\Block\Html;

use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks the logged-in greeting binding that html/header.phtml renders.
 */
#[AppArea('frontend')]
class HeaderTest extends TestCase
{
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
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        Phrase::setRenderer($this->originalRenderer);
        parent::tearDown();
    }

    /**
     * The greeting must reach Knockout as a single JS string literal holding the translation verbatim.
     *
     * @param string $translation
     * @return void
     */
    #[DataProvider('greetingTranslationDataProvider')]
    public function testLoggedInGreetingKeepsTranslationAsOneStringLiteral(string $translation): void
    {
        Phrase::setRenderer($this->createTranslationRenderer('Welcome, %1!', $translation));

        $binding = $this->getLoggedInGreetingBinding();

        // The name goes in with split/join: String.prototype.replace() would expand "$&" and "$'" in it.
        $this->assertMatchesRegularExpression(
            '/^text: (.+)\.\s*split\(\'%1\'\)\.join\(customer\(\)\.fullname\)$/s',
            $binding
        );
        preg_match('/^text: (.+)\.\s*split\(/s', $binding, $matches);
        $literal = $matches[1];

        // Valid JSON string syntax is valid JS string syntax, so the literal cannot end early.
        $this->assertStringStartsWith('"', $literal);
        $this->assertSame($translation, json_decode($literal, false, 2, JSON_THROW_ON_ERROR));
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
     * Render the welcome part of the header and return the logged-in span's data-bind as a browser decodes it.
     *
     * @return string
     */
    private function getLoggedInGreetingBinding(): string
    {
        $html = Bootstrap::getObjectManager()->get(LayoutInterface::class)
            ->createBlock(Header::class)
            ->setTemplate('Magento_Theme::html/header.phtml')
            ->setShowPart('welcome')
            ->toHtml();

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR));
        $spans = (new \DOMXPath($dom))->query('//span[@class="logged-in"]');
        $this->assertSame(1, $spans->length, $html);

        return trim($spans->item(0)->getAttribute('data-bind'));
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
