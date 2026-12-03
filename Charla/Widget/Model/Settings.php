<?php
namespace Charla\Widget\Model;

use Charla\Widget\Api\SettingsInterface;
use Magento\Framework\Exception\InputException;

class Settings implements SettingsInterface
{
    /** @var Config */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @inheritdoc
     */
    public function save($propertyId, $webhookUrl = '', $webhookSecret = '')
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $propertyId)) {
            throw new InputException(__('The Charla property id is not valid.'));
        }

        $webhookUrl = trim((string) $webhookUrl);
        if ($webhookUrl !== '' && !preg_match('#^https?://[^\s]+$#i', $webhookUrl)) {
            throw new InputException(__('The webhook url is not valid.'));
        }

        $this->config->saveSettings((string) $propertyId, $webhookUrl, (string) $webhookSecret);

        return true;
    }
}
