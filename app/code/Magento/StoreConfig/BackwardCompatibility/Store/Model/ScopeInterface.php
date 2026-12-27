<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Store\Model;

/**
 * @api
 * @since 100.0.2
 */
interface ScopeInterface
{
    /**#@+
     * Scope types
     */
    public const SCOPE_STORES = \Magento\Framework\App\Config::SCOPE_STORES;
    public const SCOPE_GROUPS   = 'groups';
    public const SCOPE_WEBSITES = \Magento\Framework\App\Config::SCOPE_WEBSITES;

    public const SCOPE_STORE = \Magento\Framework\App\Config::SCOPE_STORE;
    public const SCOPE_GROUP   = 'group';
    public const SCOPE_WEBSITE = \Magento\Framework\App\Config::SCOPE_WEBSITE;
    /**#@-*/
}
