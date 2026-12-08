<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed access to Stores > Configuration > MeetMage > Upgrade Readiness.
 */
class Config
{
    public const XML_PATH_LOOKUPS = 'meetmage_upgradereadiness/general/external_lookups';
    public const XML_PATH_FEED = 'meetmage_upgradereadiness/general/release_feed_url';
    public const XML_PATH_REPOSITORY = 'meetmage_upgradereadiness/general/repository_url';
    public const XML_PATH_IGNORED = 'meetmage_upgradereadiness/general/ignored';

    public const DEFAULT_FEED = 'https://mirror.mage-os.org/p2/magento/product-community-edition.json';
    public const DEFAULT_REPOSITORY = 'https://repo.packagist.org/p2/';

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Whether the module may read public Composer metadata.
     *
     * @return bool
     */
    public function isExternalLookupAllowed(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_LOOKUPS);
    }

    /**
     * Composer metadata that lists Magento Open Source releases and their requirements.
     *
     * @return string
     */
    public function getReleaseFeedUrl(): string
    {
        return $this->httpsOr((string) $this->scopeConfig->getValue(self::XML_PATH_FEED), self::DEFAULT_FEED);
    }

    /**
     * Base URL of a Composer v2 repository ("p2/" metadata), ending with a slash.
     *
     * @return string
     */
    public function getRepositoryUrl(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_REPOSITORY);
        return rtrim($this->httpsOr($value, self::DEFAULT_REPOSITORY), '/') . '/';
    }

    /**
     * Package or module names to leave out of the report (a trailing * matches a prefix).
     *
     * @return string[]
     */
    public function getIgnored(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_PATH_IGNORED);
        $lines = preg_split('/[\r\n,]+/', $raw) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));
    }

    /**
     * Use the configured URL when it is HTTPS, otherwise the default.
     *
     * @param string $value
     * @param string $default
     * @return string
     */
    private function httpsOr(string $value, string $default): string
    {
        $value = trim($value);
        return str_starts_with($value, 'https://') ? $value : $default;
    }
}
