<?php

declare(strict_types=1);

namespace MageSuite\InstantPurchase\Observer;

class AddExtendedOrderHistoryLayoutHandle implements \Magento\Framework\Event\ObserverInterface
{
    public function __construct(
        protected \MageSuite\InstantPurchase\Service\AddExtendedOrderHistoryLayoutHandle $addExtendedOrderHistoryLayoutHandle
    ) {
    }

    public function execute(\Magento\Framework\Event\Observer $observer): void
    {
        $this->addExtendedOrderHistoryLayoutHandle->execute($observer->getEvent()->getLayout()->getUpdate());
    }
}
