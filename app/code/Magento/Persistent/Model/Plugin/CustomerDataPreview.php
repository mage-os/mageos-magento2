<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Persistent\Model\Plugin;

use Magento\Customer\ViewModel\CustomerDataPreview as Subject;
use Magento\Persistent\Helper\Session as PersistentSession;

/**
 * Keeps the guest greeting off pages for visitors recognised by their persistent cookie
 *
 * They are not logged in, but Magento_Persistent/js/view/additional-welcome greets them by name, so a guest
 * message at first paint would only be replaced. Their pages are cached separately (PersistentCustomerContext).
 */
class CustomerDataPreview
{
    /**
     * @param PersistentSession $persistentSession
     */
    public function __construct(
        private readonly PersistentSession $persistentSession
    ) {
    }

    /**
     * A remembered visitor is greeted by name, not as a guest
     *
     * @param Subject $subject
     * @param bool $result
     * @return bool
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterShowsGuestGreeting(Subject $subject, bool $result): bool
    {
        return $result && !$this->persistentSession->isPersistent();
    }
}
