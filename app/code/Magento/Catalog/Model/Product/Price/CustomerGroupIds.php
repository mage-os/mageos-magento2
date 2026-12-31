<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Price;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Finds the ID of a customer group by its code in any letter case
 *
 * The codes are compared here, so the result does not depend on the collation of the database. All groups are read with
 * one query, also when none of them has the code.
 */
class CustomerGroupIds implements ResetAfterRequestInterface
{
    /**
     * @var int[]|null
     */
    private ?array $idsByCode = null;

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Get the ID of the customer group, null if there is no such group
     *
     * @param string $code
     * @return int|null
     */
    public function getByCode(string $code): ?int
    {
        if ($this->idsByCode === null) {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from(
                    $this->resourceConnection->getTableName('customer_group'),
                    ['customer_group_id', 'customer_group_code']
                )->order('customer_group_id');
            $this->idsByCode = [];
            foreach ($connection->fetchPairs($select) as $id => $groupCode) {
                $this->idsByCode[mb_strtolower((string)$groupCode)] ??= (int)$id;
            }
        }

        return $this->idsByCode[mb_strtolower($code)] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->idsByCode = null;
    }
}
