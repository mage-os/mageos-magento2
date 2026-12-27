<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Backend\Block\System\Store\Delete;

use Magento\Backup\Helper\Data as BackupHelper;
use Magento\Framework\App\ObjectManager;

/**
 * Store deletion form with backup options
 */
class Form extends StoreForm
{
    /**
     * @var BackupHelper
     */
    private $backup;

    /**
     * @inheritDoc
     */
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Data\FormFactory $formFactory,
        array $data = [],
        ?BackupHelper $backup = null
    ) {
        parent::__construct($context, $registry, $formFactory, $data);
        $this->backup = $backup ?? ObjectManager::getInstance()->get(BackupHelper::class);
    }

    /**
     * @inheritDoc
     */
    protected function isBackupEnabled(): bool
    {
        return $this->backup->isEnabled();
    }
}
