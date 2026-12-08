<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Checks a package's "require" section against a target Magento and PHP version.
 */
class CompatibilityChecker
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
     * Compare requirements with the target.
     *
     * Only requirements the target release defines (PHP, Magento modules and the libraries Magento ships)
     * are checked; other packages are left to Composer.
     *
     * @param array<string,mixed> $require
     * @param Target $target
     * @return array{compatible: bool, conflicts: string[], checked: int}
     */
    public function check(array $require, Target $target): array
    {
        $conflicts = [];
        $checked = 0;
        foreach ($require as $name => $constraint) {
            $name = strtolower((string) $name);
            $constraint = is_scalar($constraint) ? trim((string) $constraint) : '';
            if ($constraint === '') {
                continue;
            }
            if ($name === 'php') {
                $checked++;
                if (!$this->versions->allowsPhp($constraint, $target->getPhp())) {
                    $conflicts[] = sprintf('php %s (target PHP %s)', $constraint, $target->getPhp());
                }
                continue;
            }
            $shipped = $target->getPackageVersion($name);
            if ($shipped === null) {
                continue;
            }
            $checked++;
            if (!$this->versions->intersects($shipped, $constraint)) {
                $conflicts[] = sprintf(
                    '%s %s (Magento %s has %s)',
                    $name,
                    $constraint,
                    $target->getMagento(),
                    $shipped
                );
            }
        }
        return ['compatible' => !$conflicts, 'conflicts' => $conflicts, 'checked' => $checked];
    }

    /**
     * Whether the requirements mention Magento at all (so the package is a Magento extension or theme).
     *
     * @param array<string,mixed> $require
     * @param string $type Composer package type
     * @return bool
     */
    public function isMagentoRelated(array $require, string $type = ''): bool
    {
        if (str_starts_with($type, 'magento2-')) {
            return true;
        }
        foreach (array_keys($require) as $name) {
            if (str_starts_with(strtolower((string) $name), 'magento/')) {
                return true;
            }
        }
        return false;
    }
}
