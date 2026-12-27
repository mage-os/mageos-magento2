<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Model\Plugin\Website;

use Magento\Customer\Model\ResourceModel\GroupExcludedWebsiteRepository;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Website;

/**
 * Delete excluded customer group website after deleting the website.
 */
class DeleteGroupWebsiteExclusions
{
    /**
     * @var GroupExcludedWebsiteRepository
     */
    private $groupExcludedWebsiteRepository;

    /**
     * @var \Magento\Framework\Indexer\AbstractProcessor|null
     */
    protected ?\Magento\Framework\Indexer\AbstractProcessor $priceIndexProcessor = null;

    /**
     * @param GroupExcludedWebsiteRepository $groupExcludedWebsiteRepository
     */
    public function __construct(
        GroupExcludedWebsiteRepository $groupExcludedWebsiteRepository
    ) {
        $this->groupExcludedWebsiteRepository = $groupExcludedWebsiteRepository;
    }

    /**
     * Delete excluded customer group website after deleting this website.
     *
     * @param Website $subject
     * @param Website $result
     * @return Website
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @throws LocalizedException
     */
    public function afterDelete(
        Website $subject,
        Website $result
    ): Website {
        $websiteId = (int)$result->getId();
        if (!empty($websiteId)) {
            $deletedRecords = $this->groupExcludedWebsiteRepository->deleteByWebsite($websiteId);
            if ($deletedRecords) {
                // invalidate product price index if website was deleted from customer group exclusion
                $this->priceIndexProcessor?->getIndexer()->invalidate();
            }
        }

        return $result;
    }
}
