<?php
namespace Charla\Widget\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Integration\Api\AuthorizationServiceInterface;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Api\OauthServiceInterface;
use Magento\Integration\Model\Integration;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;

/**
 * "Connect with Charla": creates (or reuses) an integration with the access Charla needs, and hands its OAuth 1.0a
 * credentials to Charla over a server to server call. Charla verifies them against this store, then answers with the
 * url the merchant continues to in order to sign in or sign up. Charla afterwards gives the module the property id
 * and the product webhook through the REST endpoint of Charla\Widget\Api\SettingsInterface.
 */
class Connector
{
    const INTEGRATION_NAME = 'Charla';

    /** Access the integration is granted: the catalog, orders (with shipments), store configuration and this module's settings */
    private static $resources = [
        'Magento_Catalog::catalog',
        'Magento_Catalog::catalog_inventory',
        'Magento_Catalog::products',
        'Magento_Catalog::categories',
        'Magento_Backend::stores',
        'Magento_Backend::stores_settings',
        'Magento_Backend::store',
        'Magento_Backend::stores_attributes',
        'Magento_Catalog::attributes_attributes',
        'Magento_Sales::sales',
        'Magento_Sales::sales_operation',
        'Magento_Sales::sales_order',
        'Magento_Sales::actions',
        'Magento_Sales::actions_view',
        'Magento_Sales::shipment',
        'Charla_Widget::api',
    ];

    /** @var IntegrationServiceInterface */
    private $integrationService;

    /** @var OauthServiceInterface */
    private $oauthService;

    /** @var AuthorizationServiceInterface */
    private $authorizationService;

    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /** @var Config */
    private $config;

    /** @var Json */
    private $json;

    public function __construct(
        IntegrationServiceInterface $integrationService,
        OauthServiceInterface $oauthService,
        AuthorizationServiceInterface $authorizationService,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig,
        Config $config,
        Json $json
    ) {
        $this->integrationService = $integrationService;
        $this->oauthService = $oauthService;
        $this->authorizationService = $authorizationService;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->config = $config;
        $this->json = $json;
    }

    /**
     * @return string The Charla url to send the merchant's browser to
     * @throws LocalizedException
     */
    public function connect()
    {
        $integration = $this->getActiveIntegration();
        $consumerId = $integration->getConsumerId();

        // Only creates the tokens the first time, so reconnecting does not invalidate what Charla already holds
        $this->oauthService->createAccessToken($consumerId, false);
        $token = $this->oauthService->getAccessToken($consumerId);
        $consumer = $this->oauthService->loadConsumer($consumerId);
        if (!$token || !$consumer || !$consumer->getId()) {
            throw new LocalizedException(__('The Charla integration credentials could not be created.'));
        }

        $storeUrl = $this->getStoreUrl();
        $this->config->saveStoreUrl($storeUrl);

        $response = $this->post($this->config->getCharlaUrl() . '/externaladobemagento/authcallback', $this->json->serialize([
            'store_base_url' => $storeUrl,
            'consumer_key' => $consumer->getKey(),
            'consumer_secret' => $consumer->getSecret(),
            'access_token' => $token->getToken(),
            'access_token_secret' => $token->getSecret(),
            'store_name' => $this->getStoreName(),
            'owner_email' => (string) $this->scopeConfig->getValue('trans_email/ident_general/email'),
            'owner_name' => (string) $this->scopeConfig->getValue('trans_email/ident_general/name'),
        ]));

        if (empty($response['redirect_url'])) {
            throw new LocalizedException(__('Charla did not answer with a page to continue to.'));
        }

        return $response['redirect_url'];
    }

    /**
     * Disconnects the store from its Charla property. Charla unlinks the store and clears the webhook on this side
     * through the REST endpoint; the settings are cleared here as well, so it holds even if that call did not make it.
     *
     * @return string The Charla url to send the merchant's browser to
     * @throws LocalizedException
     */
    public function disconnect()
    {
        $integration = $this->integrationService->findByName(self::INTEGRATION_NAME);
        $token = $integration->getId() ? $this->oauthService->getAccessToken($integration->getConsumerId()) : null;
        if (!$token) {
            throw new LocalizedException(__('The Charla integration credentials could not be found.'));
        }

        $storeUrl = $this->config->getStoreUrl() ?: $this->getStoreUrl();
        $body = $this->json->serialize(['store' => $storeUrl, 'sent_at' => time()]);
        $signature = base64_encode(hash_hmac('sha256', $body, $token->getSecret(), true));

        // 404: Charla no longer has this store linked, so there is only the local state left to clear
        $this->post($this->config->getCharlaUrl() . '/externaladobemagento/disconnect', $body, ['X-Charla-Signature: ' . $signature], [404]);
        $this->config->clearSettings();

        return $this->config->getCharlaUrl() . '/settings/integrations';
    }

    /**
     * @return Integration
     * @throws LocalizedException
     */
    private function getActiveIntegration()
    {
        $integration = $this->integrationService->findByName(self::INTEGRATION_NAME);
        if (!$integration->getId()) {
            $integration = $this->integrationService->create([
                'name' => self::INTEGRATION_NAME,
                'status' => Integration::STATUS_INACTIVE,
                'setup_type' => Integration::TYPE_MANUAL,
            ]);
        }

        // Granted every time, so a newer version of the module can ask for more access
        $this->authorizationService->grantPermissions($integration->getId(), self::$resources);

        if ((int) $integration->getStatus() !== Integration::STATUS_ACTIVE) {
            $integration->setStatus(Integration::STATUS_ACTIVE);
            $this->integrationService->update($integration->getData());
        }

        return $integration;
    }

    private function getStoreUrl()
    {
        $store = $this->storeManager->getDefaultStoreView() ?: $this->storeManager->getStore();
        return rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true), '/');
    }

    private function getStoreName()
    {
        $name = (string) $this->scopeConfig->getValue('general/store_information/name');
        if ($name === '') {
            $store = $this->storeManager->getDefaultStoreView() ?: $this->storeManager->getStore();
            $name = (string) $store->getName();
        }
        return $name;
    }

    /**
     * @param string $url
     * @param string $body JSON
     * @param array $headers Extra request headers
     * @param int[] $tolerated Statuses that are not an error for the caller
     * @return array
     * @throws LocalizedException
     */
    private function post($url, $body, array $headers = [], array $tolerated = [])
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            // Charla calls back into this store (to verify the credentials, or to clear the webhook) before it answers
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($body === false) {
            throw new LocalizedException(__('Charla could not be reached: %1', $error));
        }

        try {
            $decoded = $this->json->unserialize($body);
        } catch (\Exception $e) {
            $decoded = [];
        }

        if (($status < 200 || $status >= 300) && !in_array($status, $tolerated, true)) {
            $message = is_array($decoded) && !empty($decoded['error']) ? $decoded['error'] : __('Charla answered with HTTP %1.', $status);
            throw new LocalizedException(__($message));
        }

        return is_array($decoded) ? $decoded : [];
    }
}
