<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use MeetMage\UpgradeReadiness\Model\Target;

/**
 * Shared test data: a Magento 2.4.9-like release.
 */
trait FixturesTrait
{
    /**
     * Requirements of the target release.
     *
     * @return array<string,string>
     */
    private function releaseRequire(): array
    {
        return [
            'php' => '~8.3.0||~8.4.0',
            'magento/framework' => '103.0.9',
            'magento/module-catalog' => '104.0.9',
            'magento/module-checkout' => '100.4.9',
            'monolog/monolog' => '^3.6',
        ];
    }

    /**
     * Target: Magento 2.4.9 on PHP 8.4.
     *
     * @param string $php
     * @return Target
     */
    private function target(string $php = '8.4'): Target
    {
        return new Target('2.4.9', $php, $this->releaseRequire(), ['8.3', '8.4']);
    }
}
