<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Store\Api\Data;

/**
 * Describe a store group and its root category and default store view.
 *
 * @api
 * @since 100.0.2
 */
interface GroupInterface extends \Magento\Framework\Api\ExtensibleDataInterface
{
    /**
     * Get the store group ID.
     *
     * @return int
     */
    public function getId();

    /**
     * Set the store group ID.
     *
     * @param int $id
     * @return $this
     */
    public function setId($id);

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
     * Get the root category ID.
     *
     * @return int
     */
    public function getRootCategoryId();

    /**
     * Set the root category ID.
     *
     * @param int $rootCategoryId
     * @return $this
     */
    public function setRootCategoryId($rootCategoryId);

    /**
     * Get the default store view ID.
     *
     * @return int
     */
    public function getDefaultStoreId();

    /**
     * Set the default store view ID.
     *
     * @param int $defaultStoreId
     * @return $this
     */
    public function setDefaultStoreId($defaultStoreId);

    /**
     * Get the store group name.
     *
     * @return string
     */
    public function getName();

    /**
     * Set the store group name.
     *
     * @param string $name
     * @return $this
     */
    public function setName($name);

    /**
     * Retrieves group code.
     *
     * Group code is a unique field.
     *
     * @return string
     * @since 100.2.0
     */
    public function getCode();

    /**
     * Sets group code.
     *
     * @param string $code
     * @return $this
     * @since 100.2.0
     */
    public function setCode($code);

    /**
     * Retrieve existing extension attributes object or create a new one.
     *
     * @return \Magento\Store\Api\Data\GroupExtensionInterface|null
     */
    public function getExtensionAttributes();

    /**
     * Set an extension attributes object.
     *
     * @param \Magento\Store\Api\Data\GroupExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(
        \Magento\Store\Api\Data\GroupExtensionInterface $extensionAttributes
    );
}
