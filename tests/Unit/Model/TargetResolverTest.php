<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use MeetMage\UpgradeReadiness\Model\TargetResolver;
use MeetMage\UpgradeReadiness\Model\VersionMatcher;
use PHPUnit\Framework\TestCase;

class TargetResolverTest extends TestCase
{
    /**
     * @return array<int,array{version: string, require: array<string,string>}>
     */
    private function releases(): array
    {
        return [
            ['version' => '2.4.9-p1', 'require' => ['php' => '~8.3.0||~8.4.0||~8.5.0', 'magento/framework' => '103.0.9-p1']],
            ['version' => '2.4.9', 'require' => ['php' => '~8.3.0||~8.4.0', 'magento/framework' => '103.0.9']],
            ['version' => '2.4.8-p3', 'require' => ['php' => '~8.2.0||~8.3.0||~8.4.0', 'magento/framework' => '103.0.8-p3']],
            ['version' => '2.4.8', 'require' => ['php' => '~8.2.0||~8.3.0||~8.4.0', 'magento/framework' => '103.0.8']],
            ['version' => '2.4.7-p8', 'require' => ['php' => '~8.2.0||~8.3.0', 'magento/framework' => '103.0.7-p8']],
            ['version' => '2.4.6-p13', 'require' => ['php' => '~8.1.0||~8.2.0', 'magento/framework' => '103.0.6-p13']],
        ];
    }

    public function testOptionsAreLatestPatchOfCurrentAndNewerLines(): void
    {
        $options = (new TargetResolver(new VersionMatcher()))->getOptions($this->releases(), '2.4.7-p3');

        $this->assertSame(['2.4.9-p1', '2.4.8-p3', '2.4.7-p8'], array_keys($options));
        $this->assertSame(['8.3', '8.4', '8.5'], $options['2.4.9-p1']);
        $this->assertSame(['8.2', '8.3'], $options['2.4.7-p8']);
    }

    public function testBuildDefaultsToNewestPhp(): void
    {
        $resolver = new TargetResolver(new VersionMatcher());
        $target = $resolver->build($this->releases(), '2.4.8-p3');

        $this->assertNotNull($target);
        $this->assertSame('8.4', $target->getPhp());
        $this->assertSame('103.0.8-p3', $target->getPackageVersion('magento/framework'));
        $this->assertSame('2.4.8-p3', $target->getPackageVersion('magento/product-community-edition'));
        $this->assertNull($target->getPackageVersion('php'));
    }

    public function testBuildKeepsSupportedPhpAndRejectsOthers(): void
    {
        $resolver = new TargetResolver(new VersionMatcher());
        $this->assertSame('8.3', $resolver->build($this->releases(), '2.4.9', '8.3')?->getPhp());
        $this->assertSame('8.4', $resolver->build($this->releases(), '2.4.9', '7.4')?->getPhp());
        $this->assertNull($resolver->build($this->releases(), '2.5.0'));
    }
}
