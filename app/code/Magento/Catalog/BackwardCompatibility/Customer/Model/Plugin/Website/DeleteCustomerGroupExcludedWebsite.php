<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Model\Plugin\Website;

use Magento\Catalog\Model\Indexer\Product\Price\Processor;
use Magento\Customer\Model\ResourceModel\GroupExcludedWebsiteRepository;

/**
 * Delete excluded customer group website after deleting the website.
 */
class DeleteCustomerGroupExcludedWebsite extends DeleteGroupWebsiteExclusions
{
    /**
     * @param GroupExcludedWebsiteRepository $groupExcludedWebsiteRepository
     * @param Processor $priceIndexProcessor
     */
    public function __construct(
        GroupExcludedWebsiteRepository $groupExcludedWebsiteRepository,
        Processor $priceIndexProcessor
    ) {
        parent::__construct($groupExcludedWebsiteRepository);
        $this->priceIndexProcessor = $priceIndexProcessor;
    }
}
