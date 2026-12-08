<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model\Remote;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Small cached JSON client for the public data sources (Packagist and the Magento release feed).
 * Failures are logged and return null, so a network problem never breaks the admin page.
 */
class JsonClient
{
    private const CACHE_PREFIX = 'meetmage_ur_';
    private const CACHE_TAG = 'MEETMAGE_UR';
    private const TIMEOUT = 15;
    private const NOT_FOUND = '__404__';

    /**
     * @var array<string,bool>
     */
    private array $notFound = [];

    /**
     * @var CurlFactory
     */
    private CurlFactory $curlFactory;

    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param CurlFactory $curlFactory
     * @param CacheInterface $cache
     * @param Json $json
     * @param LoggerInterface $logger
     */
    public function __construct(CurlFactory $curlFactory, CacheInterface $cache, Json $json, LoggerInterface $logger)
    {
        $this->curlFactory = $curlFactory;
        $this->cache = $cache;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * GET a JSON document (cached).
     *
     * @param string $url
     * @param int $ttl Cache lifetime in seconds
     * @return array<mixed>|null
     */
    public function get(string $url, int $ttl = 43200): ?array
    {
        return $this->request($url, $ttl);
    }

    /**
     * Whether the last request for this URL answered 404 (the package is not in that repository).
     *
     * @param string $url
     * @return bool
     */
    public function wasNotFound(string $url): bool
    {
        return isset($this->notFound[$url]);
    }

    /**
     * Remove cached responses so the next check fetches fresh data.
     *
     * @return void
     */
    public function clean(): void
    {
        $this->cache->clean([self::CACHE_TAG]);
    }

    /**
     * Perform the request.
     *
     * @param string $url
     * @param int $ttl
     * @return array<mixed>|null
     */
    private function request(string $url, int $ttl): ?array
    {
        $key = self::CACHE_PREFIX . hash('sha256', $url);
        $cached = $this->cache->load($key);
        if ($cached === self::NOT_FOUND) {
            $this->notFound[$url] = true;
            return null;
        }
        if (is_string($cached) && $cached !== '') {
            $data = $this->decode($cached);
            if ($data !== null) {
                return $data;
            }
        }

        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(self::TIMEOUT);
            $curl->setOptions([CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3]);
            $curl->addHeader('Accept', 'application/json');
            $curl->addHeader('User-Agent', 'MeetMage-UpgradeReadiness/1.0 (+https://meetshekhat.com)');
            $curl->get($url);
            $status = $curl->getStatus();
            $response = $curl->getBody();
        } catch (\Exception $e) {
            $this->logger->warning('[UpgradeReadiness] Request failed: ' . $url . ' ' . $e->getMessage());
            return null;
        }

        if ($status === 404) {
            // Expected for private and Marketplace packages: remember it, no log entry.
            $this->notFound[$url] = true;
            $this->cache->save(self::NOT_FOUND, $key, [self::CACHE_TAG], $ttl);
            return null;
        }
        if ($status < 200 || $status >= 300) {
            $this->logger->warning(sprintf('[UpgradeReadiness] %s returned HTTP %d', $url, $status));
            return null;
        }
        $data = $this->decode($response);
        if ($data === null) {
            $this->logger->warning('[UpgradeReadiness] Invalid JSON from ' . $url);
            return null;
        }
        $this->cache->save($response, $key, [self::CACHE_TAG], $ttl);
        return $data;
    }

    /**
     * Decode JSON safely.
     *
     * @param string $raw
     * @return array<mixed>|null
     */
    private function decode(string $raw): ?array
    {
        try {
            $data = $this->json->unserialize($raw);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
        return is_array($data) ? $data : null;
    }
}
