<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Mview\TriggerCleaner;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Framework\Mview\ViewInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * setup:upgrade compares the stored triggers with the expected ones and builds again only those that differ.
 *
 * @magentoDbIsolation disabled
 */
class UnchangedTriggersTest extends TestCase
{
    private const VIEW_ID = 'catalog_product_price';
    private const TABLE = 'catalog_product_entity';

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }

    public function testOnlyAChangedTriggerIsBuiltAgain(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $view = $objectManager->create(ViewInterface::class)->load(self::VIEW_ID);
        $wasEnabled = $view->getState()->getMode() === StateInterface::MODE_ENABLED;
        $view->subscribe();
        $cleaner = $objectManager->create(TriggerCleaner::class);
        try {
            $cleaner->removeTriggers();
            $before = $this->triggerIds();
            $this->assertNotEmpty($before);

            $cleaner->removeTriggers();
            $this->assertSame($before, $this->triggerIds());

            $changed = array_key_first($before);
            $this->connection->query(sprintf(
                "COMMENT ON FUNCTION %s() IS 'an older text'",
                $this->connection->quoteIdentifier('fn_' . $changed)
            ));
            $cleaner->removeTriggers();
            $after = $this->triggerIds();
            $this->assertSame([$changed], array_keys(array_diff_assoc($after, $before)));
            $this->assertSame(array_keys($before), array_keys($after));
        } finally {
            $wasEnabled ? $cleaner->removeTriggers() : $view->unsubscribe();
        }
    }

    /**
     * A trigger that was dropped and created again has another oid
     */
    private function triggerIds(): array
    {
        return $this->connection->fetchPairs(
            'SELECT t.tgname, t.oid FROM pg_trigger t JOIN pg_proc p ON p.oid = t.tgfoid'
            . " WHERE NOT t.tgisinternal AND t.tgrelid = '" . self::TABLE . "'::regclass AND p.proname = 'fn_' || t.tgname"
            . ' ORDER BY t.tgname'
        );
    }
}
