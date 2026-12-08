<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Decides, for every third-party extension and custom module, whether it is ready for the target version.
 *
 * @phpstan-type Installed array{version: string, require: array<string,string>, type: string}
 * @phpstan-type Module array{module: string, path: string, require: array<string,string>|null, version: string}
 * @phpstan-type Published array{version: string, require: array<string,string>, type: string, abandoned: string}
 */
class Analyzer
{
    /**
     * @var CompatibilityChecker
     */
    private CompatibilityChecker $checker;

    /**
     * @var VersionMatcher
     */
    private VersionMatcher $versions;

    /**
     * @param CompatibilityChecker $checker
     * @param VersionMatcher $versions
     */
    public function __construct(CompatibilityChecker $checker, VersionMatcher $versions)
    {
        $this->checker = $checker;
        $this->versions = $versions;
    }

    /**
     * Build the report.
     *
     * The lookup callable takes a package name and returns its published stable versions, newest first
     * (MetadataExpander format), or null when the package isn't on Packagist or lookups are off.
     *
     * @param array<string,Installed> $packages Installed Composer packages
     * @param array<int,Module> $modules Modules in app/code
     * @param Target $target
     * @param callable $lookup
     * @param string[] $ignored Package or module names to skip; a trailing * matches a prefix
     * @param array<string,string> $meta
     * @return Report
     */
    public function analyse(
        array $packages,
        array $modules,
        Target $target,
        callable $lookup,
        array $ignored = [],
        array $meta = []
    ): Report {
        $results = [];
        $managed = $this->managedByMagento($packages, $target);
        foreach ($packages as $name => $package) {
            $name = strtolower((string) $name);
            if (isset($managed[$name])
                || $this->isIgnored($name, $ignored)
                || !$this->checker->isMagentoRelated($package['require'], $package['type'])
            ) {
                continue;
            }
            $results[] = $this->analysePackage($name, $package, $target, $lookup($name));
        }
        foreach ($modules as $module) {
            if (str_starts_with($module['module'], 'Magento_') || $this->isIgnored($module['module'], $ignored)) {
                continue;
            }
            $results[] = $this->analyseModule($module, $target);
        }

        $meta['target_magento'] = $target->getMagento();
        $meta['target_php'] = $target->getPhp();
        return new Report($meta, $results);
    }

    /**
     * Packages that Magento itself installs and upgrades: magento/* packages, packages the target release ships
     * (such as bundled extension metapackages) and everything installed only because one of those requires it.
     *
     * @param array<string,Installed> $packages
     * @param Target $target
     * @return array<string,bool>
     */
    private function managedByMagento(array $packages, Target $target): array
    {
        $packages = array_change_key_case($packages, CASE_LOWER);
        $queue = [];
        foreach (array_keys($packages) as $name) {
            if (str_starts_with($name, 'magento/') || $target->ships($name)) {
                $queue[] = $name;
            }
        }
        $managed = [];
        while ($queue) {
            $name = array_pop($queue);
            if (isset($managed[$name])) {
                continue;
            }
            $managed[$name] = true;
            foreach (array_keys($packages[$name]['require'] ?? []) as $dependency) {
                $dependency = strtolower((string) $dependency);
                if (isset($packages[$dependency]) && !isset($managed[$dependency])) {
                    $queue[] = $dependency;
                }
            }
        }
        return $managed;
    }

    /**
     * One Composer package.
     *
     * @param string $name
     * @param Installed $package
     * @param Target $target
     * @param array<int,Published>|null $remote
     * @return PackageResult
     */
    private function analysePackage(string $name, array $package, Target $target, ?array $remote): PackageResult
    {
        $installed = ltrim($package['version'], 'v');
        $check = $this->checker->check($package['require'], $target);
        $data = [
            'name' => $name,
            'source' => PackageResult::SOURCE_COMPOSER,
            'installed' => $installed,
            'latest' => $remote[0]['version'] ?? '',
            'abandoned' => $remote[0]['abandoned'] ?? '',
        ];

        // Newest published version newer than the installed one that works on the target.
        $newerCompatible = null;
        foreach ($remote ?? [] as $candidate) {
            if ($this->versions->isValid($installed) && !$this->versions->lessThan($installed, $candidate['version'])) {
                break; // the list is newest first
            }
            if ($this->checker->check($candidate['require'], $target)['compatible']) {
                $newerCompatible = $candidate['version'];
                break;
            }
        }

        if ($check['compatible']) {
            $data['status'] = Status::READY;
            if ($newerCompatible !== null) {
                $data['recommended'] = $newerCompatible;
                $data['note'] = sprintf('Works as installed. Version %s is also available.', $newerCompatible);
            } elseif ($check['checked'] === 0) {
                $data['note'] = 'Declares no Magento or PHP version limits, so test it on the new version.';
            }
            return new PackageResult($data);
        }

        $data['conflicts'] = $check['conflicts'];
        if ($remote === null) {
            $data['status'] = Status::VENDOR;
            $data['note'] = 'The installed version does not support the target and the package is not on '
                . 'Packagist (Marketplace or a private repository). Ask the vendor for a compatible version.';
        } elseif ($newerCompatible !== null) {
            $data['status'] = Status::UPDATE;
            $data['recommended'] = $newerCompatible;
            $data['note'] = sprintf('Update to %s or later as part of the upgrade.', $newerCompatible);
        } else {
            $data['status'] = Status::BLOCKED;
            if ($remote) {
                $data['conflicts'] = $this->checker->check($remote[0]['require'], $target)['conflicts']
                    ?: $check['conflicts'];
                $data['note'] = sprintf(
                    'Even the newest version (%s) does not support the target. Ask the vendor, replace it or '
                    . 'patch it before you upgrade.',
                    $remote[0]['version']
                );
            } else {
                $data['note'] = 'No stable version is published. Ask the vendor or replace it.';
            }
        }
        return new PackageResult($data);
    }

    /**
     * One module in app/code.
     *
     * @param Module $module
     * @param Target $target
     * @return PackageResult
     */
    private function analyseModule(array $module, Target $target): PackageResult
    {
        $data = [
            'name' => $module['module'],
            'source' => PackageResult::SOURCE_APP_CODE,
            'installed' => $module['version'],
            'path' => $module['path'],
            'status' => Status::REVIEW,
        ];
        if ($module['require'] === null) {
            $data['note'] = 'Custom code without a composer.json, so its requirements are unknown. Run '
                . 'setup:di:compile and the tests on the target version.';
            return new PackageResult($data);
        }
        $check = $this->checker->check($module['require'], $target);
        if (!$check['compatible']) {
            $data['conflicts'] = $check['conflicts'];
            $data['note'] = 'Its composer.json does not allow the target. Update the code, then the requirements.';
        } elseif ($check['checked'] === 0) {
            $data['note'] = 'Its composer.json sets no Magento or PHP version limits. Run setup:di:compile and '
                . 'the tests on the target version.';
        } else {
            $data['status'] = Status::READY;
        }
        return new PackageResult($data);
    }

    /**
     * Whether a name is on the ignore list.
     *
     * @param string $name
     * @param string[] $ignored
     * @return bool
     */
    private function isIgnored(string $name, array $ignored): bool
    {
        $name = strtolower($name);
        foreach ($ignored as $pattern) {
            $pattern = strtolower(trim($pattern));
            if ($pattern === '') {
                continue;
            }
            if (str_ends_with($pattern, '*') ? str_starts_with($name, rtrim($pattern, '*')) : $name === $pattern) {
                return true;
            }
        }
        return false;
    }
}
