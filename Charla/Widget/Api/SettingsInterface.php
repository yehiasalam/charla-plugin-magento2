<?php
namespace Charla\Widget\Api;

/**
 * Lets Charla, authenticated as the integration created by "Connect with Charla", configure the module.
 */
interface SettingsInterface
{
    /**
     * Saves the Charla property id and the product webhook. An empty webhook url turns the product events off.
     *
     * @param string $propertyId Public id of the Charla property
     * @param string $webhookUrl Url the product events are sent to
     * @param string $webhookSecret Secret the product events are signed with
     * @return bool
     * @throws \Magento\Framework\Exception\InputException
     */
    public function save($propertyId, $webhookUrl = '', $webhookSecret = '');
}
