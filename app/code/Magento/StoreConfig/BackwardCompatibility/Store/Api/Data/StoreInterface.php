<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Store\Api\Data;

/**
 * Identify a store view and the website and store group it belongs to.
 *
 * @api
 * @since 100.0.2
 */
interface StoreInterface extends \Magento\Framework\Api\ExtensibleDataInterface
{
    /**
     * Get the store view ID.
     *
     * @return int
     */
    public function getId();

    /**
     * Set the store view ID.
     *
     * @param int $id
     * @return $this
     */
    public function setId($id);

    /**
     * Get the store view code.
     *
     * @return string
     */
    public function getCode();

    /**
     * Set the store view code.
     *
     * @param string $code
     * @return $this
     */
    public function setCode($code);

    /**
     * Retrieve store name
     *
     * @return string
     */
    public function getName();

    /**
     * Set store name
     *
     * @param string $name
     * @return $this
     */
    public function setName($name);

    /**
     * Get the website ID.
     *
     * @return int
     */
    public function getWebsiteId();

    /**
     * Set the website ID.
     *
     * @param int $websiteId
     * @return $this
     */
    public function setWebsiteId($websiteId);

    /**
     * Get the store group ID.
     *
     * @return int
     */
    public function getStoreGroupId();

    /**
     * Set whether the store view is active.
     *
     * @param int $isActive
     * @return $this
     * @since 101.0.0
     */
    public function setIsActive($isActive);

    /**
     * Check whether the store view is active.
     *
     * @return int
     * @since 101.0.0
     */
    public function getIsActive();

    /**
     * Set the store group ID.
     *
     * @param int $storeGroupId
     * @return $this
     */
    public function setStoreGroupId($storeGroupId);

    /**
     * Retrieve existing extension attributes object or create a new one.
     *
     * @return \Magento\Store\Api\Data\StoreExtensionInterface|null
     */
    public function getExtensionAttributes();

    /**
     * Set an extension attributes object.
     *
     * @param \Magento\Store\Api\Data\StoreExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(
        \Magento\Store\Api\Data\StoreExtensionInterface $extensionAttributes
    );
}
