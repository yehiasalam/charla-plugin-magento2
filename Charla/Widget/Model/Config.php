<?php
namespace Charla\Widget\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Reads and writes the Charla settings stored in the Magento configuration.
 */
class Config
{
    const PROPERTY = 'charla/general/property';
    const CHARLA_URL = 'charla/general/charla_url';
    const WEBHOOK_URL = 'charla/webhook/url';
    const WEBHOOK_SECRET = 'charla/webhook/secret';
    const STORE_URL = 'charla/connect/store_url';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /** @var WriterInterface */
    private $writer;

    /** @var EncryptorInterface */
    private $encryptor;

    /** @var TypeListInterface */
    private $cacheTypeList;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        WriterInterface $writer,
        EncryptorInterface $encryptor,
        TypeListInterface $cacheTypeList
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->writer = $writer;
        $this->encryptor = $encryptor;
        $this->cacheTypeList = $cacheTypeList;
    }

    public function getCharlaUrl()
    {
        $url = (string) $this->scopeConfig->getValue(self::CHARLA_URL);
        return rtrim($url !== '' ? $url : 'https://app.charla.com', '/');
    }

    public function getPropertyId()
    {
        return (string) $this->scopeConfig->getValue(self::PROPERTY);
    }

    public function getWebhookUrl()
    {
        return (string) $this->scopeConfig->getValue(self::WEBHOOK_URL);
    }

    public function getWebhookSecret()
    {
        $secret = (string) $this->scopeConfig->getValue(self::WEBHOOK_SECRET);
        return $secret === '' ? '' : (string) $this->encryptor->decrypt($secret);
    }

    /** The base url the store was connected to Charla with, which is how Charla identifies it. */
    public function getStoreUrl()
    {
        return (string) $this->scopeConfig->getValue(self::STORE_URL);
    }

    public function saveStoreUrl($storeUrl)
    {
        $this->writer->save(self::STORE_URL, $storeUrl);
        $this->cacheTypeList->cleanType('config');
    }

    /**
     * Forgets the property and the product webhook, so the store is no longer connected.
     */
    public function clearSettings()
    {
        $this->saveSettings('', '', '');
    }

    /**
     * Stores the property id and the product webhook. An empty $webhookUrl turns the product events off.
     */
    public function saveSettings($propertyId, $webhookUrl, $webhookSecret)
    {
        $this->writer->save(self::PROPERTY, $propertyId);
        $this->writer->save(self::WEBHOOK_URL, $webhookUrl);
        $this->writer->save(
            self::WEBHOOK_SECRET,
            ($webhookUrl === '' || $webhookSecret === '') ? '' : $this->encryptor->encrypt($webhookSecret)
        );

        $this->cacheTypeList->cleanType('config');
        // The widget script, with the property id, is part of the cached pages
        $this->cacheTypeList->cleanType('full_page');
        $this->cacheTypeList->cleanType('block_html');
    }
}
