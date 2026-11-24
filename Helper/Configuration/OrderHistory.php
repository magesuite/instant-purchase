<?php

declare(strict_types=1);

namespace MageSuite\InstantPurchase\Helper\Configuration;

class OrderHistory
{
    public const XML_PATH_ORDER_HISTORY_ENABLED = 'magesuite_instant_purchase/order_history/enabled';

    public function __construct(
        protected \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ORDER_HISTORY_ENABLED, \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
    }
}
