<?php

declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\MageOS\Installer\Model\Detector;

use MageOS\Installer\Model\Detector\SearchEngineDetector;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SearchEngineDetector
 */
class SearchEngineDetectorTest extends TestCase
{
    /** @var SearchEngineDetector */
    private SearchEngineDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new SearchEngineDetector();
    }

    public function testDetectReturnsNullOrArray(): void
    {
        $result = $this->detector->detect();

        $this->assertTrue($result === null || is_array($result));
    }

    public function testDetectReturnsCorrectStructureWhenFound(): void
    {
        $result = $this->detector->detect();

        if ($result !== null) {
            $this->assertArrayHasKey('engine', $result);
            $this->assertArrayHasKey('host', $result);
            $this->assertArrayHasKey('port', $result);
            $this->assertContains($result['port'], [9200, 9300]);
        }

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param array $response
     * @param string|null $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('engineResponses')]
    public function testDetectEngineOnlyReturnsEnginesSetupInstallAccepts(array $response, ?string $expected): void
    {
        $method = new \ReflectionMethod($this->detector, 'detectEngine');

        $this->assertSame($expected, $method->invoke($this->detector, $response));
    }

    /**
     * @return array<string, array{array, string|null}>
     */
    public static function engineResponses(): array
    {
        return [
            'OpenSearch' => [['version' => ['number' => '3.4.0', 'distribution' => 'opensearch']], 'opensearch'],
            'Elasticsearch 8' => [['version' => ['number' => '8.11.1']], 'elasticsearch8'],
            'Elasticsearch 7 is not supported' => [['version' => ['number' => '7.17.9']], null],
            'Elasticsearch 6 is not supported' => [['version' => ['number' => '6.8.23']], null],
            'unknown distribution' => [['version' => ['number' => '1.0.0', 'distribution' => 'other']], null],
        ];
    }
}
