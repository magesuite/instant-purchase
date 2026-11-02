<?php

declare(strict_types=1);

namespace MageSuite\InstantPurchase\Service;

class AddExtendedOrderHistoryLayoutHandle
{
    public const ORDER_HISTORY_LAYOUT_HANDLE = 'sales_order_history';
    public const EXTENDED_ORDER_HISTORY_LAYOUT_HANDLE = 'instant_purchase_sales_order_history';

    public function __construct(
        protected \MageSuite\InstantPurchase\Helper\Configuration\OrderHistory $orderHistoryConfiguration
    ) {
    }

    public function execute(\Magento\Framework\View\Layout\ProcessorInterface $layoutUpdate): void
    {
        if (!in_array(self::ORDER_HISTORY_LAYOUT_HANDLE, $layoutUpdate->getHandles(), true)) {
            return;
        }

        if (!$this->orderHistoryConfiguration->isEnabled()) {
            return;
        }

        $layoutUpdate->addHandle(self::EXTENDED_ORDER_HISTORY_LAYOUT_HANDLE);
    }
}
