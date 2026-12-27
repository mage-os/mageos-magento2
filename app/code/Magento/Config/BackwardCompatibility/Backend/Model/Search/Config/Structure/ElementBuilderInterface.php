<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Search\Config\Structure;

use Magento\Config\Model\Config\StructureElementInterface;

/**
 * Build the URL parameters for a matching configuration element.
 *
 * @api
 */
interface ElementBuilderInterface
{
    /**
     * Get the URL parameters for the configuration element.
     *
     * @param StructureElementInterface $structureElement
     * @return array
     */
    public function build(StructureElementInterface $structureElement);
}
