<?php
namespace Charla\Widget\Model;

use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Tells Charla about product changes, so its chatbot knowledge stays up to date. Never throws: a failing
 * call must not get in the way of saving a product.
 */
class Notifier
{
    /** Seconds a product save waits for Charla at most */
    const TIMEOUT = 3;

    /** @var Config */
    private $config;

    /** @var Json */
    private $json;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, Json $json, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->json = $json;
        $this->logger = $logger;
    }

    public function isEnabled()
    {
        return $this->config->getWebhookUrl() !== '' && $this->config->getWebhookSecret() !== '';
    }

    /**
     * @param string $topic product.updated or product.deleted
     * @param int $productId
     */
    public function notify($topic, $productId)
    {
        $url = $this->config->getWebhookUrl();
        $secret = $this->config->getWebhookSecret();
        if ($url === '' || $secret === '' || (int) $productId <= 0) {
            return;
        }

        try {
            $body = $this->json->serialize([
                'topic' => $topic,
                'store' => $this->config->getStoreUrl(),
                'product_id' => (int) $productId,
                'sent_at' => time(),
            ]);

            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-Charla-Signature: ' . base64_encode(hash_hmac('sha256', $body, $secret, true)),
                ],
            ]);
            curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);

            if ($status < 200 || $status >= 300) {
                $this->logger->warning('Charla: the product event ' . $topic . ' for product ' . $productId . ' was answered with HTTP ' . $status);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Charla: could not send the product event ' . $topic . ': ' . $e->getMessage());
        }
    }
}
