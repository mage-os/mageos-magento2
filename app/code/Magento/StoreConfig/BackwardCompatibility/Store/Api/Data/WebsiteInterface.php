<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Store\Api\Data;

/**
 * Identify a website and its default store group.
 *
 * @api
 * @since 100.0.2
 */
interface WebsiteInterface extends \Magento\Framework\Api\ExtensibleDataInterface
{
    /**
     * contains code of admin website
     */
    public const ADMIN_CODE = 'admin';

    /**
     * Get the website ID.
     *
     * @return int
     */
    public function getId();

    /**
     * Set the website ID.
     *
     * @param int $id
     * @return $this
     */
    public function setId($id);

    /**
     * Get the website code.
     *
     * @return string
     */
    public function getCode();

    /**
     * Set the website code.
     *
     * @param string $code
     * @return $this
     */
    public function setCode($code);

    /**
     * Retrieve website name
     *
     * @return string
     */
    public function getName();

    /**
     * Set website name
     *
     * @param string $name
     * @return $this
     */
    public function setName($name);

    /**
     * Get the default store group ID.
     *
     * @return int
     */
    public function getDefaultGroupId();

    /**
     * Set the default store group ID.
     *
     * @param int $defaultGroupId
     * @return $this
     */
    public function setDefaultGroupId($defaultGroupId);

    /**
     * Retrieve existing extension attributes object or create a new one.
     *
     * @return \Magento\Store\Api\Data\WebsiteExtensionInterface|null
     */
    public function getExtensionAttributes();

    /**
     * Set an extension attributes object.
     *
     * @param \Magento\Store\Api\Data\WebsiteExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(
        \Magento\Store\Api\Data\WebsiteExtensionInterface $extensionAttributes
    );
}
