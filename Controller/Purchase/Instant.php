<?php

declare(strict_types=1);

namespace MageSuite\InstantPurchase\Controller\Purchase;

class Instant extends \Magento\Framework\App\Action\Action implements \Magento\Framework\App\Action\HttpPostActionInterface
{
    public function __construct(
        \Magento\Framework\App\Action\Context $context,
        protected \Magento\Customer\Model\Session $customerSession,
        protected \Magento\Quote\Model\QuoteRepository $quoteRepository,
        protected \Magento\Sales\Api\OrderRepositoryInterface $orderRepository,
        protected \Magento\InstantPurchase\Model\QuoteManagement\Purchase $purchase,
        protected \MageSuite\InstantPurchase\Model\ResourceModel\QuoteCleaner $quoteCleaner,
        protected \Psr\Log\LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $quoteId = (int)$this->getRequest()->getParam('quote_id');

        try {
            $customerId = $this->getLoggedInCustomerId();
            $quote = $this->getCustomerQuote($quoteId, $customerId);
            $orderId = $this->purchase->purchase($quote);
            $this->quoteCleaner->cleanLeftoverInstantPurchaseQuotes($customerId);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            $this->logger->error(sprintf('Error when trying to buy using instant purchase %s', $e->getMessage()));

            return $this->createResponse($this->createGenericErrorMessage(), true);
        } catch (\Exception $e) {
            $this->logger->error(sprintf('Error when trying to buy using instant purchase %s', $e->getMessage()));
            $message = $e instanceof \Magento\Framework\Exception\LocalizedException ? $e->getMessage() : $this->createGenericErrorMessage();

            return $this->createResponse($message, true);
        }

        $order = $this->orderRepository->get($orderId);
        $message = __('Your order number is: %1.', $order->getIncrementId());

        return $this->createResponse((string)$message);
    }

    protected function getLoggedInCustomerId(): int
    {
        $customerId = (int)$this->customerSession->getCustomerId();

        if (!$this->customerSession->isLoggedIn() || $customerId <= 0) {
            throw new \Magento\Framework\Exception\LocalizedException(__('Provided quote does not exist.'));
        }

        return $customerId;
    }

    protected function getCustomerQuote(int $quoteId, int $customerId): \Magento\Quote\Model\Quote
    {
        $quote = $this->quoteRepository->get($quoteId);

        if ((int)$quote->getCustomerId() !== $customerId) {
            $this->logger->error(sprintf('Instant purchase: customer %d tried to buy quote %d of a different customer', $customerId, $quoteId));

            throw new \Magento\Framework\Exception\LocalizedException(__('Provided quote does not exist.'));
        }

        return $quote;
    }

    protected function createGenericErrorMessage(): string
    {
        return (string)__('Something went wrong while processing your order. Please try again later.');
    }

    protected function createResponse(string $message, bool $isError = false): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_JSON);
        $result->setData(['response' => $message, 'error' => $isError]);

        return $result;
    }
}
