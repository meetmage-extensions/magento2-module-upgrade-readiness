<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use MeetMage\UpgradeReadiness\Model\MetadataExpander;
use MeetMage\UpgradeReadiness\Model\VersionMatcher;
use PHPUnit\Framework\TestCase;

class MetadataExpanderTest extends TestCase
{
    public function testExpandsMinifiedMetadataAndSkipsUnstable(): void
    {
        $document = [
            'minified' => 'composer/2.0',
            'packages' => [
                'vendor/module-a' => [
                    ['version' => '2.1.0', 'type' => 'magento2-module', 'require' => ['magento/framework' => '^103.0']],
                    ['version' => '2.1.0-beta1'],
                    ['version' => 'v2.0.0', 'require' => ['magento/framework' => '^102.0', 'php' => '~7.4.0']],
                    ['version' => '1.0.0', 'require' => '__unset'],
                ],
            ],
        ];
        $versions = (new MetadataExpander(new VersionMatcher()))->expand($document, 'vendor/module-a');

        $this->assertSame(['2.1.0', '2.0.0', '1.0.0'], array_column($versions, 'version'));
        $this->assertSame(['magento/framework' => '^103.0'], $versions[0]['require']);
        $this->assertSame('magento2-module', $versions[1]['type'], 'type is inherited');
        $this->assertSame(['magento/framework' => '^102.0', 'php' => '~7.4.0'], $versions[1]['require']);
        $this->assertSame([], $versions[2]['require'], '__unset removes the field');
    }

    public function testSortsNewestFirstAndReadsAbandoned(): void
    {
        $document = [
            'packages' => [
                'vendor/old' => [
                    ['version' => '1.0.0', 'abandoned' => 'vendor/new'],
                    ['version' => '1.10.0', 'abandoned' => 'vendor/new'],
                    ['version' => '1.2.0', 'abandoned' => true],
                ],
            ],
        ];
        $versions = (new MetadataExpander(new VersionMatcher()))->expand($document, 'vendor/old');

        $this->assertSame(['1.10.0', '1.2.0', '1.0.0'], array_column($versions, 'version'));
        $this->assertSame('vendor/new', $versions[0]['abandoned']);
        $this->assertSame('yes', $versions[1]['abandoned']);
    }

    public function testUnknownPackageGivesEmptyList(): void
    {
        $this->assertSame([], (new MetadataExpander(new VersionMatcher()))->expand(['packages' => []], 'a/b'));
    }
}
