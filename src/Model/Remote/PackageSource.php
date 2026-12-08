<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model\Remote;

use Magento\Framework\Exception\LocalizedException;
use MeetMage\UpgradeReadiness\Model\Config;
use MeetMage\UpgradeReadiness\Model\MetadataExpander;

/**
 * Published versions from Packagist and the Magento release list. Only package names are sent;
 * installed versions never leave the server.
 */
class PackageSource
{
    private const NAME_PATTERN = '#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#';
    private const MAGENTO_PACKAGE = 'magento/product-community-edition';

    /**
     * @var JsonClient
     */
    private JsonClient $client;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var MetadataExpander
     */
    private MetadataExpander $expander;

    /**
     * @param JsonClient $client
     * @param Config $config
     * @param MetadataExpander $expander
     */
    public function __construct(JsonClient $client, Config $config, MetadataExpander $expander)
    {
        $this->client = $client;
        $this->config = $config;
        $this->expander = $expander;
    }

    /**
     * Whether external lookups are switched on.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this->config->isExternalLookupAllowed();
    }

    /**
     * Stable published versions of a package, newest first; null when it isn't on Packagist or lookups are off.
     *
     * @param string $name
     * @return array<int,array{version: string, require: array<string,string>, type: string, abandoned: string}>|null
     * @throws LocalizedException When Packagist could not be reached
     */
    public function getVersions(string $name): ?array
    {
        $name = strtolower($name);
        if (!$this->isAvailable() || !preg_match(self::NAME_PATTERN, $name)) {
            return null;
        }
        $url = $this->config->getRepositoryUrl() . $name . '.json';
        $data = $this->client->get($url);
        if ($data === null) {
            if ($this->client->wasNotFound($url)) {
                return null;
            }
            throw new LocalizedException(__('Packagist could not be reached for %1. Try again later.', $name));
        }
        return $this->expander->expand($data, $name);
    }

    /**
     * Magento Open Source releases with their requirements, newest first.
     *
     * @return array<int,array{version: string, require: array<string,string>, type: string, abandoned: string}>
     * @throws LocalizedException When the list is unavailable
     */
    public function getMagentoReleases(): array
    {
        if (!$this->isAvailable()) {
            throw new LocalizedException(__(
                'Public lookups are switched off, so the Magento release list is unavailable. Turn on '
                . '"Look Up Public Package Data" in Stores > Configuration > MeetMage > Upgrade Readiness.'
            ));
        }
        $data = $this->client->get($this->config->getReleaseFeedUrl(), 86400);
        $releases = $data === null ? [] : $this->expander->expand($data, self::MAGENTO_PACKAGE);
        if (!$releases) {
            throw new LocalizedException(__('The Magento release list could not be read. Try again later.'));
        }
        return $releases;
    }

    /**
     * Forget cached responses.
     *
     * @return void
     */
    public function clean(): void
    {
        $this->client->clean();
    }
}
