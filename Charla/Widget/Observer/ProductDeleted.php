<?php
namespace Charla\Widget\Observer;

use Charla\Widget\Model\Notifier;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ProductDeleted implements ObserverInterface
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

        $this->notifier->notify('product.deleted', (int) $product->getId());
    }
}
