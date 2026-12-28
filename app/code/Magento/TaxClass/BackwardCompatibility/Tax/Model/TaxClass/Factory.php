<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */

/**
 * Tax Class factory
 */
namespace Magento\Tax\Model\TaxClass;

use Magento\TaxClass\Model\TypePool;

class Factory
{
    /**
     * @var \Magento\Framework\ObjectManagerInterface
     */
    protected $_objectManager;

    /**
     * Type to class map
     *
     * @var array
     */
    protected $_types = [];

    /**
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param TypePool|null $typePool
     */
    public function __construct(
        \Magento\Framework\ObjectManagerInterface $objectManager,
        ?TypePool $typePool = null
    ) {
        $this->_objectManager = $objectManager;
        $typePool ??= $objectManager->get(TypePool::class);
        $this->_types += $typePool->getTypes();
    }

    /**
     * Create new config object
     *
     * @param \Magento\Tax\Model\ClassModel $taxClass
     * @return \Magento\Tax\Model\TaxClass\Type\TypeInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function create(\Magento\Tax\Model\ClassModel $taxClass)
    {
        $taxClassType = $taxClass->getClassType();
        if (!array_key_exists($taxClassType, $this->_types)) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __('Invalid type of tax class "%1"', $taxClassType)
            );
        }
        return $this->_objectManager->create(
            $this->_types[$taxClassType],
            ['data' => ['id' => $taxClass->getId()]]
        );
    }
}
