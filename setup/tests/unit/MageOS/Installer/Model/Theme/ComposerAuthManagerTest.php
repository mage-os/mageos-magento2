<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\MageOS\Installer\Model\Theme;

use MageOS\Installer\Model\Theme\ComposerAuthManager;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ComposerAuthManager
 */
class ComposerAuthManagerTest extends TestCase
{
    /** @var string */
    private string $baseDir;
    /** @var ComposerAuthManager */
    private ComposerAuthManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baseDir = sys_get_temp_dir() . '/mageos-installer-auth-' . bin2hex(random_bytes(4));
        mkdir($this->baseDir);
        $this->manager = new ComposerAuthManager();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->baseDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->baseDir);
        parent::tearDown();
    }

    public function testAddHyvaAuthUsesLiteralTokenAsUsernameAndLicenseKeyAsPassword(): void
    {
        $this->manager->addHyvaAuth($this->baseDir, 'license-key-123');

        $auth = json_decode(file_get_contents($this->baseDir . '/auth.json'), true);

        $this->assertSame(
            ['username' => 'token', 'password' => 'license-key-123'],
            $auth['http-basic']['hyva-themes.repo.packagist.com']
        );
    }

    public function testAddHyvaAuthKeepsOtherCredentials(): void
    {
        file_put_contents(
            $this->baseDir . '/auth.json',
            json_encode(['http-basic' => ['repo.example.com' => ['username' => 'a', 'password' => 'b']]])
        );

        $this->manager->addHyvaAuth($this->baseDir, 'license-key-123');

        $auth = json_decode(file_get_contents($this->baseDir . '/auth.json'), true);
        $this->assertSame('a', $auth['http-basic']['repo.example.com']['username']);
        $this->assertSame('token', $auth['http-basic']['hyva-themes.repo.packagist.com']['username']);
    }

    public function testAddHyvaAuthReplacesCredentialsFromAnEarlierRun(): void
    {
        file_put_contents(
            $this->baseDir . '/auth.json',
            json_encode(['http-basic' => ['hyva-themes.repo.packagist.com' => [
                'username' => 'my-project',
                'password' => 'old'
            ]]])
        );

        $this->manager->addHyvaAuth($this->baseDir, 'new');

        $auth = json_decode(file_get_contents($this->baseDir . '/auth.json'), true);
        $this->assertSame(
            ['username' => 'token', 'password' => 'new'],
            $auth['http-basic']['hyva-themes.repo.packagist.com']
        );
    }

    public function testAddHyvaRepositoryPutsTheProjectKeyInTheUrl(): void
    {
        file_put_contents($this->baseDir . '/composer.json', json_encode(['name' => 'test/project']));

        $this->manager->addHyvaRepository($this->baseDir, 'my-project');

        $composer = json_decode(file_get_contents($this->baseDir . '/composer.json'), true);
        $this->assertSame(
            ['type' => 'composer', 'url' => 'https://hyva-themes.repo.packagist.com/my-project/'],
            $composer['repositories']['private-packagist']
        );
    }
}
