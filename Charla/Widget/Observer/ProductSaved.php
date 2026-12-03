<?php
namespace Charla\Widget\Observer;

use Charla\Widget\Model\Notifier;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ProductSaved implements ObserverInterface
{
    /** @var Notifier */
    private $notifier;

    public function __construct(Notifier $notifier)
    {
        $this->notifier = $notifier;
    }

    public function execute(Observer $observer)
    {
        $product = $observer->getEvent()->getProduct();
        if (!$product || !$this->notifier->isEnabled()) {
            return;
        }

        // The variants of a configurable product are not visible individually, Charla knows the parent product
        if ((int) $product->getVisibility() === Visibility::VISIBILITY_NOT_VISIBLE) {
            return;
        }

        // A disabled product must not stay in the chatbot knowledge
        $topic = (int) $product->getStatus() === Status::STATUS_ENABLED ? 'product.updated' : 'product.deleted';
        $this->notifier->notify($topic, (int) $product->getId());
    }
}
