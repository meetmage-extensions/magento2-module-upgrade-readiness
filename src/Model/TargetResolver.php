<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Works out which Magento versions you can upgrade to, which PHP versions each supports,
 * and the exact package versions each release ships.
 */
class TargetResolver
{
    private const PHP_MINORS = ['7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];

    /**
     * @var VersionMatcher
     */
    private VersionMatcher $versions;

    /**
     * @param VersionMatcher $versions
     */
    public function __construct(VersionMatcher $versions)
    {
        $this->versions = $versions;
    }

    /**
     * Upgrade targets: the newest patch of the current release line and of every newer line, newest first.
     *
     * @param array<int,array{version: string, require: array<string,string>}> $releases
     * @param string $current Installed Magento version, e.g. "2.4.7-p3"
     * @return array<string,string[]> Magento version => supported PHP minor versions (lowest first)
     */
    public function getOptions(array $releases, string $current): array
    {
        $byVersion = $this->index($releases);
        $line = $this->versions->releaseLine($current);
        $options = [];
        foreach ($this->versions->latestPatchPerLine(array_keys($byVersion)) as $releaseLine => $version) {
            if ($line !== '' && version_compare($releaseLine, $line, '<')) {
                continue;
            }
            $options[$version] = $this->phpVersions($byVersion[$version]['require']['php'] ?? '');
        }
        return array_reverse($options, true);
    }

    /**
     * Build the target for a Magento version and PHP minor version.
     *
     * @param array<int,array{version: string, require: array<string,string>}> $releases
     * @param string $magento
     * @param string $php Empty for the newest PHP the release supports
     * @return Target|null Null when the version isn't in the release list
     */
    public function build(array $releases, string $magento, string $php = ''): ?Target
    {
        $release = $this->index($releases)[$magento] ?? null;
        if ($release === null) {
            return null;
        }
        $supported = $this->phpVersions($release['require']['php'] ?? '');
        if ($php === '' || !in_array($php, $supported, true)) {
            $php = $supported ? (string) end($supported) : PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        }
        return new Target($magento, $php, $release['require'], $supported);
    }

    /**
     * PHP minor versions allowed by a constraint.
     *
     * @param string $constraint
     * @return string[]
     */
    public function phpVersions(string $constraint): array
    {
        if (trim($constraint) === '') {
            return [];
        }
        return array_values(array_filter(
            self::PHP_MINORS,
            fn (string $minor): bool => $this->versions->allowsPhp($constraint, $minor)
        ));
    }

    /**
     * Releases keyed by version.
     *
     * @param array<int,array{version: string, require: array<string,string>}> $releases
     * @return array<string,array{version: string, require: array<string,string>}>
     */
    private function index(array $releases): array
    {
        $byVersion = [];
        foreach ($releases as $release) {
            $byVersion[$release['version']] = $release;
        }
        return $byVersion;
    }
}
