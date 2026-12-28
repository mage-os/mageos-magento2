<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\Framework\Config\Reader\Filesystem;
use Magento\TestFramework\Dependency\PhpRule;
use Magento\TestFramework\Dependency\RuleInterface;
use PHPUnit\Framework\TestCase;

/**
 * An availability check alone does not require the checked module.
 */
class ModuleGuardDependencyTest extends TestCase
{
    public function testAvailabilityCheck(): void
    {
        $rule = new PhpRule([], [], $this->createStub(Filesystem::class));
        $check = '<?php $this->_moduleManager->isOutputEnabled("Magento_Newsletter");';
        $dependencies = $rule->getDependencyInfo('Magento\Customer', 'php', __FILE__, $check);
        self::assertSame(RuleInterface::TYPE_SOFT, $dependencies[0]['type']);

        $check .= ' $this->loadModule("Magento_Newsletter");';
        $dependencies = $rule->getDependencyInfo('Magento\Customer', 'php', __FILE__, $check);
        self::assertSame(RuleInterface::TYPE_HARD, $dependencies[0]['type']);
    }
}
