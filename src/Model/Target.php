<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * The Magento and PHP version you plan to move to, with the exact package versions that Magento release ships.
 */
class Target
{
    /**
     * @var string
     */
    private string $magento;

    /**
     * @var string
     */
    private string $php;

    /**
     * @var array<string,string>
     */
    private array $packages;

    /**
     * @var string[]
     */
    private array $phpVersions;

    /**
     * @param string $magento Target Magento Open Source version, e.g. "2.4.9-p1"
     * @param string $php Target PHP minor version, e.g. "8.4"
     * @param array<string,string> $packages Package name => version or constraint required by that release
     * @param string[] $phpVersions PHP minor versions the release supports
     */
    public function __construct(string $magento, string $php, array $packages, array $phpVersions = [])
    {
        $this->magento = $magento;
        $this->php = $php;
        $this->packages = array_change_key_case($packages, CASE_LOWER);
        $this->packages['magento/product-community-edition'] = $magento;
        unset($this->packages['php']);
        $this->phpVersions = $phpVersions;
    }

    /**
     * Target Magento version.
     *
     * @return string
     */
    public function getMagento(): string
    {
        return $this->magento;
    }

    /**
     * Target PHP minor version.
     *
     * @return string
     */
    public function getPhp(): string
    {
        return $this->php;
    }

    /**
     * PHP minor versions the target Magento release supports.
     *
     * @return string[]
     */
    public function getPhpVersions(): array
    {
        return $this->phpVersions;
    }

    /**
     * Version (or constraint) of a package in the target release, or null when the release doesn't ship it.
     *
     * @param string $name
     * @return string|null
     */
    public function getPackageVersion(string $name): ?string
    {
        return $this->packages[strtolower($name)] ?? null;
    }

    /**
     * Whether the target release ships (and so upgrades) this package itself.
     *
     * @param string $name
     * @return bool
     */
    public function ships(string $name): bool
    {
        return isset($this->packages[strtolower($name)]);
    }
}
