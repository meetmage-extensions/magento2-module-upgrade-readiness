<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Turns Composer v2 repository metadata (repo.packagist.org/p2/...) into a full list of versions.
 */
class MetadataExpander
{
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
     * Stable versions of a package, newest first. Each entry has version, require, type and abandoned.
     *
     * "Minified" metadata only lists the fields that change from one version to the next; "__unset" removes one.
     *
     * @param array<mixed> $document Decoded p2 JSON
     * @param string $name Package name
     * @return array<int,array{version: string, require: array<string,string>, type: string, abandoned: string}>
     */
    public function expand(array $document, string $name): array
    {
        $list = $document['packages'][$name] ?? $document['packages'][strtolower($name)] ?? null;
        if (!is_array($list)) {
            return [];
        }
        $minified = ($document['minified'] ?? '') === 'composer/2.0';

        $result = [];
        $current = [];
        foreach ($list as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if ($minified && $current) {
                foreach ($entry as $key => $value) {
                    if ($value === '__unset') {
                        unset($current[$key]);
                    } else {
                        $current[$key] = $value;
                    }
                }
            } else {
                $current = $entry;
            }

            $version = ltrim((string) ($current['version'] ?? ''), 'v');
            if (!$this->versions->isStable($version)) {
                continue;
            }
            $require = [];
            foreach ((array) ($current['require'] ?? []) as $package => $constraint) {
                if (is_scalar($constraint)) {
                    $require[(string) $package] = (string) $constraint;
                }
            }
            $abandoned = $current['abandoned'] ?? false;
            $result[] = [
                'version' => $version,
                'require' => $require,
                'type' => (string) ($current['type'] ?? ''),
                'abandoned' => $abandoned === true ? 'yes' : (is_string($abandoned) ? $abandoned : ''),
            ];
        }

        usort($result, fn (array $a, array $b): int => $this->versions->lessThan($a['version'], $b['version'])
            ? 1
            : ($this->versions->lessThan($b['version'], $a['version']) ? -1 : 0));
        return $result;
    }
}
