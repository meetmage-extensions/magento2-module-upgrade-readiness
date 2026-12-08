<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use MeetMage\UpgradeReadiness\Model\Remote\PackageSource;

/**
 * Runs the readiness check and keeps the latest report per target in the cache.
 */
class Scanner
{
    private const CACHE_PREFIX = 'meetmage_ur_report_';
    private const CACHE_TAG = 'MEETMAGE_UR_REPORT';
    private const CACHE_TTL = 604800;

    /**
     * @var PackageSource
     */
    private PackageSource $source;

    /**
     * @var TargetResolver
     */
    private TargetResolver $targets;

    /**
     * @var Analyzer
     */
    private Analyzer $analyzer;

    /**
     * @var InstalledPackages
     */
    private InstalledPackages $installed;

    /**
     * @var LocalModules
     */
    private LocalModules $localModules;

    /**
     * @var ProductMetadataInterface
     */
    private ProductMetadataInterface $productMetadata;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @var DateTime
     */
    private DateTime $dateTime;

    /**
     * @param PackageSource $source
     * @param TargetResolver $targets
     * @param Analyzer $analyzer
     * @param InstalledPackages $installed
     * @param LocalModules $localModules
     * @param ProductMetadataInterface $productMetadata
     * @param Config $config
     * @param CacheInterface $cache
     * @param Json $json
     * @param DateTime $dateTime
     */
    public function __construct(
        PackageSource $source,
        TargetResolver $targets,
        Analyzer $analyzer,
        InstalledPackages $installed,
        LocalModules $localModules,
        ProductMetadataInterface $productMetadata,
        Config $config,
        CacheInterface $cache,
        Json $json,
        DateTime $dateTime
    ) {
        $this->source = $source;
        $this->targets = $targets;
        $this->analyzer = $analyzer;
        $this->installed = $installed;
        $this->localModules = $localModules;
        $this->productMetadata = $productMetadata;
        $this->config = $config;
        $this->cache = $cache;
        $this->json = $json;
        $this->dateTime = $dateTime;
    }

    /**
     * Installed Magento version.
     *
     * @return string
     */
    public function getCurrentVersion(): string
    {
        return (string) $this->productMetadata->getVersion();
    }

    /**
     * Magento edition (Community, Enterprise or B2B).
     *
     * @return string
     */
    public function getEdition(): string
    {
        return (string) $this->productMetadata->getEdition();
    }

    /**
     * Possible targets: Magento version => supported PHP versions, newest first.
     *
     * @return array<string,string[]>
     * @throws LocalizedException
     */
    public function getTargetOptions(): array
    {
        return $this->targets->getOptions($this->source->getMagentoReleases(), $this->getCurrentVersion());
    }

    /**
     * Resolve a target, falling back to the newest release and its newest PHP version.
     *
     * @param string $magento
     * @param string $php
     * @return Target
     * @throws LocalizedException
     */
    public function resolveTarget(string $magento = '', string $php = ''): Target
    {
        $releases = $this->source->getMagentoReleases();
        if ($magento === '') {
            $magento = (string) array_key_first($this->targets->getOptions($releases, $this->getCurrentVersion()));
        }
        $target = $this->targets->build($releases, $magento, $php);
        if ($target === null) {
            throw new LocalizedException(__('Magento %1 is not in the release list.', $magento));
        }
        return $target;
    }

    /**
     * Run the check now and cache the report.
     *
     * @param string $magento Target Magento version (empty for the newest)
     * @param string $php Target PHP minor version (empty for the newest the target supports)
     * @param bool $fresh Fetch fresh Packagist data instead of the 12-hour cache
     * @return Report
     * @throws LocalizedException
     */
    public function scan(string $magento = '', string $php = '', bool $fresh = false): Report
    {
        if ($fresh) {
            $this->source->clean();
        }
        $target = $this->resolveTarget($magento, $php);
        $report = $this->analyzer->analyse(
            $this->installed->getPackages(),
            $this->localModules->getModules(),
            $target,
            fn (string $name): ?array => $this->source->getVersions($name),
            $this->config->getIgnored(),
            [
                'current_magento' => $this->getCurrentVersion(),
                'edition' => $this->getEdition(),
                'current_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
                'generated_at' => $this->dateTime->gmtDate(),
                'lookups' => $this->source->isAvailable() ? '1' : '0',
            ]
        );
        $this->cache->save(
            $this->json->serialize($report->toArray()),
            $this->cacheKey($target->getMagento(), $target->getPhp()),
            [self::CACHE_TAG],
            self::CACHE_TTL
        );
        return $report;
    }

    /**
     * The last report for a target, if one was run.
     *
     * @param string $magento
     * @param string $php
     * @return Report|null
     */
    public function getCached(string $magento, string $php): ?Report
    {
        $raw = $this->cache->load($this->cacheKey($magento, $php));
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        try {
            $data = $this->json->unserialize($raw);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
        if (!is_array($data) || !is_array($data['meta'] ?? null) || !is_array($data['results'] ?? null)) {
            return null;
        }
        $results = [];
        foreach ($data['results'] as $row) {
            if (is_array($row)) {
                $results[] = new PackageResult($row);
            }
        }
        return new Report(array_map('strval', $data['meta']), $results);
    }

    /**
     * Cache key for a target.
     *
     * @param string $magento
     * @param string $php
     * @return string
     */
    private function cacheKey(string $magento, string $php): string
    {
        return self::CACHE_PREFIX . hash('sha256', $magento . '|' . $php);
    }
}
