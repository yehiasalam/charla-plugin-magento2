<?php
namespace Charla\Widget\Controller\Adminhtml\Connect;

use Charla\Widget\Model\Connector;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Disconnect extends Action implements HttpPostActionInterface
{
    const ADMIN_RESOURCE = 'Charla_Widget::widget_settings';

    /** @var Connector */
    private $connector;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Context $context, Connector $connector, LoggerInterface $logger)
    {
        parent::__construct($context);
        $this->connector = $connector;
        $this->logger = $logger;
    }

    public function execute()
    {
        try {
            $this->connector->disconnect();
            $this->messageManager->addSuccessMessage(__('This store was disconnected from Charla.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage(__('Could not disconnect from Charla: %1', $e->getMessage()));
        } catch (\Throwable $e) {
            $this->logger->critical('Charla: disconnecting the store failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('Could not disconnect from Charla. Please try again, the details are in the Magento log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('adminhtml/system_config/edit', ['section' => 'charla']);
    }
}
