<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use MeetMage\UpgradeReadiness\Model\CompatibilityChecker;
use MeetMage\UpgradeReadiness\Model\VersionMatcher;
use PHPUnit\Framework\TestCase;

class CompatibilityCheckerTest extends TestCase
{
    use FixturesTrait;

    private CompatibilityChecker $checker;

    protected function setUp(): void
    {
        $this->checker = new CompatibilityChecker(new VersionMatcher());
    }

    public function testCompatibleRequirements(): void
    {
        $result = $this->checker->check([
            'php' => '>=8.1',
            'magento/framework' => '^102.0|^103.0',
            'magento/module-catalog' => '^104.0',
            'vendor/other' => '^1.0',
        ], $this->target());

        $this->assertTrue($result['compatible']);
        $this->assertSame(3, $result['checked'], 'unknown packages are not checked');
    }

    public function testReportsEveryConflict(): void
    {
        $result = $this->checker->check([
            'php' => '~7.4.0||~8.1.0',
            'magento/framework' => '^102.0',
            'monolog/monolog' => '^1.17|^2.0',
        ], $this->target());

        $this->assertFalse($result['compatible']);
        $this->assertSame([
            'php ~7.4.0||~8.1.0 (target PHP 8.4)',
            'magento/framework ^102.0 (Magento 2.4.9 has 103.0.9)',
            'monolog/monolog ^1.17|^2.0 (Magento 2.4.9 has ^3.6)',
        ], $result['conflicts']);
    }

    public function testPhpIsCheckedAgainstTheChosenVersion(): void
    {
        $this->assertTrue($this->checker->check(['php' => '~8.3.0'], $this->target('8.3'))['compatible']);
        $this->assertFalse($this->checker->check(['php' => '~8.3.0'], $this->target('8.4'))['compatible']);
    }

    public function testProductPackageItselfIsKnown(): void
    {
        $result = $this->checker->check(['magento/product-community-edition' => '2.4.7'], $this->target());
        $this->assertFalse($result['compatible']);
    }

    public function testMagentoRelatedDetection(): void
    {
        $this->assertTrue($this->checker->isMagentoRelated(['magento/framework' => '*']));
        $this->assertTrue($this->checker->isMagentoRelated([], 'magento2-theme'));
        $this->assertFalse($this->checker->isMagentoRelated(['guzzlehttp/guzzle' => '^7'], 'library'));
    }
}
